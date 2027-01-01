# Production deploy checklist

Manual production steps that merged pull requests still need. How to deploy is in the README, "Production"; this file holds only what a particular change needs on top. When a pull request needs such a step, add it here in the same pull request. Remove the items once they have been done on production.

Last deploy: `v0.1.0` on 2026-12-24, with all migrations up to `Version20261224083500`.

## Before the deploy

- [ ] Check that the hosting's PHP has the `intl` extension (#166), in the console (`php -m | grep intl`) and in the site's PHP settings, as the two can differ. The invitation detail pages need it for the Slovak weekday and answer 500 without it.

## During the deploy

- [ ] Run the migration `Version20261225072338` (#166), which adds the nullable column `event_invitation.departure_note`. The invitation pages fail without it.

## After the deploy

- [ ] Enter the plan for 2027 on `/plan/2027/upravit` and publish it: the site has none yet.

- [ ] Check that errors are logged to files (#123): `APP_ENV=prod APP_DEBUG=0 php bin/console no-such-command` must write the error to `var/log/prod-<date>.log`. If it doesn't, `var/log/` is missing or PHP can't write to it.

- [ ] Enter the time, return and route of the upcoming invitations in their fields and delete those lines from the text (#166).

These are left from the deploy of 2026-12-24:

- [ ] Review the `/cookies` text (PR #26). Decline the cookie banner and check that nothing loads from Google (PR #27).
- [ ] Fix the first real meeting locations on `/miesta-stretnutia` (PR #23).
- [ ] Submit `https://kst.zochar.sk/sitemap.xml` in Search Console (PR #24).
- [ ] Rich Results Test (Event and Article) and validator.schema.org on a live invitation, blog post and chronicle. Check the microformats with https://pin13.net/mf2/ (PRs #20, #21).
- [ ] Import an invitation's `.ics` and subscribe to `/pozvanky/kalendar.ics` in Google Calendar and Apple Calendar (PR #34).
- [ ] Retire the Google Tag Manager container ([decision](decisions/ga4-vs-gtm.md)): the site no longer loads it.

## Waiting on input

- `og:image`: needs a picture of about 1200×630 pixels for link previews (PR #25).
