# Plan: editing the year's plan (2027-01-01)

Goal: admins create and edit the plan of a whole year on the site. Until now `/plan/{year}` only displayed it, and events were added with SQL.

**Status: step 1 done** (PR #174), step 2 in progress (PR #175).

## Step 1: a table for the whole year

Done in PR #174.

- `/plan/{year}/upravit`, one row per event: from, to, title, transport types, the multi-day article, remove. Linked from `/plan` and `/plan/{year}` for admins.
- "Uložiť" keeps a new year hidden, "Uložiť a zverejniť" shows it to visitors.
- No migration: `Event` already has every column.

Decisions:

- A row links to an article of the blog section "Viacdňové akcie". Only articles without an event are offered, because the link is one-to-one.
- An event is deleted only when its row is marked. Its invitation, chronicle and article stay, so the `remove` cascades on `Event` are gone.
- Editing a row doesn't change the title or dates of an existing invitation or chronicle.

## Step 2: fill the table from pasted text

In progress in PR #175: built with tests, not merged yet.

A text box below the table takes one event per line and "Vyplniť tabuľku" turns the lines into rows to check before saving. It reads what the club writes: CSV (`3.-7.2.,Oravice,"P,L"`) and cells copied from a spreadsheet.

Decisions:

- Parsed on the server, so it has tests and works without JavaScript. Nothing is saved by it.
- A line without a readable date or title, or with an unknown transport type, stays in the box, so nothing is lost unseen.
- Only rows with the date, title and transport types in cells of their own are read (decided after two review rounds). Plain text (`4. 2. – 8. 2. Oravice P, L`) was dropped and stays in the box: nothing marks where its title ends, so each fix of a misread line uncovered another.
- An event the table already has on that day with the same title isn't added again; when its end or transport types differ, its line stays in the box.
- Text still in the box when the plan is saved is shown again with a warning.
- The multi-day article isn't guessed; the admin picks it.

## Left out

- Copying last year's plan: most dates and trips change.
- Editing the list of transport types.
