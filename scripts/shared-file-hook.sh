#!/bin/sh
# Claude Code PreToolUse hook for Edit, MultiEdit and Write: asks the user before a session changes a file or an
# AGENTS.md section that docs/agents/shared-files/*.md lists, since those are copies from the private repository of
# shared local-development files and the next copy overwrites a change made here, or stops on it (## Shared files in
# AGENTS.md). It asks rather than refuses: some such edits belong here (a project's own permission rule in
# .claude/settings.json, a fix tried here first and taken back into the shared repository).
#
# The edited file's own checkout holds the lists it is compared with, so an edit in a worktree reads the worktree's.
# A listed file: every edit asks. A file with listed sections: the edit is applied to the file's current text, and it
# asks when the text of a listed section differs before and after (a section runs from its heading line to the next
# heading of the same or a higher level outside fenced code blocks; line ends compare without a carriage return). An
# Edit whose old text isn't in the file as it stands (Claude Code also matches curly quotes to straight ones) can't be
# compared, so it asks too. A symlink is followed to the file it changes. Anything else, a file outside a git checkout,
# a checkout without lists, or a machine without jq 1.6 or later: no answer, so the usual permission rules decide.
#
# The decision itself is scripts/shared-file-hook.jq next to this script; without it, no answer either.
# Reads the hook's JSON on stdin; prints a PreToolUse "ask" decision or nothing; always exits 0. POSIX sh, git, jq 1.6+.
set -u

command -v jq >/dev/null 2>&1 || exit 0
program="$(dirname -- "$0")/shared-file-hook.jq"
[ -f "$program" ] || exit 0
input=$(cat) || exit 0
path=$(printf '%s' "$input" | jq -r '.tool_input.file_path // empty' 2>/dev/null) || exit 0
[ -n "$path" ] || exit 0
case "$path" in
    /*) ;;
    *) path="${CLAUDE_PROJECT_DIR:-$PWD}/$path" ;;
esac

# The nearest existing folder, without symlinks, so the path compares with git's top level
dir=$(dirname -- "$path")
rest=$(basename -- "$path")
while [ ! -d "$dir" ]; do
    rest="$(basename -- "$dir")/$rest"
    dir=$(dirname -- "$dir")
done
dir=$(cd "$dir" 2>/dev/null && pwd -P) || exit 0
# An edit through a link (CLAUDE.md -> AGENTS.md) changes the file it points to
if [ -L "$dir/$rest" ] && target=$(readlink -f -- "$dir/$rest" 2>/dev/null) && [ -n "$target" ]; then
    rest=$(basename -- "$target")
    dir=$(cd "$(dirname -- "$target")" 2>/dev/null && pwd -P) || exit 0
fi
root=$(git -C "$dir" rev-parse --show-toplevel 2>/dev/null) || exit 0
case "$dir/$rest" in
    "$root"/*) rel=${dir#"$root"}/$rest; rel=${rel#/} ;;
    *) exit 0 ;;
esac

lists=""
for list in "$root"/docs/agents/shared-files/*.md; do
    [ -f "$list" ] || continue
    lists="$lists$(cat "$list")
"
done
[ -n "$lists" ] || exit 0

if [ -f "$root/$rel" ]; then
    current="$root/$rel"
else
    current=/dev/null
fi

printf '%s' "$input" | jq -c --arg rel "$rel" --arg lists "$lists" --rawfile current "$current" -f "$program" 2>/dev/null
exit 0
