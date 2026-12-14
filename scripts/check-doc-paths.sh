#!/bin/sh
# Fails when a doc names a path in the repository that doesn't exist, so a file moved or deleted without updating the
# docs that name it stops the merge instead of sending the next reader to a file that isn't there.
#
# Reads AGENTS.md and docs/**/*.md except docs/plans/, docs/decisions/, docs/design/, docs/reviews/ and docs/sources/
# (plans and records name files that don't exist yet or any more), plus the files of the git glob pathspecs in
# scripts/check-doc-paths-extra (one per line, such as src/**/*.ts for paths in code comments, or docs/plans/**/*.md),
# and prints `<file>:<line>: <path> doesn't exist` for each miss. Only docs git tracks are read, so an untracked draft
# in the checkout doesn't fail a merge.
#
# A path is the text between backticks when it is one word with a `/` or a known file extension. Not a path: a word
# with a `/` whose first folder doesn't exist and that has no known extension (a branch such as origin/master,
# owner/repo), a URL, a `~/` or absolute path (files on the machine), a `../` or `...` path, a path into `.git/`, a
# word that starts with a `.` and has no `/` (an extension such as .ts), anything with a glob character or a space, a
# `<placeholder>`, a `$VAR` or `{{template}}`. A trailing `:12` (a line) or `#anchor` is dropped. A path through a
# symlinked folder isn't checked.
#
# Fenced code blocks are skipped: a line that starts with ``` or ~~~ after any indentation, a quote's > or a list marker
# opens one, and a line of only the same character, at least as long, closes it. The Markdown is read line by line, not
# parsed, so these cases go unchecked rather than wrongly reported: a line that starts with inline code of three
# backticks (```x``` text) opens a block that never closes, so the rest of that doc isn't checked; inline code wrapped
# across lines, or a backtick without a partner on its line, ends the reading of that line or pairs the next spans
# wrongly. Indented code blocks (no fence) are read like text.
#
# It resolves against the repository's root, in git's view of the checkout: files git tracks or would (untracked ones
# it doesn't ignore), not deleted ones; a folder that holds one; a path without its extension (an import such as
# src/core/store); a bare file name (no `/`) found in any folder. A git-ignored path, such as a generated file or
# dist/, counts as existing, as it exists only after a build or on the machine. scripts/check-doc-paths-roots lists
# further folders, one per line, that paths are also resolved against (src for a Godot project, whose docs write
# paths as res:// sees them).
#
# A path the check can't tell is fine (one created later on purpose, a name of something outside the repository) goes
# in scripts/check-doc-paths-ignore-own, one per line as the doc writes it, with why on a `#` line above it;
# scripts/check-doc-paths-ignore holds the ones the shared docs name that this project may not have. The optional files
# named here, and scripts/merge-policy-own, count as existing, as the docs name them whether a project has them or not.
#
# POSIX sh, git and awk, on the host: no container needed. Exit 0 when every path exists, 1 on a miss, 2 on an error.
set -u

top=$(git rev-parse --show-toplevel 2>/dev/null) || { echo "check-doc-paths: not in a git checkout" >&2; exit 2; }
cd "$top" || exit 2
tmp=$(mktemp -d) || exit 2
trap 'rm -rf "$tmp"' EXIT
trap 'exit 2' HUP INT TERM

extra=scripts/check-doc-paths-extra
roots=scripts/check-doc-paths-roots
for f in "$extra" "$roots" scripts/check-doc-paths-ignore scripts/check-doc-paths-ignore-own; do
    if [ -e "$f" ] && { [ ! -f "$f" ] || [ ! -r "$f" ]; }; then
        echo "check-doc-paths: can't read $f" >&2
        exit 2
    fi
done
# Each config file without carriage returns (a file saved with CRLF), comments, blank lines or spaces around a line
clean() {
    [ -e "$1" ] || return 0
    tr -d '\r' <"$1" | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//' -e '/^#/d' -e '/^$/d'
}
{ clean scripts/check-doc-paths-ignore && clean scripts/check-doc-paths-ignore-own; } >"$tmp/skip" &&
    clean "$extra" >"$tmp/extra" &&
    clean "$roots" | sed -e 's:^\(\./\)*::' -e 's:/*$::' -e '/^$/d' >"$tmp/roots" ||
    { echo "check-doc-paths: can't read its config files" >&2; exit 2; }

# git's file names one per line, as they are (-z: not quoted, as git quotes a name with a `"`, `\` or control character)
ls_files() {
    git ls-files -z "$@" >"$tmp/z" && tr '\0' '\n' <"$tmp/z"
}
ls_files --cached --others --exclude-standard >"$tmp/listed" &&
    ls_files --deleted >"$tmp/deleted" &&
    ls_files --cached -- AGENTS.md ':(glob)docs/**/*.md' >"$tmp/all-docs" ||
    { echo "check-doc-paths: git ls-files failed" >&2; exit 2; }
