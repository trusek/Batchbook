# Wydanie i powrót do poprzedniej Wersji

Dwa workflow: [wydanie nowej Wersji](#wydanie-nowej-wersji) i [powrót do poprzedniej Wersji](#powrót-do-poprzedniej-wersji). Jak działają skrypt wdrożenia i dziennik wdrożeń: [README](../README.md#wdrożenie-na-serwer-domowy).

Bloki `powershell` uruchamiaj w PowerShellu na PC, z katalogu głównej kopii roboczej (tej, w której jest gałąź `main`). `X.Y` zastąp numerem Wersji. Każdy blok ustawia swoje zmienne sam, więc można je uruchamiać w osobnych sesjach.

## Wydanie nowej Wersji

1. **Czysty i aktualny `main`.**

   ```powershell
   git switch main
   git pull --ff-only
   git fetch --tags
   git status --short --branch
   ```

   Gotowe, gdy ostatnie polecenie wypisze tylko `## main...origin/main`, bez `[ahead …]` i bez plików. W innym przypadku zatrzymaj się: najpierw trzeba wyjaśnić te zmiany.

2. **Zmiany od poprzedniej Wersji.** Commity na `main`, pod każdym jego PR, a na końcu nowe migracje:

   ```powershell
   [Console]::OutputEncoding = [Text.Encoding]::UTF8
   $prev = git tag --list 'v[0-9]*.[0-9]*' --merged HEAD --sort=-version:refname | Select-Object -First 1
   if (-not $prev) { 'Brak poprzedniego tagu: pierwsze wydanie.' } else {
       "Zmiany od ${prev}:"
       foreach ($sha in git rev-list --first-parent --reverse "$prev..HEAD") {
           git log -1 --format='%h %s' $sha
           gh api "repos/{owner}/{repo}/commits/$sha/pulls" --jq '.[] | [.number, .title] | @tsv'
       }
       git diff --name-only --diff-filter=A $prev HEAD -- migrations
   }
   ```

   Opis PR-a i issue, które zamyka: `gh pr view <numer> --json title,url,body,closingIssuesReferences`. Commit bez PR-a opisz na podstawie `git show <sha>`.

   - Brak poprzedniego tagu: to pierwsze wydanie, **1.0**. Nie zbieraj dotychczasowych PR-ów.
   - Tag jest, ale nie ma commitów: nie ma czego wydawać, zakończ.

   Gotowe, gdy znasz treść każdego PR-a, każdego commita bez PR-a i każdej nowej migracji z listy.

3. **Numer i release notes.** Zaproponuj numer: kolejny MINOR (po 1.9 jest 1.10) albo nowy MAJOR z MINOR 0; wagę zmian ocenia Właściciel. W [`CHANGELOG.md`](../CHANGELOG.md), według zasad z jego początku:

   - Porównaj „Niewydane” z listą z kroku 2 i dopisz brakujące istotne zmiany oraz każdą nową migrację.
   - Pod nagłówkiem `## [Niewydane]` wstaw `## [X.Y] - RRRR-MM-DD` z dzisiejszą datą, tak żeby cała treść przeszła do nowej Wersji, a „Niewydane” zostało puste.
   - Na końcu pliku ustaw linki (`W.Z` to poprzednia Wersja):

     ```markdown
     [Niewydane]: https://github.com/trusek/Batchbook/compare/vX.Y...HEAD
     [X.Y]: https://github.com/trusek/Batchbook/compare/vW.Z...vX.Y
     ```

   Wpis Wersji 1.0 to samo „Initial release”, bez sekcji i dopisków, z linkiem `[1.0]: https://github.com/trusek/Batchbook/releases/tag/v1.0`.

   Gotowe, gdy każda istotna zmiana i każda migracja z kroku 2 jest we wpisie (poza 1.0), a `git status --short` pokazuje tylko `CHANGELOG.md`.

4. **Akceptacja Właściciela.** Właściciel zatwierdza numer i pełną treść wpisu. Zgoda obejmuje kroki 5–9, czyli także publikację na GitHubie i wdrożenie. Agent pokazuje numer i treść i kończy turę; dalej idzie dopiero po wyraźnej zgodzie, a po każdej poprawce pyta ponownie. Rezygnacja z wydania: `git restore CHANGELOG.md`.

5. **Commit wydania.** Jedyny commit prosto na `main`, dlatego hook pre-commit wymaga `ALLOW_MAIN`:

   ```powershell
   $v = 'X.Y'
   $env:ALLOW_MAIN = '1'
   git commit -m "Wydanie $v" -- CHANGELOG.md
   Remove-Item Env:ALLOW_MAIN
   git status --short --branch
   ```

   Gotowe, gdy status to `## main...origin/main [ahead 1]`, bez plików.

6. **Tag.** Notatki idą z `CHANGELOG.md` przez plik w UTF-8 bez BOM, ten sam dla tagu i GitHub Release. `--cleanup=whitespace`, bo domyślnie git usuwa z opisu tagu linie od `#`, czyli nagłówki sekcji. Linki z końca `CHANGELOG.md` do notatek nie wchodzą:

   ```powershell
   [Console]::OutputEncoding = [Text.Encoding]::UTF8
   $v = 'X.Y'
   $notes = "$env:TEMP\batchbook-notes.md"
   $changelog = [IO.File]::ReadAllText("$PWD\CHANGELOG.md") -replace "`r", ''
   $entry = [regex]::Match($changelog, "(?ms)^## \[$([regex]::Escape($v))\] .*?\n(.+?)(?=^## |^\[|\z)")
   if (-not $entry.Success) { throw "Brak wpisu $v w CHANGELOG.md" }
   [IO.File]::WriteAllText($notes, $entry.Groups[1].Value.Trim() + "`n")
   git tag -a "v$v" --cleanup=whitespace -F $notes
   git show --no-patch "v$v"
   ```

   Gotowe, gdy ostatnie polecenie pokazuje pełne notatki z nagłówkami i polskimi znakami oraz commit „Wydanie X.Y”.

7. **Push** commita i tagu, razem albo wcale:

   ```powershell
   $v = 'X.Y'
   git push --atomic origin main "v$v"
   ```

   Ochrona `main` wymaga statusu `composer-check`, ale przepuszcza administratora repozytorium: komunikat `Bypassed rule violations` jest oczekiwany. Gdy push został odrzucony, bo `main` na GitHubie poszedł dalej, cofnij niewypchnięte wydanie i zacznij od kroku 1: `git tag -d vX.Y`, potem `git reset --keep HEAD~1`.

   Od tej chwili tag jest niezmienny: poprawka to nowa Wersja.

8. **GitHub Release** z tymi samymi notatkami (plik z kroku 6):

   ```powershell
   $v = 'X.Y'
   gh release create "v$v" --verify-tag --title "Wersja $v" --notes-file "$env:TEMP\batchbook-notes.md"
   ```

   Gotowe, gdy polecenie wypisze adres wydania.

9. **Wdrożenie**, przy uruchomionym Docker Desktop (agent: [z logiem do pliku](agents/server.md#wdrożenie-z-agenta)):

   ```powershell
   powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
   ssh serwer "tail -n 1 batchbook/deployments.log"
   ```

   Gotowe, gdy ostatnia linia dziennika wdrożeń ma nową Wersję, a strona Stanu usług pokazuje jej numer. Nieudane wdrożenie z przyczyny spoza kodu (serwer, pendrive, sieć) powtórz z tego samego tagu. Gdy aplikacja po nim nie odpowiada, skrypt odmówi („First return to a version that works”): najpierw [wróć do poprzedniej Wersji](#powrót-do-poprzedniej-wersji). Zrób to także wtedy, gdy winny jest kod, i wydaj poprawkę. Po sprawdzeniu 1.0 Właściciel usuwa [obraz sprzed Wersji](../README.md#dziennik-wdrożeń).

## Powrót do poprzedniej Wersji

Wdrożenie wypisuje na końcu skrót tych kroków z numerem poprzedniej Wersji. Tu jest całość, razem z decyzją o bazie. Schemat bazy idzie tylko do przodu: migracji w dół nie ma. Bloki `sh` uruchamiaj na serwerze (`ssh serwer`).

1. **Dokąd wracasz.** Dziennik wdrożeń, ślad nieudanego wdrożenia, obrazy na serwerze i Wersja kontenera:

   ```powershell
   ssh serwer "tail -n 20 batchbook/deployments.log"
   ssh serwer "cat batchbook/deployments.pending"
   ssh serwer "docker image ls batchbook"
   ssh serwer "docker inspect --format '{{json .Config.Labels}}' batchbook-app-1"
   ```

   Brak `deployments.pending` (`No such file`) jest normalny. Dziennik wdrożeń zapisuje wdrożenia, a nie powroty przez przestawienie obrazu, więc działającą Wersję podają etykiety kontenera. Wersja, do której wraca się zwykle, to `poprzednia` z linii wycofywanej Wersji, a po nieudanym wdrożeniu `previous` z `deployments.pending`; „brak” znaczy, że nie jest znana i trzeba ją wybrać z dziennika wdrożeń. Gotowe, gdy znasz docelową Wersję X.Y i wiesz, czy `batchbook:X.Y` jest na serwerze. Powrót z 1.0 do obrazu sprzed Wersji: [README](../README.md#dziennik-wdrożeń).

2. **Migracje po X.Y.** Przejrzyj linie dziennika wdrożeń **po** ostatniej linii `Wersja X.Y`, także „nieudane wdrożenie”, a po nich `deployments.pending`: `migrations` to migracje, które nieudane wdrożenie Wersji `version` mogło wykonać, `backup` to kopia bazy sprzed nich. Migracje wszędzie „brak” oznaczają, że baza się nie zmieniła: przejdź do kroku 4.

3. **Decyzja Właściciela o bazie**, zanim cokolwiek przestawisz:

   - **Odtworzenie kopii.** Baza wraca do stanu sprzed migracji, a wszystko, co Właściciel zapisał od tamtej pory, ginie. Właściwa kopia: weź **najwcześniejszą** migrację z kroku 2 i `kopię bazy` z **ostatniego** wpisu, w którym ta migracja występuje. Kopie z późniejszych migracji mają już część nowego schematu, a powtórzona migracja znaczy, że bazę po drodze odtwarzano i wcześniejsza kopia jest za stara.
   - **Powrót na nowszym schemacie.** Dane zostają, a stary kod działa na bazie, której nie zna. Aplikacja wystartuje i tylko ostrzeże o nieznanych migracjach. Zwykle bezpieczne, gdy migracje tylko dodały tabelę albo kolumnę z wartością domyślną; ryzykowne, gdy coś usunęły, zmieniły albo przeliczyły. Co robią, mówią pozycje z nazwą migracji w [`CHANGELOG.md`](../CHANGELOG.md) i pliki w `migrations/`.

   Agent przedstawia obie możliwości z nazwami migracji, nazwą i datą kopii i czeka na wybór.

4. **Przestawienie Wersji**, zależnie od tego, czy obraz jest na serwerze:

   - **Obraz jest na serwerze.** Przy odtwarzaniu kopii najpierw wykonaj [procedurę odtworzenia bazy](../README.md#kopie-zapasowe-bazy) **bez ostatniego `docker compose up -d`**: uruchomiłoby nową Wersję, która od razu powtórzy migracje na odtworzonej bazie. Potem, w każdym przypadku:

     ```sh
     cd ~/batchbook
     docker tag batchbook:X.Y batchbook:prod
     docker compose up -d --no-build --force-recreate
     ```

     Po odtworzeniu kopii usuń jeszcze ślad nieudanego wdrożenia, bo jego migracji nie ma już w bazie, a następne wdrożenie wpisałoby je do dziennika wdrożeń:

     ```sh
     rm -f ~/batchbook/deployments.pending
     ```

     Zmienia się tylko obraz: `compose.yaml` i skrypty na serwerze zostają z ostatniego wdrożenia.

   - **Obrazu nie ma.** Wdróż tag jeszcze raz z PC, z czystego drzewa. Wdrożenie wymaga działającej aplikacji: gdy nie odpowiada, najpierw przestaw `:prod` na dowolną działającą Wersję z `docker image ls batchbook`, jak wyżej.

     ```powershell
     git fetch --tags
     git checkout vX.Y
     powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
     git switch main
     ```

     `git switch main` wykonaj także po nieudanym wdrożeniu: `git checkout` tagu zostawia kopię roboczą poza gałęzią. Przy odtwarzaniu kopii zrób to dopiero **po** wdrożeniu, całą [procedurą](../README.md#kopie-zapasowe-bazy), i na końcu usuń `~/batchbook/deployments.pending`, jak wyżej. Wcześniej się nie da, bo wdrożenie wymaga działającej aplikacji, a ta powtórzyłaby migracje. Gdy wdrożenie się nie udało, bo stary kod nie odpowiada na nowym schemacie, odtwórz kopię tak samo i wdróż ten tag ponownie, żeby trafił do dziennika wdrożeń.

   Gdy aplikacja nie działa, `sh backup-db.sh` z procedury odtwarzania kończy się błędem. Zachowaj wtedy obecną bazę po `docker compose stop app`, a przed kopiowaniem: `docker cp batchbook-app-1:/app/var/data ~/batchbook/data-before-return`.

5. **Sprawdzenie.**

   ```powershell
   ssh serwer "docker exec batchbook-app-1 printenv APP_VERSION"
   ssh serwer "cd batchbook && docker compose ps && docker compose logs --tail 30 app"
   ```

   Gotowe, gdy Wersja to X.Y, `app` jest `Up`, a Właściciel otwiera pulpit i dowolny nastaw bez błędu. Ostrzeżenie o nieznanych migracjach w logu jest oczekiwane tylko po powrocie na nowszym schemacie.

6. **Poprawka** trafia na `main` i wychodzi jako nowa Wersja, zwykłym [wydaniem](#wydanie-nowej-wersji). Tag i GitHub Release wycofanej Wersji zostają.
