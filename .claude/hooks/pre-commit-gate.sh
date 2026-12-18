#!/usr/bin/env bash
# PreToolUse hook (Bash). Blocks `git commit` until the quality gate passes:
# Pint, Rector (dry run), PHPStan, Deptrac and PHPUnit. Exit code 2 blocks the command.
set -uo pipefail

command=$(jq -r '.tool_input.command // empty')
printf '%s' "$command" | grep -qE '(^|[;&|[:space:]])git([[:space:]]+-[^[:space:]]+([[:space:]]+[^-[:space:]][^[:space:]]*)?)*[[:space:]]+commit([[:space:]]|$)' || exit 0

cd "${CLAUDE_PROJECT_DIR:-$(pwd)}" || exit 0
if [ ! -x vendor/bin/phpunit ]; then
  echo "Quality gate: vendor/ is missing. Run .claude/scripts/ensure-vendor.sh first." >&2
  exit 2
fi

failed=""
run() {
  local name=$1
  shift
  local out
  if ! out=$("$@" 2>&1); then
    failed+=$'\n'"--- $name ---"$'\n'"$(printf '%s\n' "$out" | tail -40)"
  fi
}

run "pint" vendor/bin/pint --test
run "rector" vendor/bin/rector process --dry-run --no-progress-bar
run "phpstan" vendor/bin/phpstan analyse --memory-limit=1G --no-progress
run "deptrac modules" vendor/bin/deptrac analyse --config-file=deptrac.modules.yaml --no-progress
run "deptrac layers" vendor/bin/deptrac analyse --config-file=deptrac.layers.yaml --no-progress
run "phpunit" vendor/bin/phpunit --no-progress

if [ -n "$failed" ]; then
  echo "Commit blocked: the quality gate failed.$failed" >&2
  exit 2
fi
exit 0
