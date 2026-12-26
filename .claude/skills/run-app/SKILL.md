---
name: run-app
description: Start Batchbook locally with demo data on a free port, open it in the browser, and clean up afterwards. Use when asked to run, start, view or screenshot the app, or to check a change in a real browser.
---

# Running the application with demo data

The demo runs in a separate Compose project `<directory>-demo` (`wino2-demo` in the main copy, a separate one in a worktree) with its own database volume. The dev database stays untouched. The code is mounted from the host, so changes in PHP and Twig show after refreshing the page.

## Start

From PowerShell, not from Git Bash (which hangs `docker compose`), with Docker Desktop running:

```powershell
powershell -ExecutionPolicy Bypass -File bin\demo.ps1
```

The script picks a free port, waits until the application responds and fills the database from scratch (`app:seed-demo --force`). At the end it prints the address, e.g. `Demo ready: http://localhost:63077`. Fixed port: `-Port 8090`.

Running it again recreates the demo data. Dates are counted from the current moment.

## Viewing

Open the printed address in the Brave browser with the Claude extension (the `mcp__claude-in-chrome__*` tools).

Without logging in you see the journal as a Guest does: without the edit buttons and Service Health. To see everything, click "Log in" at the bottom of the sidebar and enter the password `test` (public hash in `.env.dev`).

What is in the demo data (`src/Command/SeedDemoCommand.php`):

- 30 visible batches. The blackcurrant mead has more than 50 entries.
- Edge cases: a batch without a date, a batch without entries, plans only, an entry from the moment of seeding and a plan in an hour, entries at 00:00 and 23:59, a long name, a long note without spaces, HTML and emoji in texts, entries with the same time, a plan more than a year ahead.
- Plans for tomorrow and in 3 days, so `docker compose -p wino2-demo exec -T app php bin/console app:reminders:send --dry-run` shows a reminder.
- A deleted batch and deleted entries, with the text "DELETED", which should not be visible anywhere.

## Cleaning up

```powershell
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down
```

Stops the container and removes the demo volume.
