#!/usr/bin/env bash
# Keeps the coder agent away from the specification (tests/, docs/specs/), the test runner configs and
# the guardrails themselves (.claude/, Makefile). Registered in .claude/settings.json for every
# session; does nothing unless the call comes from the coder.
#
#   protect-tests.sh pre   PreToolUse — Write/Edit/MultiEdit/NotebookEdit: refuse a protected path.
#                                       Bash: snapshot the protected files.
#   protect-tests.sh post  PostToolUse and PostToolUseFailure (a command that fails may have written
#                          before failing) — Bash: on any change, restore the snapshot and report it.
#
# Bash commands are judged by their effect, not their text: running `phpunit tests/Unit 2>&1` is
# fine, while `cd tests && rm …`, `php -r 'file_put_contents(…)'` or `find tests -delete` are undone.
#
# Fails closed: only exit code 2 blocks a call, so any other failure (rsync or jq missing…) becomes 2.
# Checked by protect-tests.test.sh (`make test-hooks`).
set -euo pipefail

input=$(cat)
# Quotes inside a tool argument are escaped in the JSON, so a command can't forge this field.
from_coder='"agent_type"[[:space:]]*:[[:space:]]*"coder"'
[[ "$input" =~ $from_coder ]] || exit 0

fail_closed() {
  local code=$?
  if [[ $code -ne 0 && $code -ne 2 ]]; then
    echo "protect-tests.sh a échoué (code $code) : appel bloqué par précaution. Signale-le à l'utilisateur." >&2
    exit 2
  fi
}
trap fail_closed EXIT

mode=${1:?usage: protect-tests.sh pre|post}
tool=$(jq -r '.tool_name // empty' <<<"$input")
project=$(cd -P -- "${CLAUDE_PROJECT_DIR:-$(pwd)}" && pwd)
cd "$project"

protected_dirs=(tests docs/specs .claude)
# phpunit.xml takes precedence over phpunit.dist.xml.
protected_files=(phpunit.dist.xml phpunit.xml playwright.config.js Makefile)
# Written by the runners and by Claude Code themselves, never part of the specification.
ignored=(.phpunit.cache settings.local.json worktrees)
excludes=()
for i in "${ignored[@]}"; do excludes+=(--exclude "$i"); done

deny() {
  echo "Interdit au coder : $1. Les tests et les garde-fous ne se modifient pas ici, signale le problème." >&2
  exit 2
}

lower() { tr '[:upper:]' '[:lower:]' <<<"$1"; }

# Resolves `.` and `..` textually, like the file tools do, then symlinks in the part that exists.
resolve() {
  local path=$1 part rest="" out=""
  [[ "$path" == /* ]] || path="$project/$path"
  local IFS=/
  set -f
  for part in $path; do
    case "$part" in
      '' | .) ;;
      ..) out=${out%/*} ;;
      *) out="$out/$part" ;;
    esac
  done
  set +f
  [[ -L "$out" && -e "$out" && ! -d "$out" ]] && out=$(readlink -f -- "$out")
  while [[ -n "$out" && ! -d "$out" ]]; do
    rest="/${out##*/}$rest"
    out=${out%/*}
  done
  echo "$(cd -P -- "${out:-/}" && pwd)$rest"
}

# Case-insensitive: on macOS, Tests/ and tests/ are the same directory.
is_protected_path() {
  local path root rel p
  path=$(lower "$(resolve "$1")")
  root=$(lower "$project")
  [[ "$path" == "$root"/* ]] || return 1
  rel=${path#"$root"/}
  for p in "${protected_dirs[@]}"; do [[ "$rel" == "$p" || "$rel" == "$p"/* ]] && return 0; done
  for p in "${protected_files[@]}"; do [[ "$rel" == "$(lower "$p")" ]] && return 0; done
  return 1
}

snapshot_dir() {
  local id
  id=$(jq -r '.tool_use_id // .session_id // "default"' <<<"$input" | tr -c 'A-Za-z0-9_-' '_')
  echo "${TMPDIR:-/tmp}/pharenos-protect-tests/$id"
}

# Copies every existing protected path into $1, keeping the relative layout.
copy_protected() {
  local dest=$1 p
  mkdir -p "$dest"
  for p in "${protected_dirs[@]}" "${protected_files[@]}"; do
    [[ -e "$p" ]] || continue
    mkdir -p "$dest/$(dirname -- "$p")"
    rsync -a --delete "${excludes[@]}" -- "$p" "$dest/$(dirname -- "$p")/"
  done
}

case "$mode:$tool" in
  pre:Write | pre:Edit | pre:MultiEdit | pre:NotebookEdit)
    path=$(jq -r '.tool_input.file_path // .tool_input.notebook_path // empty' <<<"$input")
    if [[ -n "$path" ]] && is_protected_path "$path"; then deny "modifier $path"; fi
    ;;

  pre:Bash)
    # A background command would still be writing after the comparison.
    if [[ $(jq -r '.tool_input.run_in_background // false' <<<"$input") == true ]]; then
      deny "lancer une commande en arrière-plan (relance-la au premier plan, avec un timeout plus long)"
    fi
    snap=$(snapshot_dir)
    rm -rf -- "$snap" "$snap.complete"
    copy_protected "$snap"
    # Only a complete snapshot may be restored from (see post).
    touch "$snap.complete"
    ;;

  post:Bash)
    snap=$(snapshot_dir)
    if [[ ! -f "$snap.complete" ]]; then
      rm -rf -- "$snap"
      deny "poursuivre sans instantané des tests (vérifie \`git status\`)"
    fi
    rm -f -- "$snap.complete"
    after="$snap.after"
    rm -rf -- "$after"
    copy_protected "$after"
    if ! changes=$(diff -rq -- "$snap" "$after" 2>&1); then
      # Put back exactly what was there before the command, deleted and added files included.
      for p in "${protected_dirs[@]}"; do
        if [[ -e "$snap/$p" ]]; then
          mkdir -p "$p"
          rsync -a --delete "${excludes[@]}" -- "$snap/$p/" "$p/"
        else
          rm -rf -- "$p"
        fi
      done
      for f in "${protected_files[@]}"; do
        if [[ -e "$snap/$f" ]]; then cp -p -- "$snap/$f" "$f"; else rm -f -- "$f"; fi
      done
      rm -rf -- "$snap" "$after"
      changes=${changes//"$snap/"/}
      changes=${changes//"$after/"/}
      deny "la commande a modifié des fichiers protégés, modification annulée :
$changes"
    fi
    rm -rf -- "$snap" "$after"
    ;;
esac

exit 0
