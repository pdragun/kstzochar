# Production deploy checklist

Manual production steps that merged pull requests still need. How to deploy is in the README, "Production"; this file holds only what a particular change needs on top. When a pull request needs such a step, add it here in the same pull request. Remove the items once they have been done on production.

Last deploy: `v0.3.0` on 2027-01-02, with all migrations up to `Version20261225072338`.

## Moving to kstzochar.sk

The [plan](plans/plan-domain-move-2027-01-02.md) says why. Deploy the release to the new folder; both copies use the same database.

- [ ] Back up the database and the old folder, with its `.env.local`.
- [ ] Upload the release to the new domain's folder, set up like the old one, with PHP 8.5 and `intl`. Upload the main folder's `.htaccess` first, as it keeps the other files from being downloaded, and everything but `.env.local` after it. Only when `https://kstzochar.sk/composer.json` answers 404 although the file is there, copy `.env.local` and set `DEFAULT_URI=https://kstzochar.sk` in it. There is no migration. Clear the caches (README, Production).
- [ ] Check `https://kstzochar.sk`: the home page, the plan, an invitation, a chronicle with a route and its GPX download, signing in and saving an edit. `https://www.kstzochar.sk/plan` must end on the address without `www`.
- [ ] In the old copy's main folder, which the hosting serves, make the file `.htaccess.new` with this one line, with `302` at first. It leaves out the path that renews certificates: the old domain needs a valid one as long as it redirects.

  ```apache
  RedirectMatch 302 ^/(?!\.well-known/acme-challenge/)(?:public/)?(.*)$ https://kstzochar.sk/$1
  ```

- [ ] Put it in place from the hosting's shell, in that folder. The main `.htaccess` is replaced in one step and must never be missing: without it, anyone can download `.env.local` with the database password. The backup goes to `~/htaccess-backup`, which must be outside the site's folder. Paste the commands as one block: each runs only if the one before it worked.

  ```bash
  mkdir -p ~/htaccess-backup \
    && cp .htaccess ~/htaccess-backup/main.htaccess \
    && cp public/.htaccess ~/htaccess-backup/public.htaccess \
    && mv .htaccess.new .htaccess \
    && rm public/.htaccess
  ```

  To go back, in the same folder, then clear `content.cache` on the old copy:

  ```bash
  cp ~/htaccess-backup/public.htaccess public/.htaccess \
    && cp ~/htaccess-backup/main.htaccess .htaccess
  ```

- [ ] Clear `content.cache` on the new copy once more: each copy has its own, so an edit made on the old one in the meantime wouldn't show.
- [ ] Check that these end on the same page of the new domain: `curl -sIL 'https://kst.zochar.sk/plan/2027?a=1%202'`, `curl -sIL https://kst.zochar.sk/pozvanky/kalendar.ics`, an old invitation's link and a picture under `/build/images/`. No address may have `/public/` in it.
- [ ] Change `302` to `301`, the same day if all is well.
- [ ] Search Console: verify the new domain, submit its sitemap, then use "Change of Address" from the old one.
- [ ] Google Analytics: change the address of the data stream. The measurement ID stays.
- [ ] Update links to the site elsewhere (social networks, partner sites).
- [ ] After a month, delete the old copy's code and its `.env.local`, which holds the database password. Keep the folder with the redirecting `.htaccess`, and keep `zochar.sk` paid.

## After the deploy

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
