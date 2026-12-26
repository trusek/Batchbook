# Development environment: pitfalls

The commands for running and testing are in [Running](../running.md) and [Tests](../tests.md). Here are only the things you cannot see in the configuration.

## Before you report work as finished

`composer check` must pass ([Pre-commit checks](../checks.md)). The pre-commit hook works only in a copy where `core.hooksPath` has been set. A fresh working copy (e.g. an agent's worktree) does not have it, so install the hook or run `check` by hand.

## Docker on Windows

- **`dockerDesktopLinuxEngine … cannot find the file`** means Docker Desktop is not running. Ask the owner to start it and wait.
- **Run Docker from PowerShell, not from Git Bash.** `docker compose run` with a bind mount hangs when called from Git Bash. From PowerShell it works. Exception: the pre-commit hook calls `docker compose run -T` (without a TTY) from Git Bash, and that worked when #10 was implemented. Whether `-T` is always enough is being checked in #13.
- **Every working copy has its own Compose project.** The project name is the directory name, so the containers and volumes of the copies (e.g. an agent's worktree) do not collide. Start the dev server of a second copy on a free port: `$env:HTTP_PORT=8081; docker compose up`.

## Files from PowerShell have a BOM

PowerShell 5.1 with `-Encoding utf8` (`Set-Content`, `Out-File`) writes UTF-8 with a BOM. PHP with a BOM fails with "Namespace declaration statement has to be the very first statement". `composer check` reports a BOM in `*.php`, `*.twig` and `*.yaml`. Save files with the Write/Edit tool. If the BOM is already there, remove it in Git Bash:

```sh
sed -i '1s/^\xEF\xBB\xBF//' file.php
```

## Fresh working copy

`vendor/` and `assets/vendor/` are not in the repo. The entrypoint installs dependencies only when the server starts (`docker compose up`), not for `docker compose run … bin/phpunit`. So in a new copy start with `composer install` ([command](../running.md)).

- Tests get an error page instead of the application's page, or buttons are missing: there is no `assets/vendor/`. Run `docker compose run --rm app php bin/console importmap:install`.
- `post-install-cmd` reports "DirectoryLoader not found": clear `var/cache/*` and repeat `composer install`. The script stops at `cache:clear`, so `importmap:install` did not run either.

## Database and migrations

- The test database is built only from migrations (`tests/bootstrap.php`), not from the entity schema. Every entity change requires a migration, otherwise the tests run on the old schema.
- Before `make:migration`, migrate the dev database to the latest version (`doctrine:migrations:migrate`). Otherwise the generated migration will repeat the changes from the previous ones.

## Symfony and Twig

- **CSRF:** a hand-written `csrf_token('<id>')` is stateless only when `<id>` is on the `framework.csrf_protection.stateless_token_ids` list (`config/packages/csrf.yaml`). Add a new identifier to that list.
- **Dates in Twig:** the letter `T` in a format needs a double backslash: `date('Y-m-d\\TH:i')`. With a single one you get `2026-11-24CET18:00`. `composer check` reports it.

## CSS

The `:focus-visible` rule is at the end of `assets/styles/app.css`. Buttons with `all: unset` remove the focus outline, so the rule must come after them. Add new styles before it.
