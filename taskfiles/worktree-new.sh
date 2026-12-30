#!/bin/sh
# A new worktree with host ports of its own, so its stack runs beside the other checkouts'. Run on the host by
# `task worktree:new -- <branch> [<folder>]`: it makes the branch from origin's default branch (after a fetch), by default
# beside the main checkout as <main folder>-<branch>, and writes HTTP_PORT, HTTPS_PORT, HTTP3_PORT and DATABASE_PORT to
# the worktree's git-ignored .env.ports.local, which taskfiles/common.yaml has Compose read after .env.
# Each project has ten sets of ports in a range of its own from 20000 up, made from compose.yaml's name:, clear of the
# projects' defaults and of the ports the system hands out. The first set is taken that no checkout of this repository
# names and no running container publishes. Another project's stopped stack is out of its sight.
# `worktree-new.sh --ports` (task worktree:setup) only gives the worktree it runs in its ports, for one made another way,
# such as by an agent's harness. It writes nothing in the main checkout, which keeps the defaults, nor over a file.
# Exit codes: 0 made (or nothing to do), 2 a wrong call or a failure (nothing is made unless the message says so).
fail() {
    echo "$1" >&2
    exit 2
}
usage() {
    fail "Usage: task worktree:new -- <branch> [<folder>] (by default beside the main checkout: <main folder>-<branch>)."
}
# A folder's part of its Compose project's name, as taskfiles/common.yaml makes it
key() {
    printf '%s' "${1##*/}" | tr '[:upper:]' '[:lower:]' | sed 's/[^a-z0-9_-]\{1,\}/-/g'
}
# One run at a time per repository, so two agents' worktrees don't pick the same ports. fd 8 isn't passed on to git or
# docker, whose background processes could keep it
lock() {
    common=$(git rev-parse --git-common-dir) || fail "git failed, so the repository couldn't be found; nothing was made."
    if command -v flock >/dev/null 2>&1; then
        exec 8>"$common/worktree-new.lock" || fail "Can't open $common/worktree-new.lock; nothing was made."
        flock -w 300 8 || fail "Another task worktree:new held this repository's lock for 5 minutes; nothing was made."
    fi
    checkouts=$(git worktree list --porcelain 8>&- | sed -n 's/^worktree //p')
    main=$(printf '%s\n' "$checkouts" | head -n 1)
    [ -n "$main" ] || fail "git failed, so the worktrees couldn't be listed; nothing was made."
}
# Fails where another worktree than $1 has the Compose project of the folder $1, and with it the stack and the database
apart() {
    printf '%s\n' "$checkouts" | sed 1d | while IFS= read -r path; do
        [ "$path" = "$1" ] || [ "$(key "$path")" != "$(key "$1")" ] || { echo "$1 would share its stack and database with $path, as their folders' names give one Compose project; name another folder; nothing was made." >&2; exit 2; }
    done || exit 2
}
# The first free set, into $http, $https and $database. $1 is the text of compose.yaml
pick() {
    name=$(printf '%s\n' "$1" | sed -n "s/^name:[[:space:]]*[\"']\{0,1\}\([A-Za-z0-9_-]\{1,\}\).*/\1/p" | head -n 1)
    [ -n "$name" ] || fail "compose.yaml has no name:, which the ports are made from; nothing was made."
    sum=$(printf '%s' "$name" | cksum | cut -d ' ' -f 1)
    first=$((20000 + sum % 300 * 40))
    taken=$(printf '%s\n' "$checkouts" | while IFS= read -r path; do
        [ ! -f "$path/.env.ports.local" ] || sed -n 's/^[A-Z0-9_]*_PORT=\([0-9]\{1,\}\)$/\1/p' "$path/.env.ports.local"
    done)
    # "<name><tab>127.0.0.1:20001->443/udp, [::]:8000-8002->8000-8002/tcp": the host side, ranges expanded
    if published=$(docker ps --format '{{.Names}}{{"\t"}}{{.Ports}}' 2>/dev/null 8>&-); then
        taken="$taken
$(printf '%s\n' "$published" | grep -oE ':[0-9]+(-[0-9]+)?->' | tr -d ':>' | awk -F - '
            { last = ($2 == "") ? $1 : $2; for (p = $1 + 0; p <= last + 0; p++) print p }')"
    else
        echo "Docker didn't answer, so only the other checkouts' ports were checked, not running containers'." >&2
    fi
    taken=" $(printf '%s' "$taken" | tr '\n' ' ') "
    http=$first
    while [ "$http" -lt $((first + 40)) ]; do
        https=$((http + 1))
        database=$((http + 2))
        case "$taken" in
            *" $http "* | *" $https "* | *" $database "*) http=$((http + 4)) ;;
            *) return ;;
        esac
    done
    echo "No free ports from $first to $((first + 39)); nothing was made. Checkouts that have some:" >&2
    printf '%s\n' "$checkouts" | while IFS= read -r path; do
        [ ! -f "$path/.env.ports.local" ] || echo "  $path" >&2
    done
    fail "In one that is finished (merged, nobody works in it) run task --yes reset, then git worktree remove <path> from the main checkout. A running container can hold some too (docker ps)."
}
write_ports() {
    # HTTP/3 is the same number over UDP, as in the projects' defaults
    printf 'HTTP_PORT=%s\nHTTPS_PORT=%s\nHTTP3_PORT=%s\nDATABASE_PORT=%s\n' "$http" "$https" "$https" "$database" \
        >"$1/.env.ports.local" || fail "Can't write $1/.env.ports.local, so its stack would ask for the default ports."
    echo "$1 has https://localhost:$https, http://localhost:$http and the database on port $database (.env.ports.local)."
}

