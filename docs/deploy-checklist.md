# Production deploy checklist

Manual production steps that merged pull requests still need. Production runs on shared hosting without Docker (README, "Production"). When a pull request needs such a step, add it here in the same pull request. Remove the items once they have been done on production.

As far as is known (2026-10-25), production hasn't been deployed since before PR #19, so everything below is still open. Check what is on the hosting before going through the list.

## Before the deploy

- [ ] **Decide between gtag.js and Google Tag Manager** ([decision](decisions/ga4-vs-gtm.md)). The deploy replaces the hand-edited production template, which removes the Google Tag Manager snippet that isn't in git.
- [ ] **Set `GA_MEASUREMENT_ID=G-…`** in the production `.env.local` if gtag.js is chosen (PR #25). Use the same ID as the GA4 tag in the Google Tag Manager container, so the property's history continues.
- [ ] **Check for a physical `public/robots.txt`** on the hosting (PR #24). If one exists, it hides the `/robots.txt` route, so remove it.
- [ ] **Rehearse on the test site** with a fresh copy of the production database: drop all tables of the test site's own database first (a leftover `doctrine_migration_versions` makes Doctrine skip the migrations), import the production dump without its `CREATE DATABASE` and `USE` lines (they name the production database), then follow the steps below.
- [ ] **Back up the production database.** MariaDB can't roll back `ALTER TABLE`, and `Version20261224083500` has no way down.
- [ ] **Check `.env.local`** on the hosting: `APP_ENV=prod` and `APP_DEBUG=0` (the committed `.env` says `dev`), and the `serverVersion` in `DATABASE_URL` matches `SELECT VERSION()` (`11.4.14-MariaDB` on 2026-12-24, while the test site was still set to `mariadb-10.5.12`).

## During the deploy

- [ ] **Leave `var/` out of the upload**, as well as `.env.local`, `.env.local.php`, `node_modules/` and `.git/`: a cache built in the container has `/app/…` paths and fails on the hosting with an `open_basedir` error. If one got there, delete the contents of `var/cache/`.
- [ ] `composer install` (new dependencies, e.g. `twig/intl-extra` from PR #19 and `symfony/html-sanitizer` from PR #33), and upload the production asset build (`task build`, in the node container: since Encore 7 and cssnano 9 it needs Node `^22.22.3`, `^24.15` or `>=26` (not 25), so don't build with an older Node on the host).
- [ ] **Run the migrations** with `bin/console doctrine:migrations:migrate`:
  - `Version20000101000000`, the baseline: only recorded, because the tables exist (PR #22);
  - `Version20261008190000`: removes the DBAL 3 type comments (PR #22);
  - `Version20261008190100`: the `location` table (PR #19); it only records itself if the table already exists;
  - `Version20261011152211`: `VARCHAR(255)` for `user.display_name` (PR #28);
  - `Version20261224083500`: adds `event_route.elevation` and `gpx`, which production lacks, and brings the other columns and indexes up to date. Without it, every page that shows a route fails.
- [ ] `bin/console cache:clear`, then `bin/console cache:pool:clear content.cache`. The content cache is stored in the database, so `cache:clear` doesn't empty it (PR #31).

## After the deploy

- [ ] Review the `/cookies` text (PR #26). Accept the banner and check that GA4 Realtime shows the page view (the `…/g/collect` request has `gcs=G101`). Declining must load nothing (PR #27).
- [ ] Fix the first real meeting locations on `/miesta-stretnutia` (PR #23).
- [ ] Submit `https://kst.zochar.sk/sitemap.xml` in Search Console (PR #24).
- [ ] Rich Results Test (Event and Article) and validator.schema.org on a live invitation, blog post and chronicle. Check the microformats with https://pin13.net/mf2/ (PRs #20, #21).
- [ ] Import an invitation's `.ics` and subscribe to `/pozvanky/kalendar.ics` in Google Calendar and Apple Calendar (PR #34).
- [ ] Check the security headers on a live page, e.g. with `curl -I` (PR #33).
- [ ] Retire the Google Tag Manager container if gtag.js was chosen.

## Waiting on input

- `og:image`: needs a picture of about 1200×630 pixels for link previews (PR #25).
