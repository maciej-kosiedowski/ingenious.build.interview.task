#!/usr/bin/env bash
# SessionStart hook. In Claude Code on the web it installs Composer dependencies and prepares .env,
# so the quality tools and tests work. Local sessions are left alone.
set -uo pipefail

[ "${CLAUDE_CODE_REMOTE:-}" = "true" ] || exit 0
cd "${CLAUDE_PROJECT_DIR:-$(pwd)}" || exit 0

[ -f .env ] || cp .env.example .env
.claude/scripts/ensure-vendor.sh || echo "WARN: composer install failed; quality tools are unavailable." >&2

if [ -f vendor/autoload.php ] && ! grep -qE '^APP_KEY=base64:' .env; then
  php artisan key:generate --force --no-interaction >/dev/null
fi
exit 0
