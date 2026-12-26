# Releasing and returning to the previous Version

Two workflows: [releasing a new Version](#releasing-a-new-version) and [returning to the previous Version](#returning-to-the-previous-version). How the deployment script and the deployment log work: [Deploying to the home server](deployment.md).

Run the `powershell` blocks in PowerShell on the PC, from the directory of the main working copy (the one with the `main` branch). Replace `X.Y` with the Version number. Each block sets its own variables, so they can be run in separate sessions.

## Releasing a new Version

1. **A clean and up-to-date `main`.**

   ```powershell
   git switch main
   git pull --ff-only
   git fetch --tags
   git status --short --branch
   ```

   Done when the last command prints only `## main...origin/main`, without `[ahead …]` and without files. Otherwise stop: those changes have to be explained first.

2. **Changes since the previous Version.** The commits on `main`, under each one its PR, and new migrations at the end:

   ```powershell
   [Console]::OutputEncoding = [Text.Encoding]::UTF8
   $prev = git tag --list 'v[0-9]*.[0-9]*' --merged HEAD --sort=-version:refname | Select-Object -First 1
   if (-not $prev) { 'No previous tag: first release.' } else {
       "Changes since ${prev}:"
       foreach ($sha in git rev-list --first-parent --reverse "$prev..HEAD") {
           git log -1 --format='%h %s' $sha
           gh api "repos/{owner}/{repo}/commits/$sha/pulls" --jq '.[] | [.number, .title] | @tsv'
       }
       git diff --name-only --diff-filter=A $prev HEAD -- migrations
   }
   ```

   The description of a PR and the issue it closes: `gh pr view <number> --json title,url,body,closingIssuesReferences`. Describe a commit without a PR from `git show <sha>`.

   - No previous tag: this is the first release, **1.0**. Do not collect the PRs so far.
   - There is a tag but no commits: there is nothing to release, stop.

   Done when you know the content of every PR, every commit without a PR and every new migration on the list.

3. **Number and release notes.** Propose a number: the next MINOR (after 1.9 comes 1.10) or a new MAJOR with MINOR 0; the Owner judges how significant the changes are. In [`CHANGELOG.md`](../CHANGELOG.md), by the rules at its top:

   - Compare "Unreleased" with the list from step 2 and add the missing notable changes and every new migration.
   - Under the `## [Unreleased]` heading insert `## [X.Y] - YYYY-MM-DD` with today's date, so that all the content moves to the new Version and "Unreleased" stays empty.
   - Set the links at the end of the file (`W.Z` is the previous Version):

     ```markdown
     [Unreleased]: https://github.com/trusek/Batchbook/compare/vX.Y...HEAD
     [X.Y]: https://github.com/trusek/Batchbook/compare/vW.Z...vX.Y
     ```

   The entry of Version 1.0 is just "Initial release", without sections or additions, with the link `[1.0]: https://github.com/trusek/Batchbook/releases/tag/v1.0`.

   Done when every notable change and every migration from step 2 is in the entry (except for 1.0), and `git status --short` shows only `CHANGELOG.md`.

4. **The Owner's approval.** The Owner approves the number and the full content of the entry. The approval covers steps 5–9, so also publishing on GitHub and the deployment. An agent shows the number and the content and ends its turn; it goes on only after explicit approval, and asks again after every correction. Abandoning the release: `git restore CHANGELOG.md`.

5. **Release commit.** The only commit made straight to `main`, which is why the pre-commit hook requires `ALLOW_MAIN`:

   ```powershell
   $v = 'X.Y'
   $env:ALLOW_MAIN = '1'
   git commit -m "Release $v" -- CHANGELOG.md
   Remove-Item Env:ALLOW_MAIN
   git status --short --branch
   ```

   Done when the status is `## main...origin/main [ahead 1]`, without files.

6. **Tag.** The notes go from `CHANGELOG.md` through a UTF-8 file without BOM, the same one for the tag and the GitHub Release. `--cleanup=whitespace`, because by default git removes lines starting with `#` from the tag message, that is the section headings. The links from the end of `CHANGELOG.md` do not go into the notes:

   ```powershell
   [Console]::OutputEncoding = [Text.Encoding]::UTF8
   $v = 'X.Y'
   $notes = "$env:TEMP\batchbook-notes.md"
   $changelog = [IO.File]::ReadAllText("$PWD\CHANGELOG.md") -replace "`r", ''
   $entry = [regex]::Match($changelog, "(?ms)^## \[$([regex]::Escape($v))\] .*?\n(.+?)(?=^## |^\[|\z)")
   if (-not $entry.Success) { throw "No entry for $v in CHANGELOG.md" }
   [IO.File]::WriteAllText($notes, $entry.Groups[1].Value.Trim() + "`n")
   git tag -a "v$v" --cleanup=whitespace -F $notes
   git show --no-patch "v$v"
   ```

   Done when the last command shows the full notes with headings and the commit "Release X.Y".

7. **Push** the commit and the tag, together or not at all:

   ```powershell
   $v = 'X.Y'
   git push --atomic origin main "v$v"
   ```

   The protection of `main` requires the `composer-check` status but lets the repository administrator through: the message `Bypassed rule violations` is expected. When the push was rejected because `main` on GitHub has moved on, undo the unpushed release and start from step 1: `git tag -d vX.Y`, then `git reset --keep HEAD~1`.

   From this moment the tag is immutable: a fix is a new Version.

8. **GitHub Release** with the same notes (the file from step 6):

   ```powershell
   $v = 'X.Y'
   gh release create "v$v" --verify-tag --title "Version $v" --notes-file "$env:TEMP\batchbook-notes.md"
   ```

   Done when the command prints the address of the release.

9. **Deployment**, with Docker Desktop running (agent: [with the log sent to a file](agents/server.md#deploying-from-an-agent)):

   ```powershell
   powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
   ssh serwer "tail -n 1 batchbook/deployments.log"
   ```

   Done when the last line of the deployment log has the new Version and the Service Health page shows its number. Repeat a deployment that failed for a reason outside the code (server, USB drive, network) from the same tag. When the application does not respond after it, the script will refuse ("First return to a version that works"): first [return to the previous Version](#returning-to-the-previous-version). Do that also when the code is to blame, and release a fix. After checking 1.0 the Owner removes [the image from before Versions](deployment.md#deployment-log).

## Returning to the previous Version

A deployment prints a summary of these steps with the number of the previous Version at the end. Here is the whole procedure, including the decision about the database. The database schema only goes forward: there are no down migrations. Run the `sh` blocks on the server (`ssh serwer`).

1. **Where you are returning to.** The deployment log, the trace of a failed deployment, the images on the server and the container's Version:

   ```powershell
   ssh serwer "tail -n 20 batchbook/deployments.log"
   ssh serwer "cat batchbook/deployments.pending"
   ssh serwer "docker image ls batchbook"
   ssh serwer "docker inspect --format '{{json .Config.Labels}}' batchbook-app-1"
   ```

   A missing `deployments.pending` (`No such file`) is normal. The deployment log records deployments, not returns made by switching the image, so the running Version is given by the container's labels. The Version you usually return to is `previous` (`poprzednia` in older lines) from the line of the Version being withdrawn, and after a failed deployment `previous` from `deployments.pending`; "none" ("brak" in older lines) means it is not known and has to be chosen from the deployment log. Done when you know the target Version X.Y and whether `batchbook:X.Y` is on the server. Returning from 1.0 to the image from before Versions: [Deployment log](deployment.md#deployment-log).

2. **Migrations after X.Y.** Go through the lines of the deployment log **after** the last `Version X.Y` line (`Wersja X.Y` in older lines), including "failed deployment" ("nieudane wdrożenie"), and after them `deployments.pending`: `migrations` are the migrations the failed deployment of the Version `version` may have run, `backup` is the database backup from before them. "none" for all migrations means the database has not changed: go to step 4.

3. **The Owner's decision about the database**, before you switch anything:

   - **Restoring a backup.** The database returns to the state from before the migrations, and everything the Owner has saved since then is lost. The right backup: take the **earliest** migration from step 2 and the `database backup` (`kopia bazy` in older lines) from the **last** entry in which that migration appears. Backups from later migrations already have part of the new schema, and a repeated migration means the database was restored along the way and the earlier backup is too old.
   - **Returning on the newer schema.** The data stays, and the old code runs on a database it does not know. The application will start and only warn about unknown migrations. Usually safe when the migrations only added a table or a column with a default value; risky when they removed, changed or recalculated something. What they do is described by the items naming the migration in [`CHANGELOG.md`](../CHANGELOG.md) and the files in `migrations/`.

   An agent presents both options with the names of the migrations and the name and date of the backup, and waits for the choice.

4. **Switching the Version**, depending on whether the image is on the server:

   - **The image is on the server.** When restoring a backup, first carry out the [database restore procedure](backups.md) **without the final `docker compose up -d`**: it would start the new Version, which would immediately repeat the migrations on the restored database. Then, in every case:

     ```sh
     cd ~/batchbook
     docker tag batchbook:X.Y batchbook:prod
     docker compose up -d --no-build --force-recreate
     ```

     After restoring a backup also remove the trace of the failed deployment, because its migrations are no longer in the database and the next deployment would write them to the deployment log:

     ```sh
     rm -f ~/batchbook/deployments.pending
     ```

     Only the image changes: `compose.yaml` and the scripts on the server stay from the last deployment.

   - **The image is not there.** Deploy the tag again from the PC, from a clean tree. A deployment requires a working application: when it does not respond, first switch `:prod` to any working Version from `docker image ls batchbook`, as above.

     ```powershell
     git fetch --tags
     git checkout vX.Y
     powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
     git switch main
     ```

     Run `git switch main` also after a failed deployment: `git checkout` of a tag leaves the working copy outside any branch. When restoring a backup, do it only **after** the deployment, with the whole [procedure](backups.md), and at the end remove `~/batchbook/deployments.pending`, as above. It cannot be done earlier, because a deployment requires a working application, and that application would repeat the migrations. When the deployment failed because the old code does not respond on the new schema, restore the backup in the same way and deploy this tag again, so that it gets into the deployment log.

   When the application does not work, `sh backup-db.sh` from the restore procedure fails. In that case keep the current database after `docker compose stop app` and before copying: `docker cp batchbook-app-1:/app/var/data ~/batchbook/data-before-return`.

5. **Check.**

   ```powershell
   ssh serwer "docker exec batchbook-app-1 printenv APP_VERSION"
   ssh serwer "cd batchbook && docker compose ps && docker compose logs --tail 30 app"
   ```

   Done when the Version is X.Y, `app` is `Up`, and the Owner opens the dashboard and any batch without an error. A warning about unknown migrations in the log is expected only after returning on the newer schema.

6. **The fix** goes to `main` and comes out as a new Version, with an ordinary [release](#releasing-a-new-version). The tag and the GitHub Release of the withdrawn Version stay.
