# Miękkie usuwanie pilnuje globalny filtr Doctrine'a

Usunięte nastawy i wpisy zostają w bazie ze znacznikiem `deletedAt`. Pomija je filtr SQL `soft_delete` (`src/Doctrine/SoftDeleteFilter.php`), włączony domyślnie dla każdego zapytania Doctrine'a: DQL, `findBy`/`findOneBy`, `count`, ładowania relacji. Wpis usuniętego nastawu nie ma własnego znacznika, więc warunek wpisu sprawdza też nastaw.

Odrzuciliśmy ręczne warunki `deletedAt IS NULL` w repozytoriach, którymi aplikacja działała do #12. Każde nowe zapytanie musiało o nich pamiętać, a przegląd wyłapał już jedno pominięcie (`findLastEntryDates` liczyło wpisy usuniętych nastawów).

## Konsekwencje

- `find()` omija filtr: encję, która jest już w mapie tożsamości, zwraca bez zapytania, także gdy jest usunięta. Wyszukiwanie po id idzie przez `findOneBy(['id' => …])`. Reguła PHPStan `tools/PHPStan/NoFindRule.php` zgłasza `find()` na repozytoriach i menedżerze encji.
- Widok, który ma pokazać usunięte rekordy (np. kosz albo przywracanie), wyłącza filtr jawnie: `$em->getFilters()->disable('soft_delete')`.
- Filtr nie ma dostępu do metadanych `Batch`, więc nazwa tabeli nastawów jest w nim wpisana na sztywno. Zmiana nazwy tabeli wymaga zmiany filtra.
