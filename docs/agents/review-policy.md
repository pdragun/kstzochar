# Review policy

What a review finding does to a pull request. The ship skill's step 7 has a fresh context, one that didn't write the
change, sort every finding of a review round into one of the three classes below; only a blocker stops the merge. The
policy is read from the default branch (`git show refs/remotes/origin/<default-branch>:docs/agents/review-policy.md`),
never from the pull request, so a change can't relax the rules it is judged by. Changing it is a pull request of its
own.

## Blocker

A failure that someone hits in real use, which this pull request introduces or makes reachable: wrong output, a
crash, lost or exposed data, a broken caller, a check that passes what it should refuse, or an instruction in a skill,
`AGENTS.md` or another agent text that makes an agent run a wrong command or skip a required one.

A blocker needs evidence, one of:

- a failing test, or a test the finding names exactly enough to write;
- a command and the output it gives at the head (or would give: the input, the code path and the result, step by
  step, from the code the diff shows);
- a concrete input or situation and the wrong result it leads to.

A finding without such evidence is a note, however serious it sounds. A blocker is fixed in this pull request, unless
the user decides otherwise (rejects it, or makes it a follow-up), with a test that fails without the fix (or, for a
change no test can reach, such as a skill's text, the reason in the fix's round).

## Note

Everything else the review reports about this change: nits, naming, wording, comments, style, hardening against
inputs that can't occur, a missing test for behaviour that works, an unlikely case without a concrete way to reach
it, a design opinion, a performance remark without a measured or plainly reachable cost. A note is recorded, not
fixed and not asked about: it goes under `Review notes` in the pull request body. Only a note with a seen failure
goes into the pull request's follow-up issues, one for each area of code, as ship step 7 says (none from the notes of
a pull request that is itself a review-note follow-up). A seen failure is one that a run, a merge, a session or a
user hit, with a link to its log, run, issue or pull request, or one shown with the evidence a blocker needs (above).
A note that only describes a failure someone could hit opens no follow-up issue: it stays under `Review notes`, where
a later failure can link it.

## Pre-existing

A failure that was there before this pull request: the default branch has it too, and the change neither adds a way
to reach it nor makes it worse. It never blocks. It is recorded like a note, and a seen failure (Note) goes into the
follow-up issue for its area.

## How to classify

- Judge each finding on its own text, the diff and the code at the head, which you read with `gh` and `git`; run no
  tests, builds or other commands of the project, and change nothing.
- Ask, in order: is it reachable in real use? Is the evidence there? Does this pull request introduce it or make it
  reachable? A no to the first or second makes it a note; a no to the third makes it pre-existing.
- When unsure between blocker and note, it is a note: the trial that keeps this policy counts the bugs that escape.
- Write one table row per finding: its number, class, a one-line reason, and for a blocker the evidence.
