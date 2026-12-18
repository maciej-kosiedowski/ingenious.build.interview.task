#!/usr/bin/env bash
# Installs Composer dependencies. When the network proxy blocks GitHub zipballs, it seeds the
# Composer cache with `git archive` of the locked commits (same content as the zipball) and retries.
set -uo pipefail

cd "${CLAUDE_PROJECT_DIR:-$(cd "$(dirname "$0")/../.." && pwd -P)}"
[ "$(id -u)" = 0 ] && export COMPOSER_ALLOW_SUPERUSER=1

if composer install --no-interaction --no-progress --prefer-dist >/tmp/ensure-vendor.log 2>&1; then
    exit 0
fi
grep -qE 'Could not authenticate against github.com|Failed to download' /tmp/ensure-vendor.log || { tail -20 /tmp/ensure-vendor.log >&2; exit 1; }

seed_one() {
    local tmp
    tmp=$(mktemp -d)
    mkdir -p "$(dirname "$1")"
    if git -C "$tmp" init -q && git -C "$tmp" fetch -q --depth 1 "$2" "$3" \
        && git -C "$tmp" archive --format=zip --prefix="$4" -o "$1.part" FETCH_HEAD; then
        mv "$1.part" "$1"
    else
        echo "seed failed: $2 $3" >&2
    fi
    rm -rf "$tmp" "$1.part"
}
export -f seed_one

cache=$(composer config cache-files-dir 2>/dev/null | tail -n 1)
php .claude/scripts/composer-dist-plan.php composer.lock "$cache" | tr '\t' '\n' | xargs -n 4 -P 8 bash -c 'seed_one "$@"' _
composer install --no-interaction --no-progress --prefer-dist
