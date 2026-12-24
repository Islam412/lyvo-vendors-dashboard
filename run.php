<?php

/**
 * Cross-platform development runner for Lyvo Dashboard.
 *
 * Starts every service needed by the project:
 *   1. Composer dependencies, .env, APP_KEY, storage link
 *   2. Database migrations and initial seed data (when the database is empty)
 *   3. Laravel web server (PHP built-in server)
 *   4. Queue worker (database queue, used by product imports)
 *   5. WebSocket server (beyondcode/laravel-websockets, used for live progress)
 *   6. Opens http://127.0.0.1:<port>/dashboard/login in the default browser
 *
 * Automatically detects a lerd-managed checkout (.lerd.yaml + DB_HOST=lerd-*)
 * and delegates to `lerd start` + workers + browser instead of the built-in server.
 *
 * Works on Windows, macOS and Linux. Double-click launchers:
 *   - Windows : run.bat
 *   - macOS   : run.command
 *   - Linux   : run.desktop / run.sh
 *
 * CLI usage: php run.php [--port=8000] [--ws-port=6001] [--no-browser] [--no-migrate] [--no-seed]
 */

use Symfony\Component\Process\Process;

if (version_compare(PHP_VERSION, '8.1.0', '<')) {
    fwrite(STDERR, 'PHP 8.1 or newer is required. Current version: ' . PHP_VERSION . PHP_EOL);
    exit(1);
}

$root = __DIR__;
chdir($root);

$options = [
    'port'         => 8000,
    'ws-port'      => null,
    'open-browser' => true,
    'migrate'      => true,
    'seed'         => true,
];

for ($i = 1; $i < count($argv); $i++) {
    $arg = $argv[$i];

    if ($arg === '--no-browser') {
        $options['open-browser'] = false;
    } elseif ($arg === '--no-migrate') {
        $options['migrate'] = false;
    } elseif ($arg === '--no-seed') {
        $options['seed'] = false;
    } elseif (strpos($arg, '--port=') === 0) {
        $options['port'] = (int) substr($arg, 7);
    } elseif (strpos($arg, '--ws-port=') === 0) {
        $options['ws-port'] = (int) substr($arg, 10);
    } elseif ($arg === '--help' || $arg === '-h') {
        echo 'Usage: php run.php [--port=8000] [--ws-port=6001] [--no-browser] [--no-migrate] [--no-seed]' . PHP_EOL;
        exit(0);
    } else {
        fwrite(STDERR, 'Unknown option: ' . $arg . PHP_EOL);
        exit(1);
    }
}

if ($options['port'] < 1 || $options['port'] > 65535) {
    fwrite(STDERR, 'Invalid --port value.' . PHP_EOL);
    exit(1);
}

if ($options['ws-port'] !== null && ($options['ws-port'] < 1 || $options['ws-port'] > 65535)) {
    fwrite(STDERR, 'Invalid --ws-port value.' . PHP_EOL);
    exit(1);
}

$php = PHP_BINARY;

function out($message)
{
    echo $message . PHP_EOL;
    flush();
}

function fail($message)
{
    fwrite(STDERR, $message . PHP_EOL);
    flush();

    return 1;
}

function portIsOpen($port)
{
    $socket = @fsockopen('127.0.0.1', (int) $port, $errno, $errstr, 0.25);

    if ($socket) {
        fclose($socket);

        return true;
    }

    return false;
}

function findFreePort($start)
{
    for ($port = (int) $start; $port <= $start + 100 && $port <= 65535; $port++) {
        if (!portIsOpen($port)) {
            return $port;
        }
    }

    return null;
}

function readEnvValue($root, $key, $default)
{
    $file = $root . DIRECTORY_SEPARATOR . '.env';

    if (!is_file($file)) {
        return $default;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);

        if ($line === '' || $line[0] === '#') {
            continue;
        }

        if (strpos($line, $key . '=') === 0) {
            $value = trim(substr($line, strlen($key) + 1));
            $value = trim($value, "\"'");

            return $value !== '' ? $value : $default;
        }
    }

    return $default;
}

