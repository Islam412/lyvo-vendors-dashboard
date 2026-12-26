#!/usr/bin/env bash
set -u

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" && pwd)"
cd "$SCRIPT_DIR" || exit 1

# On a lerd-managed checkout, one command starts every service and worker and opens the site.
if [ -f "$SCRIPT_DIR/.lerd.yaml" ] && command -v lerd >/dev/null 2>&1; then
  echo "Lyvo Dashboard runner (lerd)"
  echo "============================"
  lerd start || exit $?
  lerd queue:start || exit $?
  lerd schedule:start || exit $?

  # Start the WebSockets worker if it is defined for this project.
  if grep -q "websockets:" "$SCRIPT_DIR/.lerd.yaml" 2>/dev/null; then
    lerd worker start websockets || exit $?
  fi

  APP_URL="$(sed -n 's/^APP_URL=//p' "$SCRIPT_DIR/.env" 2>/dev/null | head -n 1)"
  APP_URL="${APP_URL:-http://lyvo-vendors-dashboard.test}"
  SITE_URL="${APP_URL%/}/dashboard/login"
  echo "  Login URL : $SITE_URL"

  case "$*" in
    *--no-browser*) ;;
    *)
      if command -v xdg-open >/dev/null 2>&1; then
        xdg-open "$SITE_URL" >/dev/null 2>&1 &
      elif command -v open >/dev/null 2>&1; then
        open "$SITE_URL"
      fi
      echo "  Opened $SITE_URL in your browser."
      ;;
  esac
  exit 0
fi

php_ok() {
  local bin="$1"
  [ -n "$bin" ] && [ -x "$bin" ] || return 1
  "$bin" -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' >/dev/null 2>&1
}

find_php() {
  local candidate

  if [ -n "${LYVO_PHP:-}" ] && php_ok "$LYVO_PHP"; then
    printf '%s\n' "$LYVO_PHP"
    return 0
  fi

  candidate="$(command -v php 2>/dev/null || true)"
  if php_ok "$candidate"; then
    printf '%s\n' "$candidate"
    return 0
  fi

  for candidate in \
    /opt/homebrew/bin/php \
    /usr/local/bin/php \
    /opt/homebrew/opt/php@8.1/bin/php \
    /usr/local/opt/php@8.1/bin/php \
    /Applications/MAMP/bin/php/php8.1*/bin/php \
    /Applications/MAMP/bin/php/php8.2*/bin/php \
    /Applications/MAMP/bin/php/php8.3*/bin/php \
    /Applications/MAMP/bin/php/php*/bin/php \
    /usr/bin/php; do
    if php_ok "$candidate"; then
      printf '%s\n' "$candidate"
      return 0
    fi
  done

  return 1
}

PHP_BIN="$(find_php || true)"

if [ -z "$PHP_BIN" ]; then
  echo "PHP 8.1+ was not found."
  echo "Install PHP (or set LYVO_PHP to the php binary path), then try again."
  if [ -t 0 ]; then
    printf 'Press Enter to close...'
    read -r _ || true
  fi
  exit 1
fi

"$PHP_BIN" "$SCRIPT_DIR/run.php" "$@"
status=$?

if [ "$status" -ne 0 ] && [ -t 0 ]; then
  echo
  echo "The runner stopped with exit code $status."
  printf 'Press Enter to close...'
  read -r _ || true
fi

exit "$status"
