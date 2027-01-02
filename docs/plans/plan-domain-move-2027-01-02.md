# Plan: moving the site to kstzochar.sk (2027-01-02)

Goal: the site runs on `https://kstzochar.sk` instead of `https://kst.zochar.sk`. Old links, search results and subscribed calendars keep working.

**Status: proposed**, nothing built. Comes before [mass mailing](plan-mass-mailing-2027-01-02.md), so that the emails link to the new address from the start.

## What was found (2027-01-02)

- `kstzochar.sk` shows the hosting's default page. It has a certificate (also for subdomains). It is in the same hosting package as `kst.zochar.sk` (owner), though the two point to different server addresses.
- Most addresses on the site follow the domain of the request: canonical links, Open Graph, the sitemap, `robots.txt` and structured data. They need no change.
- The old domain is written by hand in the 2% tax link (`templates/base.html.twig`), the calendar export (`src/Service/InvitationCalendar.php`) and the docs.
- Of 40 random pages of the live site, none had a full link to the old domain in its content.

## Decisions

- The new domain gets a folder of its own, and the code moves there. The database stays where it is, and the contact address on the site doesn't change (owner).
- The address is `kstzochar.sk`; `www.kstzochar.sk` redirects to it.
- Every old address redirects (301) to the same path on the new domain, for as long as we have `zochar.sk` (owner). Google asks for at least a year.
- The redirect is a 302 only while it is being checked on the day of the move, because browsers remember a 301 and it can't be taken back.
- The calendar's event ids keep `@kst.zochar.sk`. They are names, not links: changing them would show every event twice in the calendars people imported.

## Step 1: code (one pull request)

In progress, on the branch with this plan.

- The 2% tax link has no domain any more.
- The `.htaccess` in the main folder redirects `www`. The hosting serves that folder, not `public/`, so a redirect in `public/.htaccess` would send visitors to `/public/…`.
- A comment says why the calendar's event ids stay; `InvitationCalendarTest` already checks them.
- The steps of the move are in the [deploy checklist](../deploy-checklist.md).

## Step 2: the move (owner)

Open. The [deploy checklist](../deploy-checklist.md) has the steps. The old copy keeps running until the redirect is on, so there is no outage. To go back while the redirect is a 302, put the old `.htaccess` files back and clear the old copy's `content.cache`, which doesn't know about edits made on the new one. Both copies use one database, so no content is lost.

Visitors notice two things: the cookie banner asks once more, and admins sign in again, because cookies belong to a domain.

## Step 3: after the move

Open. `README.md`, `AGENTS.md` and `docs/agents/` name the new address (one pull request). The owner's steps (Search Console, Google Analytics, links elsewhere) are in the checklist.
