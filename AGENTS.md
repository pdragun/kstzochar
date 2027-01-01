# AGENTS.md

Guidance for coding agents (Claude Code, Codex, Cursor, Copilot, Gemini CLI, …) working in this repository. Claude Code reads it through `CLAUDE.md` and Gemini CLI through `GEMINI.md`, which import it; Codex, Cursor, Copilot and most other agents read `AGENTS.md` directly. Keep project knowledge in this file, not in the agent-specific ones.

## Project

Symfony 8.2 (Doctrine ORM 3, DBAL 4; PHP >= 8.5) website for the Slovak hiking club "KST Žochár Topoľčany" (live: https://kst.zochar.sk). All user-facing content, URLs and route paths are in Slovak (e.g. `/pozvanky`, `/kronika`, `pridat-novu`).

## Local development
<!-- Shared section: copied from the private repository of shared local-development files; change it there (see ## Shared files). -->

The local stack is Docker Compose (FrankenPHP + PHP 8.5, a database, project services), driven by [Task](https://taskfile.dev): `Taskfile.yaml` holds this project's tasks and includes `taskfiles/common.yaml`, the general stack tasks. `task --list` shows them all. File ownership, startup, logs, configuration, permissions, and how ` -- ` arguments reach the tasks that a task calls (read it before writing one): `docs/agents/local-development.md`.

- **Always go through `task`** for anything that runs project code or touches the stack: Docker, PHP, Composer, `bin/console`, PHPUnit, php-cs-fixer, phpstan, rector, npm and Node. Never run `php`, `composer`, `bin/console`, `vendor/bin/*`, `npm`, `node` or `symfony` on the host: the host's PHP and Node differ from the containers' and don't see their environment. Don't call `docker compose exec` or `docker compose run` yourself either. If no task fits, use `task docker:exec COMMAND="…"` (php container) or `task node:exec COMMAND="…"` (node container), or add a task: general ones to `taskfiles/common.yaml`, project ones to `Taskfile.yaml`, personal ones to the git-ignored `Taskfile.local.yml`.
- Commands shown bare elsewhere in this file or in the project's docs mean their task form: `bin/console about` is `task console -- about`, `composer require foo/bar` is `task composer -- require foo/bar`, `bin/phpunit --filter testFoo` is `task test -- --filter testFoo`, `npm run build` is `task npm -- run build`.
- Reading and editing files, `git`, and `docker compose ps` / `logs` on the host are fine.
- **Check a shared checkout first.** Several sessions can work in the same repository, each in a checkout of its own, and one may switch a worktree to its branch while another works there. Before working in a checkout that isn't new, run `task checkout:check -- <branch>`, with the branch you expect it on (the default branch when you start new work there; a detached HEAD on its history passes for it): it fails when the checkout is on another branch, on a detached HEAD off that history, in the middle of a rebase, bisect, merge, cherry-pick or revert, or has uncommitted changes (a linked worktree inside it, such as `.claude/worktrees/<name>`, isn't one), and while a merge run checks a pull request in it (a merge that runs its checks in a checkout, not in a throwaway clone as the merge script does, switches it to the head and runs its checks on its stack; the run writes the checkout into `.git/merge-pr.lock`, which counts only while the run holds that lock, and only in that checkout). It needs Task 3.44.0 or newer: an older one passes the task no arguments, so it ends with the usage message. It only checks, so a session working on the same branch with everything committed passes. When it fails (through `task` always with exit code 201: its message says why), ask before switching the checkout or touching its changes; `git worktree list` shows which checkout has which branch.
- **A stack per checkout.** Each checkout, a worktree too, has its own containers, volumes, database and host ports, so sessions in different checkouts don't share a stack. Make a new worktree with `task worktree:new -- <branch> [<folder>]`, and run `task worktree:setup` in it before any other task there, once it is on its branch: free host ports where it has none (one the harness made), `task up`, then the project's own steps, which go in its `worktree:setup:project` task. Run `task reset` before removing one, as no task reaches its containers and database afterwards.
- **Several agents at once.** One session can work on several issues at once, one agent per issue, each in a new worktree of its own, with its own stack for its checks and its real run. `docs/agents/local-development.md` → Several agents at once has what each agent needs and how their pull requests merge; read it before starting a second agent.
- **Start the stack early.** When the task will run project code (tests, checks, `bin/console`, Composer, npm), check `task ps` at the start and, if the php container isn't running, start `task up` in the background while you read the code, so it's ready when you need it. Don't start it for work that only reads or edits files. If a `task` command still reports `service "php" is not running`, run `task up` first. If Docker itself is unavailable or `task up` fails, report it and stop. Don't fall back to the host's PHP, Composer or Node.
- **Run the tests before changing code.** When the task changes code, run `task test` once before your first edit (in the background once the stack is up), so you know which tests already fail. A failure that was there before your change isn't yours to fix; mention it in your report.
- **Run the app after a change it serves.** `task smoke` requests the routes listed in `taskfiles/smoke-routes` from the running stack, one `<status> <path> [login]` per line (such as `200 /`, `302 /account`, `200 /account login`), and fails when one answers with another status; redirects aren't followed, so a redirect where a page should be fails, and a 500 shows the error page's title. A `login` route gets the session cookie that the project's executable `taskfiles/smoke-login` prints (run in the php container; it creates its user if missing, gets 120 seconds and is killed after them, so it must not wait on anything that can hang; a process it starts and leaves running survives the task). Its user's password is committed, so `smoke-login` must refuse to run unless the app's environment is `dev`, read as `bin/console` reads it (`Dotenv::bootEnv('.env')`, then `$_SERVER['APP_ENV']`, where `composer.json` sets no `extra.runtime` options), also when run by hand; `task smoke` doesn't run it either then (it asks `vendor/autoload_runtime.php`, as `bin/console` does), and fails the `login` routes. Without the file it requests only `/` and fails only on a 5xx. When you add or change a controller, list its routes there: the merge refuses a pull request that changes `src/Controller/` or `config/routes*` but not `taskfiles/smoke-routes`, unless its description has a line `No route: <head sha> <reason>` saying why (such as a comment or a rename that changes no response), which names the current head, so write it again after a push. It runs project code, so it asks first. An unattended `strictloop` session is the exception: `scripts/strictloop-allow` (read from the default branch) lets it run `task check`, `task test` and `task smoke` without a prompt in its worktree's own stack, so before it pushes it runs `task check`, then `task smoke` as its real run, and writes `Ran: <sha>`. It writes `Not run: <sha> <reason>` instead, without that run, where its stack isn't the head's, as it may neither install nor migrate there: the change adds a migration, or an update from the default branch changed `composer.lock`, `package-lock.json` or `migrations/`; and for a change `task smoke` doesn't run (below), unless its rules allow the task that does. The merge runs it on the pull request's head after `task check`, so a route that fails there blocks the merge. It checks the head's own routes file, so a review has to catch a route taken out of it. A change to a script, a task or a tool that this command doesn't run (a console command, an import or report command, a check script) is run through the task that runs it instead, on the pushed head: read its output, and compare it with the default branch's, run in a new worktree with a stack of its own (`git worktree add --detach <folder> refs/remotes/origin/master`, `task worktree:setup` there, and `task --yes reset` before removing it), where the change shouldn't alter it and the output doesn't depend on the head's packages or schema or on what the database holds, which is new and empty there: a difference there that the change doesn't explain is a failure, fixed and run again before the line; output that does depend on them is read on the head alone, and `How it was checked` says so. That run is the change's real run (`Ran: <sha>`); a change that also touches what the app serves runs both. A task that reaches beyond the local stack (sends a message, publishes, deploys) or writes to data you or the user work with (such as the dev database: an import or init-data command, and the comparison's second run too) runs for this only when the user says so: ask, and write `Not run: <sha> <reason>` with that reason only when nobody can give that word (an unattended session, a subagent without the user) or the user declines.
- **After moving, renaming or deleting a file, and after editing the paths a doc names**, run `task docs:paths`: it fails, as the merge does, when `AGENTS.md` or a doc under `docs/` (plans, decisions, designs, reviews and sources aside) still names a path that doesn't exist, and names the file, line and path (`scripts/check-doc-paths.sh`, whose header says what counts as a path). Fix the doc; a path it can't tell is fine, such as one a later step creates, goes in `scripts/check-doc-paths-ignore-own`, with why on a `#` line above it, and `scripts/check-doc-paths-extra` adds files to check, such as the code's comments. The merge runs no checks on a pull request that changes only docs, so this is the only check of such a one.
- **When something fails**, read `var/log/dev.log` / `var/log/test.log` (or `task logs -- php`) before changing code.
- **Makers** prompt by default and hang a non-interactive shell: pass `--no-interaction` and every argument up front.
- **Secrets** never go in a committed `.env*` file. A variable a compose service sets under `environment:` (such as `DATABASE_URL`) beats every `.env*` file inside the container, so `.env.local` can't change it, and its real secret parts don't go in the committed compose files either (throwaway defaults such as `!ChangeMe!` may stay in the dev files, `compose.yaml` and `compose.override.yaml`; a prod file fails without the variable, `${VAR:?}`). Which file secrets go in, the env-file order and its traps: `docs/agents/local-development.md` → Configuration.

```bash
task up                   # build and start the stack (task down stops it, task dr recreates it)
task update               # pull the newest images for the pinned tags (PHP patch releases), rebuild without cache
task ps / task logs [-- <service>]   # services, health and ports / the last 200 log lines (task follow streams them)
task sh / task dbsh       # shell in the php container / database client as the app user
task console -- <args>    # bin/console (alias: task c)
task composer -- <args>   # composer; task install = composer install, cache clear/warmup, assets:install
task cc                   # clear and warm the dev cache (APP_ENV=test task cc for the test cache)
task test [-- <args>]     # prepare the test database, then phpunit, e.g. task test -- --filter testFoo
task check                # all of this project's checks (code style, static analysis, tests)
task smoke                # request the routes of taskfiles/smoke-routes from the running stack
task docs:paths           # every path AGENTS.md and docs/ name exists: after moving or deleting a file
task cs / cs:check        # php-cs-fixer fix / dry run, where installed; also task stan, task rector
task dms / dmm / dmd      # migrations status / migrate / diff, where the project uses migrations
task dv [-- --env=test]   # doctrine:schema:validate
task db:grant-test        # grant the app user its <database>_test databases on an existing volume
task npm -- <args>        # npm in the node container; task build = production assets
task fix-perms            # hand root-owned files and Caddy volumes back to your user (no sudo)
task worktree:new -- <branch>   # a worktree on a new branch, with free host ports; then task worktree:setup in it
task checkout:check -- <branch>   # before working in a checkout that isn't new: on that branch, nothing uncommitted
```

## Local environment

- Services: `php` (FrankenPHP in classic, non-worker mode, workdir `/app`), `database` (MySQL 8.4), `node` (Webpack Encore: `npm install`, then `npm run watch` into `public/build/`; it waits for php, because Encore copies the CKEditor files from `vendor/`). Compose names the containers `<project>-<service>-<n>` (such as `kstzochar-php-1`), so address them through `task` and the service name, not a container name.
- URL: `https://localhost:18443/` (accept the self-signed certificate; plain HTTP `18080` on 127.0.0.1). Caddy listens on the published HTTPS port itself (`SERVER_NAME` carries it), so its HTTP->HTTPS redirect keeps the port.
- DB: `localhost:3311` from the host (127.0.0.1 only), `database:3306` from the containers; database `kstzochar` (+ `kstzochar_test`), user `app`, password `!ChangeMe!`. In Docker, `DATABASE_URL` comes from `compose.yaml` (real env vars win over `.env*` files).
- Fixtures (`src/DataFixtures`) provide the dev and test data, including the admin and member users the tests log in as (e.g. member `jana.novakova@example.com`).
- `task dbr` drops every table (including `doctrine_migration_versions`), migrates and loads fixtures (asks first; `APP_ENV=test task dbr` for the test database). Recreating the schema also resets auto-increment ids, which the tests depend on.
- Static analysis: `task stan` (phpstan level 6, `phpstan.neon`, with phpstan-doctrine and phpstan-symfony; needs the dev container in `var/cache/dev`), `task rector` / `task rector:check` (`rector.php`). `task check` = stan + rector:check + test.

### Tests and the test database

Tests run in `APP_ENV=test`; Doctrine appends `_test` to the database name (`config/packages/doctrine.yaml`), so they use `kstzochar_test`. The functional tests assert against fixture data and the suite mutates it, so `task test` first resets the test database (`task test:setup`, also `task ts` / `task tdbr`: drop, migrate, fixtures), then runs PHPUnit 13 (`symfony/phpunit-bridge` extension) with `memory_limit=1G`, e.g. `task test -- tests/Controller/BlogControllerTest.php` or `task test -- --filter testShowInvitation`. The MySQL init script `docker/mysql/init/10-test-database.sh` creates `kstzochar_test` and grants the `app` user the `kstzochar\_test%` databases, but only on a fresh data volume: on an older volume, `task db:grant-test` applies the grant once (data is kept).

### Migrations

The schema comes from Doctrine migrations (`migrations/`, namespace `DoctrineMigrations`); locally the php container's entrypoint runs `doctrine:migrations:migrate --all-or-nothing` on start. Schema changes go into a new migration (`task dmd`, then review it, then `task dmm`); keep migrations transactional (the default), because `--all-or-nothing` refuses non-transactional ones. Production runs on shared hosting without Docker (the Docker setup is for local development only), so migrations are run there by hand on deploy (README, "Production"). `Version20000101000000` is a baseline with the schema from before migrations existed: on a database that already has the tables (production, which was created with `doctrine:schema:create`) it runs no SQL and is only recorded as executed (not `skipIf()`, because skipped migrations aren't recorded). It checks only that the tables exist, not their columns: production's schema was older than the baseline, and `Version20261224083500` adds what it lacked. So check a schema change against production's real schema (a structure-only dump), not against the baseline.