function emitLine($label, $line)
{
    $clean = preg_replace('/\x1B\[[0-9;?]*[ -\/]*[@-~]/', '', $line);
    echo '[' . $label . '] ' . $clean . PHP_EOL;
    flush();
}

function runInherit(array $command, $cwd)
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => STDOUT,
        2 => STDERR,
    ];

    $pipes = [];
    $process = @proc_open($command, $descriptors, $pipes, $cwd);

    if (!is_resource($process)) {
        return 1;
    }

    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }

    return proc_close($process);
}

function runBlocking(array $command, $label, $cwd)
{
    $process = new Process($command, $cwd, null, null, null);
    $buffers = [Process::OUT => '', Process::ERR => ''];

    $append = function ($type, $chunk) use (&$buffers, $label) {
        if (!isset($buffers[$type])) {
            $buffers[$type] = '';
        }

        $buffers[$type] .= $chunk;

        while (($pos = strpos($buffers[$type], "\n")) !== false) {
            $line = rtrim(substr($buffers[$type], 0, $pos), "\r");
            $buffers[$type] = substr($buffers[$type], $pos + 1);

            if (trim($line) !== '') {
                emitLine($label, $line);
            }
        }
    };

    $process->run(function ($type, $buffer) use ($append) {
        $append($type, $buffer);
    });

    foreach ($buffers as $type => $buffer) {
        if (trim($buffer) === '') {
            continue;
        }

        foreach (preg_split('/\r\n|\r|\n/', trim($buffer)) as $line) {
            if (trim($line) !== '') {
                emitLine($label, $line);
            }
        }
    }

    return (int) $process->getExitCode();
}

function captureCommand(array $command, $cwd)
{
    $process = new Process($command, $cwd, null, null, null);

    try {
        $process->run();
    } catch (\Throwable $e) {
        return null;
    }

    return $process->isSuccessful() ? trim($process->getOutput()) : null;
}

function consumeProcessOutput(array &$p)
{
    if (!$p['process'] instanceof Process) {
        return;
    }

    $sources = [
        Process::OUT => 'getIncrementalOutput',
        Process::ERR => 'getIncrementalErrorOutput',
    ];

    foreach ($sources as $type => $method) {
        try {
            $chunk = $p['process']->$method();
        } catch (\Throwable $e) {
            $chunk = '';
        }

        if ($chunk === '' || $chunk === null) {
            continue;
        }

        $p['buffers'][$type] .= $chunk;

        while (($pos = strpos($p['buffers'][$type], "\n")) !== false) {
            $line = rtrim(substr($p['buffers'][$type], 0, $pos), "\r");
            $p['buffers'][$type] = substr($p['buffers'][$type], $pos + 1);
            emitLine($p['label'], $line);
        }
    }
}

function flushProcessLeftover(array &$p)
{
    foreach ([Process::OUT, Process::ERR] as $type) {
        if (!isset($p['buffers'][$type]) || $p['buffers'][$type] === '') {
            continue;
        }

        foreach (preg_split('/\r\n|\r|\n/', $p['buffers'][$type]) as $line) {
            if ($line !== '') {
                emitLine($p['label'], $line);
            }
        }

        $p['buffers'][$type] = '';
    }
}

function stopProcesses(array &$processes)
{
    foreach ($processes as &$p) {
        if (!isset($p['process']) || !$p['process'] instanceof Process) {
            continue;
        }

        try {
            if ($p['process']->isRunning()) {
                $p['process']->stop(2);
            }
        } catch (\Throwable $e) {
            // Ignore cleanup errors.
        }

        $p['process'] = null;
    }
    unset($p);
}

