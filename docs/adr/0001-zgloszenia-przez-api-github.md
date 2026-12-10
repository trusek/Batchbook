# Zgłoszenia uwag wysyła serwer przez API GitHuba

Przycisk „Zgłoś uwagę” zakłada issue w `trusek/Batchbook` z etykietą `needs-triage`. Robi to serwer aplikacji przez REST API GitHuba, z tokenem fine-grained (tylko „Issues: write” do tego repozytorium) w zmiennej `GITHUB_TOKEN` w `.env`.

Odrzuciliśmy prostszą drogę: link do formularza „New issue” na github.com z wypełnionym tytułem, treścią i etykietą. Nie wymaga ona ani tokena, ani kodu po stronie serwera, ale wyprowadza z aplikacji i wymaga zalogowania do GitHuba w przeglądarce, także na telefonie. Chcieliśmy formularza w aplikacji i wysyłki jednym kliknięciem.

## Konsekwencje

- Aplikacja ma pierwszy sekret poza `APP_SECRET` i pierwszą zewnętrzną usługę. Token wpisuje się ręcznie do `.env` na serwerze, a skrypt wdrożenia go nie dotyka. Do kontenera trafia przez sekcję `environment:` w `compose.yaml`, tak jak `APP_SECRET`.
- Token wygasa (najpóźniej po roku). Aplikacja rozpoznaje wygasły token, brak uprawnień i niedostępność GitHuba i pokazuje dla każdego przypadku osobny komunikat. Bez tokena dialog od razu mówi, że zgłaszanie nie jest skonfigurowane.
- Repozytorium jest publiczne, więc do issue trafia tylko ścieżka strony, bez danych nastawów.
