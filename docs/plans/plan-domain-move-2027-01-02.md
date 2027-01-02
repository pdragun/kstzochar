# Plan: moving the site to kstzochar.sk (2027-01-02)

Goal: the site runs on `https://kstzochar.sk` instead of `https://kst.zochar.sk`. Old links, search results and subscribed calendars keep working.

**Status: proposed**, nothing built. Comes before [mass mailing](plan-mass-mailing-2027-01-02.md), so that the emails link to the new address from the start.

## What was found (2027-01-02)

- `kstzochar.sk` shows the hosting's default page. It has a certificate (also for subdomains). It is in the same hosting package as `kst.zochar.sk` (owner), though the two point to different server addresses.
- Most addresses on the site follow the domain of the request: canonical links, Open Graph, the sitemap, `robots.txt` and structured data. They need no change.
- The old domain is written by hand in the 2% tax link (`templates/base.html.twig`), the calendar export (`src/Service/InvitationCalendar.php`) and the docs.
- Of 40 random pages of the live site, none had a full link to the old domain in its content.

## Decisions

- The database stays where it is (owner).
- The contact address on the site stays as it is (owner).
- The address is `kstzochar.sk`; `www.kstzochar.sk` redirects to it.
- Every old address redirects to the same path on the new domain, permanently. Google asks for at least a year; we keep it for as long as we have `zochar.sk`.
- The redirect starts as temporary (302) and becomes permanent (301) once the new site is checked, because browsers remember a permanent one and it can't be taken back.
- The calendar's event ids keep `@kst.zochar.sk`. They are names, not links: changing them would show every event twice in the calendars people imported.
- The test site stays as it is; the redirect names only the exact old host.

## Step 1: hosting (owner)

Open. Find out in the hosting's admin how the new domain can serve the site:

- **Same folder (preferred):** the new domain points to the folder of the present site. One copy of the code, and one upload per release.
- **Folder of its own, if the hosting insists:** the code and `.env.local` are uploaded to the new domain's folder and use the same database. Both copies must be the same release until the redirect is on. The old folder then keeps only an `.htaccess` with the redirect.

## Step 2: code (one pull request)

Open.

- The 2% tax link uses a path without a domain.
- A test that the calendar's event ids don't follow the request's domain, and a comment that says why.
- The redirects in `public/.htaccess`, for the old host and for `www`. With a folder of its own, the old host's rule goes into the old folder instead.
- `README.md` and `AGENTS.md` name the new address, and the deploy checklist gets step 3.

## Step 3: the move (owner, with a checklist)

Open.

1. Back up the code and the database.
2. Make the new domain serve the site, still without the redirect. Set `DEFAULT_URI=https://kstzochar.sk` in `.env.local` and clear the caches, as the README says.
3. Check the new domain: home page, plan, an invitation and a chronicle with a route, a GPX download, images, signing in and saving an edit.
4. Turn on the temporary redirect. Check a deep link, a link with a query string, `/pozvanky/kalendar.ics` and `www`.
5. After a few days without trouble, make the redirect permanent.

To go back before point 5: remove the redirect, and the old address works as before; the content is the same, as there is one database.

## Step 4: after the permanent redirect (owner)

Open.

- Search Console: verify the new domain, submit its sitemap and use "Change of Address" from the old one.
- Google Analytics: change the address of the data stream. The measurement ID stays, so the history continues.
- Update links on other sites and social networks.
- Watch "Not found" errors in Search Console for a month.

Visitors notice two things: the cookie banner asks once more, and admins sign in again, because cookies belong to a domain.
