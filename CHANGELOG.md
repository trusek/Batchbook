# Historia Wersji

Release notes każdej **Wersji** ([`GLOSSARY.md`](GLOSSARY.md)), od najnowszej. Wpis powstaje przy wydaniu ([workflow](docs/wydania.md#wydanie-nowej-wersji)), w commicie, na którym stoi tag. Ta sama treść jest w opisie tagu i w GitHub Release.

Format wpisu:

```markdown
## X.Y (RRRR-MM-DD)

### Nowe

- Co Właściciel albo Gość może teraz zrobić ([#12](https://github.com/trusek/Batchbook/issues/12))

### Poprawki

- Co działało źle, a teraz działa

### Zmiany techniczne

- Zmiany, których nie widać w aplikacji: wdrożenie, narzędzia, testy, dokumentacja

### Migracje bazy

- `VersionRRRRMMDDGGMMSS`: jedno zdanie, co zmienia w bazie
```

- Po polsku, słowami ze słownika, z punktu widzenia osoby używającej aplikacji.
- Jedna pozycja na PR albo commit bez PR-a, z linkiem do issue, a gdy go nie ma, do PR-a.
- Sekcję bez pozycji pomiń. Wyjątek: „Migracje bazy” jest zawsze, bez migracji z treścią „brak”.
- Numer w nagłówku bez `v`, po nim spacja i data: po nagłówku workflow wydania znajduje notatki.

<!-- Wpisy poniżej, najnowszy na górze. -->
