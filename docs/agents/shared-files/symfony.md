# Shared files: symfony

These files and `AGENTS.md` sections are copied into this project from the private repository of shared local-development files (see `## Shared files` in `AGENTS.md`): change them there, not here. A file per line, then a line per shared section. Two exceptions: `.claude/settings.json` also takes this project's own allow, ask and deny rules and its enabledPlugins, and `.issueloop/config` and `.strictloop/config` their own `reviewer` and `shadow-reviewer` (`.strictloop/config` a `second-reviewer` too), which belong here.

- `.claude/settings.json`
- `.editorconfig`
- `.issueloop/config`
- `.strictloop/.gitignore`
- `.strictloop/config`
- `docs/agents/local-development.md`
- `docs/agents/shared-files/symfony.md`
- `scripts/check-commands`
- `scripts/check-doc-paths-ignore`
- `scripts/check-paths`
- `scripts/issueloop-allow`
- `scripts/merge-policy`
- `scripts/strictloop-allow`
- `taskfiles/checkout-check.sh`
- `taskfiles/common.yaml`
- `taskfiles/db-grant-test.sh`
- `taskfiles/docker-exec.sh`
- `taskfiles/permission-rules.json`
- `taskfiles/smoke.php`
- `taskfiles/worktree-new.sh`
- `AGENTS.md` section `## Adding features: Flex, not hand-wiring`
- `AGENTS.md` section `## Conventions`
- `AGENTS.md` section `## Discover, don't guess`
- `AGENTS.md` section `## Local development`
