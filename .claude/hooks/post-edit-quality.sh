#!/usr/bin/env bash
# PostToolUse hook (Edit|Write|MultiEdit).
# 1. Formats the edited PHP file with Pint.
# 2. Runs Deptrac (module boundaries + layers) when the file is under src/.
# A Deptrac violation exits with code 2, so Claude gets the report and must fix it.
set -uo pipefail

file=$(jq -r '.tool_input.file_path // empty')
[ -n "$file" ] || exit 0
case "$file" in *.php) ;; *) exit 0 ;; esac
[ -f "$file" ] || exit 0

cd "${CLAUDE_PROJECT_DIR:-$(pwd)}" || exit 0
[ -x vendor/bin/pint ] || exit 0

php -l "$file" >/dev/null 2>&1 || exit 0
vendor/bin/pint --quiet "$file" >/dev/null 2>&1 || true

case "$file" in
  */src/*|src/*) ;;
  *) exit 0 ;;
esac

report=""
for config in deptrac.modules.yaml deptrac.layers.yaml; do
  if ! out=$(vendor/bin/deptrac analyse --config-file="$config" --no-progress 2>&1); then
    report+=$'\n'"[$config]"$'\n'"$(printf '%s\n' "$out" | grep -E 'must not depend|Uncovered|Error:' | head -20)"
  fi
done

if [ -n "$report" ]; then
  echo "Deptrac found forbidden dependencies after editing $file:$report" >&2
  echo "Fix the dependency direction (see AGENTS.md, Architecture). Do not add entries to the baselines." >&2
  exit 2
fi
exit 0
