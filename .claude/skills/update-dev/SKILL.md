---
name: update-dev
description: Pull the current branch and bring the local dev environment (Docker container, Composer and importmap dependencies, dev database schema) up to date with it. Use when asked to update the app or the database without naming the server, or after switching branches. Deploying to the home server is `docs/agents/server.md`.
---

# Updating the dev environment

"Update the app/database" without a word about the server means this environment: the Compose project of the current working copy (`wino2` in the main one) and its dev database. Change the home server only on an explicit request to deploy.

## Steps

Everything from PowerShell (Git Bash hangs `docker compose`), with Docker Desktop running. Send long output to a file and read the end.

0. **Code.** `git pull --ff-only` on the current branch. The owner's uncommitted changes stay in the directory, and the pull succeeds as long as it does not touch the same files. When the pull fails (the branches diverged, a conflict with local changes, a branch without an upstream), stop and show the owner the git message. They choose the solution (merge, rebase, stash). Done when git prints `Already up to date.` or the list of pulled changes.
1. **Container.** `docker compose up -d --build`. Starts a stopped container and rebuilds the image when `Dockerfile` or `docker/` has changed. Done when `docker compose ps` shows `app` as `Up`.
2. **Dependencies.** The entrypoint installs them only when `vendor/` is missing, so after a change of `composer.lock` it has to be done by hand:

   ```powershell
   docker compose exec -T app composer install --no-interaction *> $env:TEMP\update-dev.log; "exit: $LASTEXITCODE"; Get-Content $env:TEMP\update-dev.log -Tail 12
   ```

   Done when the exit code is 0 and `importmap:install [OK]` is at the end. The error "DirectoryLoader not found": clear `var/cache/*` and repeat.
3. **Database.** `docker compose exec -T app php bin/console doctrine:migrations:migrate --no-interaction`. This is the owner's dev database: migrations only forward, no `doctrine:schema:*` and no deleting the volume.
4. **Check.** `docker compose exec -T app php bin/console doctrine:migrations:up-to-date` prints `[OK] Up-to-date!`, and `docker compose ps` shows `app` as `(healthy)`.

## Report

Tell the owner what changed in each step: which commits came with the pull, whether the image was rebuilt, whether Composer installed anything, which migrations ran (version names) and at what address the application runs (<http://localhost:8080> by default).
