<?php

namespace App\Console\Commands;

use App\Services\SystemResetService;
use Illuminate\Console\Command;

class ResetSystem extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'system:reset
                            {--force : Skip the confirmation prompt}
                            {--dry-run : Show what would be deleted without deleting anything}
                            {--only= : Comma-separated groups to wipe (products,taxonomy,vendors,imports,activity,users)}
                            {--keep= : Comma-separated groups to keep}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Wipe application data (vendors, products, catalog, imports, logs, ...) while keeping superadmin accounts; supports selective groups';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(SystemResetService $resetService)
    {
        if (empty($resetService->superAdminIds())) {
            $this->error('No superadmin account found. Aborting: the system will not be wiped without a superadmin.');

            return 1;
        }

        $groups = $this->selectedGroups($resetService->groupKeys());

        if ($groups === null) {
            return 1;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (!$dryRun && !$this->option('force')
            && !$this->confirm(
                'This will permanently delete selected data (' . implode(', ', $groups) . ') except superadmin accounts. Continue?'
            )) {
            $this->warn('Aborted.');

            return 0;
        }

        $result = $resetService->reset($groups, null, $dryRun);

        if (empty($result['success'])) {
            $this->error((string) $result['message']);

            return 1;
        }

        if ($dryRun) {
            $this->info('Dry run: nothing was deleted.');
        } else {
            $this->info(
                'System reset completed (groups: ' . implode(', ', $groups) . '). Kept superadmin user id(s): '
                . implode(', ', $resetService->superAdminIds())
            );
        }

        $tables = (array) ($result['report']['tables'] ?? []);

        $this->table(
            ['Table', $dryRun ? 'Rows to delete' : 'Rows deleted'],
            collect($tables)->map(function ($count, $table) {
                return [$table, $count];
            })->values()->all()
        );

        if (!$dryRun) {
            $files = (array) ($result['report']['files'] ?? []);

            $this->table(
                ['Files', 'Deleted'],
                collect($files)->map(function ($count, $group) {
                    return [$group, $count];
                })->values()->all()
            );
        }

        return 0;
    }

    /**
     * Parse --only / --keep options into a valid group list.
     *
     * @param  array<int, string> $allGroups
     * @return array<int, string>|null
     */
    private function selectedGroups(array $allGroups): ?array
    {
        $groups = $allGroups;

        $only = $this->parseList($this->option('only'));
        $keep = $this->parseList($this->option('keep'));

        $unknown = array_values(array_diff(array_unique(array_merge($only, $keep)), $allGroups));

        if ($unknown) {
            $this->error('Unknown group(s): ' . implode(', ', $unknown) . '. Available: ' . implode(', ', $allGroups));

            return null;
        }

        if ($only) {
            $groups = array_values(array_intersect($groups, $only));
        }

        if ($keep) {
            $groups = array_values(array_diff($groups, $keep));
        }

        if (empty($groups)) {
            $this->error('No data groups selected to wipe.');

            return null;
        }

        return $groups;
    }

    /**
     * @return array<int, string>
     */
    private function parseList($value): array
    {
        return collect(explode(',', (string) $value))
            ->map(function ($item) {
                return strtolower(trim($item));
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
