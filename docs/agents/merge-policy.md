# Merge policy

How the merge script (merge-pr.sh) reads the merge policy for a merge by policy (`merge-pr.sh --policy`), the
unattended merge without the user's words. Read it before you change or review `scripts/merge-policy` or
`scripts/merge-policy-own`, so a review checks the files against what the script does instead of guessing.

## The two files

- `scripts/merge-policy` is the group's, a shared file: change it in the private repository of shared local-development
  files, not here.
- `scripts/merge-policy-own` is this project's: the `mode` line and the paths only this project has.

The script reads both from the default branch (`origin/<default-branch>`), never from the pull request, so a pull
request can't loosen the policy it is merged under. A file that doesn't exist there counts as empty.

## The lines

One per line. A line starting with `#` and a blank line are ignored; a `#` after a line's words is not a comment.

- `mode observe|enforce`: only in `scripts/merge-policy-own` (in the group's file it refuses, so a sync can't switch a
  whole group). Without one, `observe`: the run goes through every rule and check, says it would merge, and merges
  nothing. `enforce` merges.
- `protect <glob>`: from both files, added together. A changed path it matches is left to the user.
- `max-added <lines>`: the most code lines a pull request may add, a whole number without a leading zero. The own
  file's line wins over the group's; with neither, nothing merges by policy. Not counted: the lines of a path a `test`
  line of `scripts/check-paths` matches (unless a `skip` line matches it too, such as a test folder's README, or git
  quotes it), and a renamed or moved file's unchanged lines. A file whose lines can't be counted (a binary file)
  refuses.

Any other line refuses the run, and so do two `mode` or two `max-added` lines in one file, a `mode` other than
`observe` or `enforce`, a `protect` with no glob or with a space in it (one glob per line, so a trailing comment
refuses too).

## How a `protect` line matches

- The glob is a shell `case` pattern over the whole changed path, from the repository's root: `protect Taskfile.yaml`
  matches only the root's Taskfile, not `<folder>/Taskfile.yaml`.
- `*` crosses `/`: `protect */package.json` matches `<folder>/package.json` and `<folder>/<sub>/package.json`, but
  not the root's.
- Dot files are nothing special: `protect .env*` matches `.env` and `.env.local`; `*` alone would match them too.
- A glob ending in `/` covers everything under that folder: `protect scripts/` matches `scripts/<file>` and
  `scripts/<sub>/<file>`.
- A rename counts under its old and its new path, so moving a file out of a protected folder is protected too. A
  deletion counts as a change.
- A changed path git has to quote (a control character, a quote or a backslash in it) refuses, as whether it is
  protected can't be told.

## Protected without a line

- Every path a `docs/agents/shared-files/*.md` file lists on the default branch: the first `code` word of each line
  starting with `- `, matched as that exact path only. A shared section's line names `AGENTS.md`, so `AGENTS.md` is
  protected as a whole wherever a section of it is shared.
- The policy's two files and the check lists (`check-commands`, `check-commands-own` and `check-paths` in `scripts/`),
  whatever the policy says.

So a `protect` line for one of these changes nothing; the group files' lines for folders such as `scripts/` cover
what else is in them.

## What it reports

Before any refusal, without refusing, lines starting `merge-pr: policy report: ` say when a `protect` line matches no
file on the default branch (a typo, or a folder renamed since) and when a pull request adds more than 80% of
`max-added` in code lines, or over it ("over max-added M by N code lines"), with its test lines beside. In `observe`
mode the "would merge" line gives the lines the pull request adds and deletes, code and test apart, so the runs show
where to set `max-added`.
