# Plan: editing the year's plan (2027-01-01)

Goal: admins create and edit the plan of a whole year on the site. Until now `/plan/{year}` only displayed it, and events were added with SQL.

**Status: step 1 in progress** (branch `feat/plan-editor`), step 2 open.

## Step 1: a table for the whole year

In progress: built with tests, not merged yet.

- `/plan/{year}/upravit`, one row per event: from, to, title, transport types, the multi-day article, remove. Linked from `/plan` and `/plan/{year}` for admins.
- "Uložiť" keeps a new year hidden, "Uložiť a zverejniť" shows it to visitors.
- No migration: `Event` already has every column.

Decisions:

- A row links to an article of the blog section "Viacdňové akcie". Only articles without an event are offered, because the link is one-to-one.
- An event is deleted only when its row is marked. Its invitation, chronicle and article stay, so the `remove` cascades on `Event` are gone.
- Editing a row doesn't change the title or dates of an existing invitation or chronicle.

## Step 2: fill the table from pasted text

Open. A text box takes one event per line, such as `4. 2. – 8. 2. Oravice P, L, Z`, and a button turns the lines into rows to check before saving. Lines it can't read stay in the box. Needs a sample of how the program is really written.

## Left out

- Copying last year's plan: most dates and trips change.
- Editing the list of transport types.