function findComposerCommand($root)
{
    if (is_file($root . DIRECTORY_SEPARATOR . 'composer.phar')) {
        return [PHP_BINARY, $root . DIRECTORY_SEPARATOR . 'composer.phar'];
    }

    if (DIRECTORY_SEPARATOR === '\\') {
        $laragonPhar = 'C:\\laragon\\bin\\composer\\composer.phar';

        if (is_file($laragonPhar)) {
            return [PHP_BINARY, $laragonPhar];
        }

        $output = @shell_exec('where composer 2>NUL');

        if ($output) {
            foreach (preg_split('/\r\n|\r|\n/', trim($output)) as $line) {
                if ($line !== '' && is_file($line)) {
                    return ['cmd', '/c', $line];
                }
            }
        }
    } else {
        $output = @shell_exec('command -v composer 2>/dev/null');

        if ($output) {
            $path = trim($output);

            if ($path !== '' && is_file($path)) {
                return [$path];
            }
        }
    }

    return null;
}

function openBrowser($url)
{
    if (DIRECTORY_SEPARATOR === '\\') {
        @exec('cmd /C start "" ' . escapeshellarg($url));

        return;
    }

    if (PHP_OS_FAMILY === 'Darwin') {
        @exec('open ' . escapeshellarg($url));

        return;
    }

    $openers = ['xdg-open', 'sensible-browser', 'firefox', 'chromium', 'chromium-browser', 'google-chrome'];

    foreach ($openers as $opener) {
        $path = @trim((string) @shell_exec('command -v ' . escapeshellarg($opener) . ' 2>/dev/null'));

        if ($path === '') {
            continue;
        }

        @exec(escapeshellarg($path) . ' ' . escapeshellarg($url) . ' > /dev/null 2>&1 &');

        return;
    }
}

function findLerdCommand()
{
    if (DIRECTORY_SEPARATOR === '\\') {
        return null;
    }

    $path = @trim((string) @shell_exec('command -v lerd 2>/dev/null'));

    return ($path !== '' && is_file($path)) ? $path : null;
}

function runLerdMode($root, $lerd, array $options)
{
    out('[lerd] Detected lerd-managed project. Starting all services and workers...');

    $commands = [
        [$lerd, 'start'],
        [$lerd, 'queue:start'],
        [$lerd, 'schedule:start'],
    ];

    foreach ($commands as $command) {
        $code = runInherit($command, $root);

        if ($code !== 0) {
            exit(fail('[lerd] Command failed: ' . implode(' ', $command)));
        }
    }

    $appUrl = rtrim(readEnvValue($root, 'APP_URL', 'http://lyvo-vendors-dashboard.test'), '/') . '/dashboard/login';
    out('');
    out('Lyvo Dashboard is ready: ' . $appUrl);

    if ($options['open-browser']) {
        openBrowser($appUrl);
        out('[runner] Opened ' . $appUrl . ' in your browser.');
    }

    exit(0);
}

out('Lyvo Dashboard runner');
out('======================');

// 0) lerd-managed checkout: delegate to lerd (one command runs everything here too).
$lerdBin = findLerdCommand();

if ($lerdBin !== null
    && is_file($root . DIRECTORY_SEPARATOR . '.lerd.yaml')
    && strpos(readEnvValue($root, 'DB_HOST', ''), 'lerd-') === 0) {
    runLerdMode($root, $lerdBin, $options);
}