## Architecture

Rules most changes need:

- All user-facing content, URLs and route paths are Slovak.
- Invitations, chronicles and blogs are created, edited and deleted through `App\Service\EventContentEditor` / `BlogEditor` (take the `EventContentSnapshot` before `handleRequest()`); controllers keep only the flash message and the redirect. Slugs come from `App\Service\SlugGenerator`.
- **Any action that creates, edits or deletes content must call `$contentCache->clear()`**, otherwise the menu, home page and sitemap show stale data (the editors do it).
- `startDate`/`endDate` are the Europe/Bratislava wall-clock time the admin typed, deliberately not UTC: don't convert them on save (00:00 means no time). Only `createdAt`, `publishedAt` and `modifiedAt` are UTC. Conversions live in `App\Service\EventTime`.
- Write actions get `#[IsGranted('ROLE_ADMIN')]` and a line in `AdminAccessTest`.
- CKEditor content is sanitized on save and on render: `|sanitize_html('app.article_sanitizer')`, never `|raw`.
- CKEditor stays at 4.22.1, the last open source version (`ckeditor:install --tag` in `composer.json`): newer ones don't load without a paid licence. Run `ckeditor:install` only with that tag.
- A new cookie goes on `/cookies` (`CookiesController`).
- Tests are functional `WebTestCase`s that assert fixture data; `phpunit.xml.dist` fails the run on notices and warnings from `src/`, and on every deprecation, also a suppressed one and one that a library reports.
- **Menu and breadcrumbs**: KnpMenuBundle builder registered as `app.menu_builder` in `config/services.yaml`, rendered through `templates/extended_knp_menu.html.twig`.
- **Translations**: UI strings are being moved into `translations/messages.sk.yaml` (Slovak only). Prefer adding keys there over hard-coding strings in controllers or templates.
- **Docker**: `Dockerfile` (stages `frankenphp_dev`, `frankenphp_prod`, `assets_builder`), `compose*.yaml`, `frankenphp/` (Caddyfile, php.ini, entrypoint). FrankenPHP runs in classic mode; worker mode has not been tested.
- **Frontend**: Encore 7 (ESM-only, so the config is `webpack.config.mjs`; Babel 8 targets the `browserslist` in `package.json` and adds no polyfills; cssnano minifies the production CSS). Encore entries `app`, `a2lixSfCollection`, `eventPlan` (adds rows in the plan editor), `newLocation` (hides the invitation form's "new location" fieldset behind a button), `cookieConsent` (the cookie banner) and `css/app` (SCSS, Bootstrap 5). Encore also copies images, downloads and the CKEditor assets from `vendor/friendsofsymfony/ckeditor-bundle` into `public/build/`.

Read the matching file in `docs/agents/` before working on that area:

- `content.md`: the domain model (events, invitations, chronicles, routes, locations, blogs), event dates and the calendar export, controllers and editors, slugs, the content cache
- `page-head.md`: title, meta tags, canonical URL, Open Graph, Google Analytics and the cookie banner
- `security.md`: sign-in and throttling, admin access, HTML sanitizing, security headers, GPX downloads
- `testing.md`: how the functional tests are written

## Plans and deploy steps

- Plans for larger changes live in `docs/plans/`, one file per plan, with an index in `docs/plans/README.md`. Update the plan and the index in the same pull request as the work (status per item, decisions, follow-ups). Decisions get a file in `docs/decisions/`, review reports go in `docs/reviews/`.
- A change that needs a manual step on production (a migration, an env var, a cache pool to clear, a check after deploy) adds it to `docs/deploy-checklist.md` in the same pull request.
- **Production:** shared hosting without Docker (the deploy procedure is in `README.md`, Production; the open manual steps of merged changes in `docs/deploy-checklist.md`).

## Adding features: Flex, not hand-wiring
<!-- Shared section: copied from the private repository of shared local-development files; change it there (see ## Shared files). -->

Install new capabilities with `composer require <package>` (e.g. `symfony/lock`,
`symfony/messenger`, `orm-pack`) and let the Flex recipe register the bundle and
generate its config. Don't hand-edit `config/bundles.php` or hand-write a bundle's
base config; that's what the recipe is for. Don't skip a good-fit component just
because it isn't installed yet; installing it is one command.

To bring the recipes up to date after a Composer update or a Symfony upgrade
(`composer recipes --outdated` lists them), follow the `recipes-update` skill,
installed on the machine: `~/.local/share/agent-skills/recipes-update/SKILL.md`
(Claude Code runs it as `/recipes-update`). A recipe update can drop the
project's settings without a conflict; the skill checks each change. When the
skill is missing, say so and ask the user to install the machine's tools, and
don't run `recipes:update` without it meanwhile.

## Conventions
<!-- Shared section: copied from the private repository of shared local-development files; change it there (see ## Shared files). -->

Follow https://symfony.com/doc/current/best_practices.html to write idiomatic
Symfony. These are the defaults for new code: where this file's project
sections or `docs/agents/` describe how this project does it (its controllers,
access checks, locking, services, what production can run), follow those. Don't
change existing code just to match the defaults below.

- Use PHP attributes for framework metadata, and not only on controllers:
  `#[Route]`, `#[MapRequestPayload]`, `#[IsGranted]` on actions, `#[Assert\...]`
  on properties, `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, and
  `#[AsAlias]` / `#[AsTaggedItem]` / `#[Autoconfigure]` on services. No YAML or
  XML routes for your own controllers; `config/routes.yaml` (the import of the
  attribute routes) and recipe-generated route files under `config/routes/` stay.
- Rely on autowiring and autoconfiguration. Type-hint constructor arguments and
  let the container resolve them. Where a type-hint can't express it, stay in the
  class with `#[Autowire]` (parameters, env vars, expressions) or `#[Target]` (one
  of several implementations of an interface). A YAML service definition is the
  last resort, not the first.
- Controllers stay thin and delegate to services: extend `AbstractController`, or
  write invokable `#[AsController]` services where the project does.
- Use the framework for what it already does: Form for server-rendered forms,
  Validator for validation, Serializer for JSON, Messenger for async work (where
  production runs a worker), Security (voters, authenticators) for access control,
  Twig `path()`/`url()` instead of hardcoded URLs.
- Before hand-writing infrastructure (locks, queues, caches, HTTP clients,
  mailers, schedulers) or reaching for a third-party library, check whether a
  Symfony component covers it. It usually does.

Three specifics worth spelling out, because they are easy to get wrong:

- Bind request data with `#[MapRequestPayload]` / `#[MapQueryString]` on action
  arguments, which wires up Serializer and Validator for you, instead of calling
  `json_decode()` or `SerializerInterface` by hand. If neither package is
  installed yet, `composer require` them rather than falling back to manual
  parsing.
- Use constructor property promotion, and `readonly` for DTOs, value objects and
  stateless services.
- Use `symfony/lock` (`LockFactory`) for mutual exclusion instead of a hand-built
  flag or lock file, which looks fine in review and is usually wrong under
  concurrency. To serialize writes to a database row, a row lock (`SELECT … FOR
  UPDATE`, Doctrine's `PESSIMISTIC_WRITE`) inside the transaction is right.

## Discover, don't guess
<!-- Shared section: copied from the private repository of shared local-development files; change it there (see ## Shared files). -->

Framework APIs change between versions and your training data may be stale. Look
things up in the project instead of relying on memory:

- `task console -- about`: versions, environment, paths.
- `task console -- debug:router`, `debug:container`, `debug:autowiring <name>`,
  `debug:config <bundle>`, `config:dump-reference <bundle>`: what exists and how
  it is configured.
- `task console -- lint:container`, plus `lint:twig templates/` and
  `lint:yaml config/` where those packages are installed: validate before running.
- Read the installed source and docblocks under `vendor/`.
- Docs: https://symfony.com/doc/current/ (switch to the version matching
  `composer.json` if it differs).

## Shared files
<!-- Shared section: copied from the private repository of shared local-development files; change it there (see ## Shared files). -->

Some files and `AGENTS.md` sections of this project are copies from a private repository of shared local-development files, which several projects use; a sync pull request (a `chore/local-dev-*` branch) brings its changes. The lists in `docs/agents/shared-files/` name them: a file per line, then a line per shared section, which also carries the comment above under its heading.

Don't change them in this project: the next sync overwrites the change, or stops until someone moves it. In Claude Code, `scripts/shared-file-hook.sh` asks the user before an edit of one of them. Change them in the shared repository instead: the private GitHub repository of this project's owner (the owner of `origin`) whose description is "Master copies of shared local-development files" (`gh repo list <owner> --limit 1000 --json name,description --jq '.[] | select(.description == "Master copies of shared local-development files") | .name'`); your machine's own agent instructions may say where its checkout is. Without access to it, tell the user what should change there and why. Notes for this project alone go in a section of its own, not in a shared one. Two exceptions: the Claude Code project settings (.claude/settings.json) keep this project's own allow, ask and deny rules and its enabledPlugins beside the shared settings, and a shared .issueloop/config or .strictloop/config keeps this project's own reviewer and shadow-reviewer lines (.strictloop/config a second-reviewer line too), so add those here.

## Shipping changes
<!-- Shared section: copied from the private repository of shared local-development files; change it there (see ## Shared files). -->

To ship a change (branch, commit, plan update, pull request, merge when asked), follow the ship skill, which is installed on the machine, not kept in this repository: `~/.local/share/agent-skills/ship-pr/SKILL.md`, whichever agent or account you work in; on a machine whose tools were installed before that path existed, `$CLAUDE_CONFIG_DIR/skills/ship-pr/SKILL.md` in the Claude Code configuration folder (`~/.claude/skills/ship-pr/SKILL.md` where that variable is unset). Claude Code runs it as `/ship-pr` (Claude Code's own `/ship` is another command). When both are missing, the machine lacks the workflow's tools: say so and ask the user to install them from the repository that holds this workflow, and don't ship by another procedure meanwhile.
