#!/usr/bin/env bash
# Keeps the coder agent away from the specification: tests/, docs/specs/ (spec, plan, test plan) and the two
# runner configs (which could otherwise exclude a test folder without touching a test).
#
#   protect-tests.sh pre   PreToolUse  — Write/Edit/MultiEdit/NotebookEdit: refuse a protected path.
#                                        Bash: snapshot the protected files.
#   protect-tests.sh post  PostToolUse — Bash: compare with the snapshot; on any change, restore the
#                                        snapshot and report it to the agent.
#
# Bash commands are judged by their effect, not their text: running `phpunit tests/Unit 2>&1` is
# fine, while `cd tests && rm …`, `php -r 'file_put_contents(…)'` or `find tests -delete` are undone.
set -euo pipefail

mode=${1:?usage: protect-tests.sh pre|post}
input=$(cat)
tool=$(jq -r '.tool_name // empty' <<<"$input")
project=${CLAUDE_PROJECT_DIR:-$(pwd)}
cd "$project"

protected_dirs=(tests docs/specs)
protected_files=(phpunit.dist.xml playwright.config.js)
# Written by the runners themselves, never part of the specification.
ignored=(.phpunit.cache)
excludes=()
for i in "${ignored[@]}"; do excludes+=(--exclude "$i"); done

deny() {
  echo "Interdit au coder : $1. Les tests sont la spécification, signale le problème au lieu de les modifier." >&2
  exit 2
}

is_protected_path() {
  local path=$1 rel dir
  # Resolve the parent directory (the file may not exist yet) so `..` and symlinks can't escape.
  dir=$(dirname -- "$path")
  if [[ -d "$dir" ]]; then
    path="$(cd -P -- "$dir" && pwd)/$(basename -- "$path")"
  fi
  rel=${path#"$(cd -P -- "$project" && pwd)"/}
  for d in "${protected_dirs[@]}"; do [[ "$rel" == "$d" || "$rel" == "$d"/* ]] && return 0; done
  for f in "${protected_files[@]}"; do [[ "$rel" == "$f" ]] && return 0; done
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
    [[ -n "$path" ]] && is_protected_path "$path" && deny "modifier $path"
    ;;

  pre:Bash)
    snap=$(snapshot_dir)
    rm -rf -- "$snap"
    copy_protected "$snap"
    # Only a complete snapshot may be restored from (see post).
    touch "$snap.complete"
    ;;

  post:Bash)
    snap=$(snapshot_dir)
    if [[ ! -f "$snap.complete" ]]; then rm -rf -- "$snap"; exit 0; fi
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
      deny "la commande a modifié les tests, modification annulée :
$changes"
    fi
    rm -rf -- "$snap" "$after"
    ;;
esac

exit 0