if [ "$1" = --ports ]; then
    [ $# -eq 1 ] || usage
    top=$(git rev-parse --show-toplevel) || fail "git failed, so the checkout couldn't be found; nothing was written."
    lock
    if [ "$top" = "$main" ]; then
        echo "This is the main checkout, which keeps the default ports."
    elif [ -s "$top/.env.ports.local" ]; then
        echo "$top has its ports in .env.ports.local already."
    else
        apart "$top"
        pick "$(cat "$top/compose.yaml")"
        write_ports "$top"
    fi
    exit 0
fi
{ [ $# -eq 1 ] || [ $# -eq 2 ]; } && [ -n "$1" ] || usage
branch=$1
case "$branch" in -* | HEAD) fail "$branch isn't a valid branch name." ;; esac
git check-ref-format "refs/heads/$branch" || fail "$branch isn't a valid branch name."
lock
! git show-ref --verify --quiet "refs/heads/$branch" || fail "The branch $branch exists already; nothing was made."
if [ -n "$2" ]; then
    folder=${2%/}
    # A relative folder counts from where `task` was run
    case "$folder" in /*) ;; *) folder=${WORKTREE_NEW_CWD:-$PWD}/$folder ;; esac
else
    folder=$main-$(printf '%s' "$branch" | sed 's/[^A-Za-z0-9._-]\{1,\}/-/g')
fi
[ ! -e "$folder" ] || fail "$folder exists already; nothing was made."
apart "$folder"

# An SSH agent can refuse a signature for a moment, so a failed fetch is tried again
try=1
until git fetch --quiet origin 8>&-; do
    [ "$try" -lt 5 ] || fail "git fetch origin failed $try times; nothing was made."
    try=$((try + 1))
    sleep "${WORKTREE_NEW_FETCH_WAIT:-5}" 8>&-
done
default=$(git symbolic-ref --quiet refs/remotes/origin/HEAD) ||
    fail "origin/HEAD is missing (git remote set-head origin --auto sets it); nothing was made."
compose=$(git show "$default:compose.yaml") || fail "$default has no compose.yaml; nothing was made."
pick "$compose"
git worktree add --quiet --no-track -b "$branch" "$folder" "$default" 8>&- ||
    fail "git worktree add failed; check git worktree list and git branch for anything half made."
write_ports "$folder"
echo "Next, in $folder: task worktree:setup"
