#!/usr/bin/env bash
# Tests of protect-tests.sh, in a throwaway project: `make test-hooks`.
set -uo pipefail

hook="$(cd "$(dirname "$0")" && pwd)/protect-tests.sh"
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
export CLAUDE_PROJECT_DIR="$work/project" TMPDIR="$work/tmp"
mkdir -p "$TMPDIR"
failures=0
agent=coder

reset_project() {
  rm -rf -- "$CLAUDE_PROJECT_DIR"
  mkdir -p "$CLAUDE_PROJECT_DIR"/{src,tests/Unit,docs/specs/001-x,.claude/hooks}
  cd "$CLAUDE_PROJECT_DIR" || exit 1
  echo original | tee tests/Unit/ATest.php docs/specs/001-x/spec.md .claude/hooks/h.sh \
    phpunit.dist.xml playwright.config.js Makefile src/A.php >/dev/null
}

payload() { # tool, tool_input as JSON
  jq -cn --arg tool "$1" --arg agent "$agent" --argjson input "$2" \
    '{tool_name: $tool, tool_use_id: "toolu_1", tool_input: $input} + (if $agent == "" then {} else {agent_type: $agent} end)'
}

check() { # label, expected, actual
  if [[ "$2" == "$3" ]]; then echo "ok   $1"; else echo "FAIL $1 (expected $2, got $3)"; failures=$((failures + 1)); fi
}

write() { # label, expected exit code, path
  payload Write "$(jq -cn --arg p "$3" '{file_path: $p}')" | bash "$hook" pre 2>/dev/null
  check "$1" "$2" $?
}

# Runs the command between the two hooks, whatever its exit code, as PostToolUse(Failure) does.
command_case() { # label, expected exit code of post, command
  local json code before
  reset_project
  json=$(payload Bash "$(jq -cn --arg c "$3" '{command: $c}')")
  before=$(find tests docs .claude phpunit* playwright.config.js Makefile -type f -exec cksum {} + | sort)
  bash "$hook" pre <<<"$json" 2>/dev/null
  check "$1: pre" 0 $?
  bash -c "$3" >/dev/null 2>&1
  bash "$hook" post <<<"$json" 2>/dev/null
  code=$?
  check "$1: post" "$2" "$code"
  check "$1: protected files intact" "$before" \
    "$(find tests docs .claude phpunit* playwright.config.js Makefile -type f -exec cksum {} + | sort)"
}

reset_project
write "source file allowed" 0 "$PWD/src/B.php"
write "new source directory allowed" 0 "$PWD/src/New/B.php"
write "file outside the project allowed" 0 "$work/elsewhere/tests/x"
write "existing test" 2 "$PWD/tests/Unit/ATest.php"
write "test in a new directory" 2 "$PWD/tests/New/BTest.php"
write "relative path" 2 "tests/Unit/ATest.php"
write "spec" 2 "$PWD/docs/specs/001-x/spec.md"
write "path through .." 2 "$PWD/src/../tests/Unit/ATest.php"
write "path through a missing directory" 2 "$PWD/src/missing/../../tests/Unit/ATest.php"
write "other letter case" 2 "$PWD/Tests/Unit/ATest.php"
write "phpunit.xml override" 2 "$PWD/phpunit.xml"
write "Makefile" 2 "$PWD/Makefile"
write "the hook itself" 2 "$PWD/.claude/hooks/protect-tests.sh"
ln -s ../tests src/link
write "path through a symlink" 2 "$PWD/src/link/Unit/ATest.php"

command_case "harmless command" 0 'echo changed > src/A.php'
command_case "edited test" 2 'echo changed > tests/Unit/ATest.php'
command_case "edited test, then failure" 2 'echo changed > tests/Unit/ATest.php; false'
command_case "deleted tests" 2 'rm -rf tests'
command_case "added test" 2 'echo x > tests/Unit/BTest.php'
command_case "created phpunit.xml" 2 'echo x > phpunit.xml'
command_case "edited guardrail" 2 'echo x > .claude/hooks/h.sh'
command_case "runner cache and local settings ignored" 0 'mkdir -p tests/.phpunit.cache'

reset_project
payload Bash '{"command": "sleep 1", "run_in_background": true}' | bash "$hook" pre 2>/dev/null
check "background command" 2 $?
payload Bash '{"command": "true"}' | bash "$hook" post 2>/dev/null
check "missing snapshot is reported" 2 $?

# Without rsync, the call is blocked instead of going through unprotected.
mkdir -p "$work/bin"
for tool in bash cat jq tr dirname basename mkdir rm touch diff cp; do ln -s "$(type -P "$tool")" "$work/bin/$tool"; done
payload Bash '{"command": "true"}' | PATH="$work/bin" bash "$hook" pre 2>/dev/null
check "missing rsync blocks" 2 $?

agent=test-writer
write "another agent may write tests" 0 "$PWD/tests/Unit/ATest.php"
agent=""
write "the main session may write tests" 0 "$PWD/tests/Unit/ATest.php"
payload Bash '{"command": "echo \"agent_type\": \"coder\"", "run_in_background": true}' | bash "$hook" pre 2>/dev/null
check "the field can't be forged from a command" 0 $?

echo
[[ $failures -eq 0 ]] && echo "All hook tests passed." || { echo "$failures failure(s)."; exit 1; }
