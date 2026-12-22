# Zgłaszanie uwag

Przycisk „Zgłoś uwagę” na dole paska bocznego (tylko dla Właściciela) zakłada issue w [`trusek/Batchbook`](https://github.com/trusek/Batchbook/issues) z etykietą `needs-triage`, ze ścieżką strony, z której zgłoszono ([ADR 0001](adr/0001-zgloszenia-przez-api-github.md)). Repozytorium jest publiczne: do issue trafia tylko tytuł, opis i ścieżka, bez danych nastawów.

Zgłaszanie wymaga tokena GitHuba w zmiennej `GITHUB_TOKEN`. Bez niego dialog mówi, że zgłaszanie nie jest skonfigurowane.

1. Na GitHubie: *Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token*.
2. *Repository access*: *Only select repositories* → `trusek/Batchbook`.
3. *Permissions → Repository permissions → Issues*: *Read and write*. Nic więcej nie jest potrzebne.
4. Ustaw datę wygaśnięcia (najwyżej rok) i zapisz ją sobie: po wygaśnięciu dialog pokaże, że GitHub odrzucił token, i trzeba wygenerować nowy.
5. Wpisz token:
   - na serwerze dopisz do `~/batchbook/app.env` linię `GITHUB_TOKEN=github_pat_…` i uruchom ponownie aplikację (`cd ~/batchbook && docker compose up -d`). Skrypt wdrożenia nie zmienia tego pliku, więc token przetrwa kolejne wdrożenia;
   - lokalnie (opcjonalnie, zgłoszenia trafią do prawdziwego repozytorium) dopisz tę samą linię do `.env.dev.local`.

Testy nigdy nie łączą się z GitHubem: w środowisku `test` klient HTTP jest zastąpiony udawanymi usługami (`tests/Fake/ExternalHttp.php` kieruje żądania do `tests/Fake/GitHubApi.php`).
