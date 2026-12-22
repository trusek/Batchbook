# Testy

```sh
docker compose run --rm app bin/phpunit
```

Testy są funkcjonalne (`WebTestCase`, przez HTTP) i dziedziczą po `tests/AppWebTestCase.php`:
zegar jest zamrożony (`MockClock`), baza testowa (`var/data/test.db`) powstaje z migracji na początku przebiegu,
a każdy test startuje na pustej bazie (rollback transakcji przez DAMA DoctrineTestBundle).
Wyjątek: `tests/Tools/` to testy jednostkowe narzędzi z `tools/` (reguł sprawdzanych przez `composer check`).