grep -Ev '^docs/(plans|decisions|design|reviews|sources)/' "$tmp/all-docs" >"$tmp/docs"
set --
while IFS= read -r line; do
    set -- "$@" ":(glob)$line"
done <"$tmp/extra"
if [ $# -gt 0 ]; then
    ls_files --cached -- "$@" >>"$tmp/docs" ||
        { echo "check-doc-paths: git ls-files failed on $extra" >&2; exit 2; }
fi

# The candidates that aren't in git's view, as <doc> TAB <line> TAB <path>
awk -v listed="$tmp/listed" -v deleted="$tmp/deleted" -v ignore="$tmp/skip" -v roots="$tmp/roots" '
function add(f,    rest, p, d, r) {
    for (r in root) if (index(f, r "/") == 1) add(substr(f, length(r) + 2))
    file[f] = 1
    rest = f
    d = ""
    while ((p = index(rest, "/")) > 0) {
        if (d == "") top[substr(rest, 1, p - 1)] = 1
        d = d substr(rest, 1, p - 1)
        dir[d] = 1
        d = d "/"
        rest = substr(rest, p + 1)
    }
    if (d == "") top[f] = 1
    basename[rest] = 1
    if (match(rest, /[^.]\.[^.]+$/)) stemmed[substr(f, 1, length(f) - length(rest) + RSTART)] = 1
}
# Without a trailing `#anchor` or `:12` (a line), a final . , or ; of the sentence and a leading ./
function norm(s) {
    sub(/[^.][.,;]$/, substr(s, length(s) - 1, 1), s)
    sub(/#[A-Za-z0-9_-]*$/, "", s)
    sub(/:[0-9]+(-[0-9]+)?(:[0-9]+)?$/, "", s)
    while (substr(s, 1, 2) == "./") s = substr(s, 3)
    return s
}
function check(s,    path, last, e, first, slash, rest, p, i) {
    gsub(/^[ \t]+|[ \t]+$/, "", s)
    if (s == "" || s ~ /[ \t]/ || index(s, "://") || s ~ /^[~\/$@]/) return
    s = norm(s)
    if (s ~ /^\.git(\/|$)/) return
    if (s !~ /^[]A-Za-z0-9._\/+()[-]+$/) return
    if (s ~ /\/\// || s ~ /(^|\/)\.+(\/|$)/) return
    path = s
    sub(/\/+$/, "", path)
    if (path == "") return
    slash = index(path, "/") > 0
    if (!slash && substr(path, 1, 1) == ".") return
    last = path
    sub(/.*\//, "", last)
    e = ""
    if (match(last, /[^.]\.[A-Za-z0-9]+$/)) e = tolower(substr(last, RSTART + 2))
    if (slash) {
        first = path
        sub(/\/.*/, "", first)
        if (!(first in top) && !(e in ext)) return
    } else if (!(e in ext)) return
    if ((path in file) || (path in dir) || (path in stemmed) || (s in skip) || (path in skip)) return
    # Through a symlink git lists (a listed file as a folder of the path): git looks no further, so it is not checked
    rest = path
    p = 0
    while ((i = index(substr(rest, p + 1), "/")) > 0) {
        p += i
        if (substr(rest, 1, p - 1) in file) return
    }
    if (!slash && (path in basename)) return
    print doc "\t" ln "\t" s
}
function spans(line,    rest, p, tick, q) {
    rest = line
    while ((p = index(rest, "`")) > 0) {
        rest = substr(rest, p)
        match(rest, /^`+/)
        tick = substr(rest, 1, RLENGTH)
        rest = substr(rest, RLENGTH + 1)
        if ((q = index(rest, tick)) == 0) return
        check(substr(rest, 1, q - 1))
        rest = substr(rest, q + length(tick))
    }
}
BEGIN {
    n = split("md markdown mdx json jsonc json5 yaml yml toml ini cfg conf neon xml csv txt lock dist " \
              "ts tsx mts cts js jsx mjs cjs vue svelte php twig py rb go rs java kt kts swift dart gradle " \
              "sh bash zsh gd gdshader tscn tres godot uid import html htm css scss sass less sql " \
              "svg png jpg jpeg gif webp ico woff woff2 ttf", e, " ")
    for (i = 1; i <= n; i++) ext[e[i]] = 1
    # Its own files, which the docs name for every project, also one that has none of them
    n = split("check-doc-paths-extra check-doc-paths-roots check-doc-paths-ignore check-doc-paths-ignore-own", e, " ")
    for (i = 1; i <= n; i++) skip["scripts/" e[i]] = 1
    # The project file of the merge policy, which the shared docs name and a project may not have
    skip["scripts/merge-policy-own"] = 1
    while ((getline f < deleted) > 0) gone[f] = 1
    while ((getline f < roots) > 0) root[f] = 1
    while ((getline f < listed) > 0) if (!(f in gone)) add(f)
    while ((getline f < ignore) > 0) {
        skip[f] = 1
        skip[norm(f)] = 1
        entry = norm(f)
        sub(/\/+$/, "", entry)
        skip[entry] = 1
    }
}
{
    doc = $0
    if ((doc in seen) || (doc in gone)) next
    seen[doc] = 1
    md = doc ~ /\.(md|markdown|mdx)$/
    fence = ""
    ln = 0
    while ((r = (getline line < doc)) > 0) {
        ln++
        sub(/\r$/, "", line)
        # A fence after any indentation, a quote or a list marker (- ```sh, 1. ```sh); the line itself, inline code
        # on it included, is not read
        if (md && fence == "" && match(line, /^[ \t>]*(([-*+]|[0-9]+[.)])[ \t]+)?(```+|~~~+)/)) {
            fence = substr(line, RSTART, RLENGTH)
            sub(/^[^`~]*/, "", fence)
            indent = RLENGTH - length(fence)
            continue
        }
        if (fence != "") {
            # Closed by a line of the same character, at least as long, and nothing else
            # (indented at most three columns more than the opening one: deeper, it is text of the block)
            t = line
            match(t, /^[ \t>]*/)
            deep = RLENGTH
            sub(/^[ \t>]*/, "", t)
            sub(/[ \t]+$/, "", t)
            if (deep <= indent + 3 && substr(t, 1, 1) == substr(fence, 1, 1) && t ~ /^(`+|~+)$/ &&
                length(t) >= length(fence)) fence = ""
            continue
        }
        spans(line)
    }
    if (r < 0) {
        print "check-doc-paths: can'\''t read " doc > "/dev/stderr"
        failed = 1
    }
    close(doc)
}
END { if (failed) exit 2 }
' "$tmp/docs" >"$tmp/candidates" || exit 2

# A git-ignored path exists only after a build (or on this machine), so it isn't a miss. Asked for each form the path
# can have in .gitignore: with a root in front, and as a folder where it has no extension (a pattern such as
# public/build/ matches only a folder, which git can't tell a path that doesn't exist is)
awk -F '\t' -v roots="$tmp/roots" '
function form(s, p) {
    print s "\t" p
    if (p !~ /\/$/ && p !~ /\.[^\/]*$/) print s "\t" p "/"
}
BEGIN { while ((getline f < roots) > 0) root[f] = 1 }
{
    form($3, $3)
    for (r in root) form($3, r "/" $3)
}
' "$tmp/candidates" | sort -u >"$tmp/forms" || exit 2
# A path through a symlink on disk (an ignored one too, which git doesn't list) isn't checked: git check-ignore stops
# on it ("beyond a symbolic link")
cut -f2 "$tmp/forms" | sort -u >"$tmp/asked"
: >"$tmp/beyond"
while IFS= read -r p; do
    d=${p%/}
    while case $d in */*) true ;; *) false ;; esac do
        d=${d%/*}
        if [ -L "$d" ]; then
            printf '%s\n' "$p" >>"$tmp/beyond"
            break
        fi
    done
done <"$tmp/asked"
grep -vxF -f "$tmp/beyond" "$tmp/asked" | git check-ignore --no-index --stdin >"$tmp/ignored"
[ $? -le 1 ] || { echo "check-doc-paths: git check-ignore failed" >&2; exit 2; }
cat "$tmp/beyond" >>"$tmp/ignored"

awk -F '\t' -v ignored="$tmp/ignored" -v forms="$tmp/forms" '
BEGIN {
    while ((getline f < ignored) > 0) ignore[f] = 1
    while ((getline f < forms) > 0) {
        split(f, part, "\t")
        if (part[2] in ignore) generated[part[1]] = 1
    }
}
!($3 in generated) && !(($1 ":" $2 ": " $3) in said) {
    said[$1 ":" $2 ": " $3] = 1
    print $1 ":" $2 ": " $3 " doesn'\''t exist"
    misses++
}
END {
    if (misses) {
        fflush()
        print misses " path(s) named above don'\''t exist in git'\''s view of the checkout. Fix the doc, or list the" \
              " path in scripts/check-doc-paths-ignore-own with why on a # line above it." > "/dev/stderr"
        exit 1
    }
}
' "$tmp/candidates"
