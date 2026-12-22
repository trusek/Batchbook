# Sprawdzenia przed commitem

Jedno polecenie uruchamia sprawdzenia plików (`bin/check-source-files`), zbędne docblocki (PHP CS Fixer, `.php-cs-fixer.dist.php`), lintery (Twig, YAML, kontener), PHPStan (`phpstan.dist.neon`) i PHPUnit:

```sh
docker compose run --rm -T app composer check
```

To samo polecenie uruchamia GitHub Actions dla każdego pull requesta i pushu do `main` (`.github/workflows/check.yml`).

Reguły projektu sprawdzane automatycznie (każda ma test w `tests/Tools/`):

- „Teraz” wyłącznie z `ClockInterface`: PHPStan zgłasza funkcje i konstruktory, które same czytają bieżący czas (`tools/PHPStan/NoImplicitNowRule.php`).
- Bez `find()` na repozytoriach i menedżerze encji, bo omija filtr miękkiego usuwania; po id `findOneBy(['id' => …])` (`tools/PHPStan/NoFindRule.php`, [ADR 0002](adr/0002-miekkie-usuwanie-przez-filtr-doctrine.md)).
- Testy tylko przez HTTP: PHPStan zgłasza w `App\Tests` odwołania do repozytoriów, `EntityManagerInterface` i `Connection` (`tools/PHPStan/HttpOnlyTestsRule.php`). Wyjątek: test migracji danych (np. `tests/EntryDateMigrationTest.php`) ustawia stan sprzed migracji i odczytuje wynik przez `dbal:run-sql`, gdy aplikacja nie pozwala już takiego stanu utworzyć ani zobaczyć.
- Pliki: BOM na początku `*.php`, `*.twig`, `*.yaml` oraz w Twigu `date('Y-m-d\TH:i')` z pojedynczym backslashem, który Twig zjada; poprawnie `date('Y-m-d\\TH:i')` (`tools/SourceFiles/SourceFileChecker.php`).

Poza nimi PHP CS Fixer (`.php-cs-fixer.dist.php`) zgłasza docblocki, które powtarzają sygnaturę ([CODING_STANDARDS.md](../CODING_STANDARDS.md)). Reguły pochodzą z narzędzia, więc nie mają własnych testów. Poprawia je `docker compose run --rm -T app vendor/bin/php-cs-fixer fix`.

Hook pre-commit z `.githooks/` uruchamia to samo polecenie i blokuje commit, gdy coś nie przechodzi.
Sprawdza całą kopię roboczą, nie tylko pliki dodane do commita.
Zainstaluj go raz w każdej kopii roboczej:

```sh
git config core.hooksPath .githooks
```

W wyjątkowej sytuacji hook można pominąć: `git commit --no-verify`.