// 1) Dependencies
if (!is_file($root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php')) {
    out('[setup] vendor/ is missing, installing Composer dependencies...');
    $composer = findComposerCommand($root);

    if (!$composer) {
        exit(fail('[setup] Composer was not found. Install Composer or run "composer install" manually, then try again.'));
    }

    $command = array_merge($composer, ['install', '--no-interaction', '--prefer-dist']);
    $code = runInherit($command, $root);

    if ($code !== 0 && version_compare(PHP_VERSION, '8.3.0', '>=')) {
        out('[setup] Lock file targets PHP 8.1/8.2; retrying with --ignore-platform-req=php...');
        $command = array_merge($composer, ['install', '--no-interaction', '--prefer-dist', '--ignore-platform-req=php']);
        $code = runInherit($command, $root);
    }

    if ($code !== 0 || !is_file($root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php')) {
        exit(fail('[setup] Composer install failed. Fix the error above and try again.'));
    }

    out('[setup] Composer dependencies installed.');
}

require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

// 2) Environment file + application key
$envFile = $root . DIRECTORY_SEPARATOR . '.env';
$createdEnv = false;

if (!is_file($envFile)) {
    $example = $root . DIRECTORY_SEPARATOR . '.env.example';

    if (!is_file($example)) {
        exit(fail('[setup] Neither .env nor .env.example exists.'));
    }

    if (!@copy($example, $envFile)) {
        exit(fail('[setup] Could not create .env from .env.example.'));
    }

    $createdEnv = true;
    out('[setup] Created .env from .env.example.');
}

$envContents = (string) @file_get_contents($envFile);
$hasAppKey = preg_match('/^APP_KEY\s*=\s*\S+/m', $envContents) === 1;

if ($createdEnv || !$hasAppKey) {
    out('[setup] Generating application key...');
    $code = runBlocking([$php, 'artisan', 'key:generate', '--force', '--no-interaction'], 'setup', $root);

    if ($code !== 0) {
        exit(fail('[setup] Failed to generate APP_KEY.'));
    }
}

// 3) Storage link (optional on Windows; warn only)
$storageLink = $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'storage';

if (!file_exists($storageLink) && !is_link($storageLink)) {
    $code = runBlocking([$php, 'artisan', 'storage:link', '--no-interaction'], 'setup', $root);

    if ($code !== 0) {
        out('[setup] Warning: could not create public/storage link. Uploaded images may not display.');
    }
}

// 4) Database connectivity + migrations
if ($options['migrate']) {
    out('[setup] Checking database and running pending migrations...');
    $code = runBlocking([$php, 'artisan', 'migrate', '--force', '--no-interaction'], 'db', $root);

    if ($code !== 0) {
        exit(fail('[db] Database connection failed or migration failed. Make sure MySQL is running and the DB_* values in .env are correct.'));
    }

    // Seed only on a fresh database so existing data is never duplicated.
    if ($options['seed']) {
        $userCount = captureCommand(
            [$php, 'artisan', 'tinker', '--execute=echo \\DB::table(\'users\')->count();'],
            $root
        );

        if ($userCount === '0') {
            out('[db] Empty database detected, seeding roles, admin user and settings...');
            $code = runBlocking([$php, 'artisan', 'db:seed', '--force', '--no-interaction'], 'db', $root);

            if ($code !== 0) {
                exit(fail('[db] Seeding failed. Run "php artisan db:seed" manually to see the error.'));
            }

            out('[db] Login: username "super" / password "super".');
        }
    }
}

// 5) Ports
$webPort = findFreePort($options['port']);

if ($webPort === null) {
    exit(fail('No free port found for the web server near port ' . $options['port'] . '.'));
}

if ($webPort !== $options['port']) {
    out('[setup] Port ' . $options['port'] . ' is busy, using port ' . $webPort . ' for the web server.');
}

$requestedWsPort = $options['ws-port'] !== null
    ? $options['ws-port']
    : (int) readEnvValue($root, 'PUSHER_PORT', 6001);

$wsPort = findFreePort($requestedWsPort);

if ($wsPort === null) {
    exit(fail('No free port found for the WebSocket server near port ' . $requestedWsPort . '.'));
}

if ($wsPort !== $requestedWsPort) {
    out('[setup] Port ' . $requestedWsPort . ' is busy, using port ' . $wsPort . ' for WebSockets.');
}

// 6) Child environment (keep the WebSocket port in sync everywhere)
$childEnv = [
    'PUSHER_PORT'              => (string) $wsPort,
    'LARAVEL_WEBSOCKETS_PORT'  => (string) $wsPort,
    'LYVO_RUNNER'              => '1',
];

$services = [
    'web' => [
        'label'   => 'WEB',
        'command' => [
            $php,
            '-S',
            '127.0.0.1:' . $webPort,
            '-t',
            $root . DIRECTORY_SEPARATOR . 'public',
            $root . DIRECTORY_SEPARATOR . 'server.php',
        ],
    ],
    'queue' => [
        'label'   => 'QUEUE',
        'command' => [$php, 'artisan', 'queue:work', '--sleep=1', '--tries=3'],
    ],
    'ws' => [
        'label'   => 'WS',
        'command' => [$php, 'artisan', 'websockets:serve', '--port=' . $wsPort],
    ],
];

$processes = [];

foreach ($services as $name => $service) {
    $process = new Process($service['command'], $root, $childEnv, null, null);

    try {
        $process->start();
    } catch (\Throwable $e) {
        stopProcesses($processes);
        exit(fail('Failed to start the ' . $service['label'] . ' service: ' . $e->getMessage()));
    }

    $processes[$name] = [
        'label'     => $service['label'],
        'process'   => $process,
        'buffers'   => [Process::OUT => '', Process::ERR => ''],
        'exited'    => false,
        'exit_code' => null,
    ];
}

register_shutdown_function(function () use (&$processes) {
    stopProcesses($processes);
});

$running = true;

if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stopHandler = function () use (&$running) {
        $running = false;
    };

    if (function_exists('pcntl_signal')) {
        foreach (['SIGINT', 'SIGTERM', 'SIGHUP'] as $signalName) {
            if (defined($signalName)) {
                @pcntl_signal(constant($signalName), $stopHandler);
            }
        }
    }
}

if (DIRECTORY_SEPARATOR === '\\' && function_exists('sapi_windows_set_ctrl_handler')) {
    @sapi_windows_set_ctrl_handler(function ($event) use (&$running) {
        $ctrlC = defined('PHP_WINDOWS_EVENT_CTRL_C') ? PHP_WINDOWS_EVENT_CTRL_C : 0;
        $ctrlBreak = defined('PHP_WINDOWS_EVENT_CTRL_BREAK') ? PHP_WINDOWS_EVENT_CTRL_BREAK : 1;

        if ($event === $ctrlC || $event === $ctrlBreak) {
            $running = false;

            return true;
        }

        return false;
    });
}

$url = 'http://127.0.0.1:' . $webPort;
$appUrl = $url . '/dashboard/login';
$wsUrl = 'ws://127.0.0.1:' . $wsPort;
$browserOpened = !$options['open-browser'];
$startedAt = time();
$browserDeadline = $startedAt + 30;
$exitCode = 0;

out('');
out('Lyvo Dashboard is starting...');
out('  App URL     : ' . $url);
out('  Login URL   : ' . $appUrl);
out('  WebSockets  : ' . $wsUrl);
out('  Queue       : database worker');
out('  Web server  : PHP ' . PHP_VERSION . ' built-in server');
out('Press Ctrl+C to stop all services.');
out('');

while ($running) {
    foreach ($processes as $name => &$p) {
        consumeProcessOutput($p);

        if ($p['exited']) {
            continue;
        }

        $isRunning = $p['process']->isRunning();

        consumeProcessOutput($p);

        if ($isRunning) {
            try {
                $p['process']->clearOutput();
                $p['process']->clearErrorOutput();
            } catch (\Throwable $e) {
                // Ignore buffer cleanup errors.
            }

            continue;
        }

        flushProcessLeftover($p);

        $p['exit_code'] = (int) $p['process']->getExitCode();
        $p['exited'] = true;

        out('[' . $p['label'] . '] Process stopped (exit code ' . $p['exit_code'] . ').');

        $running = false;

        if ($p['exit_code'] !== 0) {
            $exitCode = $p['exit_code'] > 0 ? $p['exit_code'] : 1;
        }
    }
    unset($p);

    if (!$running) {
        break;
    }

    if (!$browserOpened && time() >= $startedAt + 1) {
        if (portIsOpen($webPort)) {
            openBrowser($appUrl);
            $browserOpened = true;
            out('[runner] Opened ' . $appUrl . ' in your browser.');
        } elseif (time() > $browserDeadline) {
            out('[runner] Warning: web server is not responding yet: ' . $appUrl);
            $browserOpened = true;
        }
    }

    usleep(75000);
}

if (!$running) {
    stopProcesses($processes);

    if ($exitCode === 0) {
        out('');
        out('All services stopped.');
    }
}

exit($exitCode);
