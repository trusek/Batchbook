# Tests

```sh
docker compose run --rm app bin/phpunit
```

The tests are functional (`WebTestCase`, over HTTP) and extend `tests/AppWebTestCase.php`:
the clock is frozen (`MockClock`), the test database (`var/data/test.db`) is built from migrations at the start of a run,
and every test starts with an empty database (transaction rollback by DAMA DoctrineTestBundle).
Exception: `tests/Tools/` contains unit tests of the tools from `tools/` (the rules checked by `composer check`).
