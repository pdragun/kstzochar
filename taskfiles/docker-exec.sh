#!/bin/sh
# Runs a command in a service of this checkout's stack, for task docker:exec:
#
#   sh taskfiles/docker-exec.sh [docker compose exec option...] <service> -- <command>...
#
# A terminal on stdin gets a TTY, so prompts and Ctrl+C reach the command. Otherwise (-T) `docker compose exec`
# doesn't pass a kill of its client on, but the daemon closes the exec's stdin when the client goes. So with stdin
# /dev/null (an agent, a background run) the client reads a FIFO it holds open itself, which never ends, and the
# command runs in a process group of its own, stopped with every process below it (TERM, KILL 10 s later) once that
# stdin closes: a killed `task dev` frees its port. A signal to `task` alone doesn't reach the client, a kill of its
# process group does.
# Stdin with data (a pipe, a file) reaches the command as before, unwatched, as its end can't be told from the
# session's. The watch runs in the container's bash, inline, so it needs no file there, but needs bash; without bash
# 5.1 and setsid the command runs unwatched, as it does where no FIFO can be made.
set -eu

# The container's side: runs "$@" in its own group and stops the group when stdin ends first
watch='if ((BASH_VERSINFO[0] * 100 + BASH_VERSINFO[1] < 501)) || ! command -v setsid >/dev/null; then exec "$@" </dev/null; fi
cmd= watch=
# The command and every process below it, those that left its group too (a Node child spawned detached, such as
# the web server Playwright starts), read before the stop, as an orphan moves to the container init
tree() {
    local -A kids=()
    local pid ppid todo=("$cmd") all=()
    while read -r pid ppid _; do kids[$ppid]+=" $pid"; done < <(procs)
    while ((${#todo[@]})); do
        pid=${todo[0]}
        todo=("${todo[@]:1}" ${kids[$pid]})
        all+=("$pid")
    done
    echo "${all[@]}"
}
# Each process as its pid, parent, group and state
procs() {
    local stat s state ppid pgrp
    for stat in /proc/[0-9]*/stat; do
        { s=$(<"$stat"); } 2>/dev/null || continue
        read -r state ppid pgrp _ <<<"${s##*) }"
        echo "${s%% *} $ppid $pgrp $state"
    done
}
# Whether one of the given pids, or of the command group, is left; not a zombie, which an init that reaps no orphans
# (a server as the container main process) keeps
left() {
    local -A wanted=()
    local pid pgrp state
    for pid; do wanted[$pid]=1; done
    while read -r pid _ pgrp state; do
        [ "$state" != Z ] && { [ "$pgrp" = "$cmd" ] || [ -n "${wanted[$pid]}" ]; } && return 0
    done < <(procs)
    return 1
}
stop() {
    local pids
    pids=$(tree)
    local end=$((${EPOCHREALTIME/[.,]/} + 10000000))
    kill -TERM -- "-$cmd" $pids 2>/dev/null
    # By the clock, not a count of rounds: a scan of /proc takes a while on a busy machine
    while ((${EPOCHREALTIME/[.,]/} < end)); do left $pids || return 0; sleep 0.1; done
    kill -KILL -- "-$cmd" $pids 2>/dev/null || :
}
ended() { [ -z "$cmd" ] || stop; [ -z "$watch" ] || kill "$watch" 2>/dev/null; exit "$1"; }
# Before the command starts, so a signal that comes as soon as it runs does not end this shell and leave it running
trap "ended 143" TERM
trap "ended 130" INT
trap "ended 129" HUP
setsid "$@" </dev/null &
cmd=$!
# Through another descriptor, as bash gives a background command /dev/null for its stdin
exec 3<&0
cat <&3 >/dev/null 3<&- &
watch=$!
exec 3<&-
wait -n -p done "$cmd" "$watch" && status=0 || status=$?
[ "$done" = "$watch" ] && { stop; exit 129; }
kill "$watch" 2>/dev/null
exit "$status"'

# Before the --: the options and the service; after it, the command
n=0
for arg; do
    [ "$arg" = -- ] && break
    n=$((n + 1))
done
if [ "$n" -lt 1 ] || [ "$n" -ge $# ] || [ "$n" -eq $(($# - 1)) ]; then
    echo "docker-exec: usage: sh taskfiles/docker-exec.sh [option...] <service> -- <command>..." >&2
    exit 2
fi
m=$(($# - n - 1))
dir=

if [ -t 0 ]; then
    tty=
    watch=
elif [ /dev/stdin -ef /dev/null ] && dir=$(mktemp -d 2>/dev/null) && mkfifo "$dir/stdin" 2>/dev/null; then
    tty=-T
    exec 3<>"$dir/stdin"
    rm -r "$dir"
    exec 0<&3 3<&-
else
    tty=-T
    watch=
    [ -z "$dir" ] || rm -rf "$dir"
fi

# Reorder to: options, service, the watch (if any), command, moving each word to the end once
i=0
while [ "$i" -lt "$n" ]; do arg=$1; shift; set -- "$@" "$arg"; i=$((i + 1)); done
shift
[ -z "$watch" ] || set -- "$@" bash -c "$watch" docker-exec
i=0
while [ "$i" -lt "$m" ]; do arg=$1; shift; set -- "$@" "$arg"; i=$((i + 1)); done
exec docker compose exec $tty "$@"
