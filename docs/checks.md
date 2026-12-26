# Pre-commit checks

One command runs the file checks (`bin/check-source-files`), redundant docblocks (PHP CS Fixer, `.php-cs-fixer.dist.php`), linters (Twig, YAML, container), PHPStan (`phpstan.dist.neon`) and PHPUnit:

```sh
docker compose run --rm -T app composer check
```

GitHub Actions runs the same command for every pull request and push to `main` (`.github/workflows/check.yml`).

Project rules checked automatically (each has a test in `tests/Tools/`):

- "Now" only from `ClockInterface`: PHPStan reports functions and constructors that read the current time themselves (`tools/PHPStan/NoImplicitNowRule.php`).
- No `find()` on repositories and the entity manager, because it bypasses the soft-delete filter; by id use `findOneBy(['id' => …])` (`tools/PHPStan/NoFindRule.php`, [ADR 0002](adr/0002-soft-delete-via-doctrine-filter.md)).
- Tests only over HTTP: PHPStan reports references to repositories, `EntityManagerInterface` and `Connection` in `App\Tests` (`tools/PHPStan/HttpOnlyTestsRule.php`). Exception: a data migration test (e.g. `tests/EntryDateMigrationTest.php`) sets up the state from before the migration and reads the result through `dbal:run-sql`, when the application no longer allows creating or seeing such a state.
- Files: a BOM at the start of `*.php`, `*.twig`, `*.yaml`, and in Twig `date('Y-m-d\TH:i')` with a single backslash, which Twig swallows; the correct form is `date('Y-m-d\\TH:i')` (`tools/SourceFiles/SourceFileChecker.php`).

Besides these, PHP CS Fixer (`.php-cs-fixer.dist.php`) reports docblocks that repeat the signature ([CODING_STANDARDS.md](../CODING_STANDARDS.md)). The rules come from the tool, so they have no tests of their own. `docker compose run --rm -T app vendor/bin/php-cs-fixer fix` corrects them.

The pre-commit hook from `.githooks/` runs the same command and blocks the commit when something fails.
It checks the whole working copy, not only the files added to the commit.
Install it once in each working copy:

```sh
git config core.hooksPath .githooks
```

In an exceptional situation the hook can be skipped: `git commit --no-verify`.
