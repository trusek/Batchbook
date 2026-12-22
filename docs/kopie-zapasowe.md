# Kopie zapasowe bazy

Kopie bazy leżą na pendrivie w serwerze: `/mnt/backup/batchbook/app-RRRRMMDD-GGMMSS.db` (czas serwera). Robi je `bin/backup-db.sh`, uruchamiany bez argumentów:

- codziennie o 3:00 czasu serwera z crona użytkownika `wojtek` (linijkę ze znacznikiem `# batchbook-backup` instaluje `bin/deploy.ps1`, skrypt leży w `~/batchbook/backup-db.sh`),
- przez `bin/deploy.ps1` przed wdrożeniem z nowymi migracjami.

Skrypt robi spójną kopię z działającego kontenera (`VACUUM INTO`, potem `docker cp`) i zapisuje ją tylko wtedy, gdy różni się od najnowszej kopii. Starych kopii nie kasuje. Pisze tylko do katalogu z plikiem-znacznikiem `.batchbook-backup` (montowanie pendrive'a: #41); bez znacznika kończy się błędem i niczego nie tworzy, żeby kopie nie trafiały na dysk systemowy. Kod wyjścia 0 = zapisano albo bez zmian, 1 = błąd.

Każdy przebieg zapisuje też w kontenerze aplikacji plik stanu `var/data/backup-status` (wynik, czas, komunikat), z którego korzysta [stan usług](stan-uslug.md). Każdy przebieg dopisuje jedną linię do `~/batchbook/backup.log`: `zapisano app-….db`, `bez zmian (najnowsza kopia app-….db)` albo `błąd: <powód>`. Cron dopisuje tam też wyjście uruchomienia, więc widać błędy, których skrypt sam nie zapisze (np. brak skryptu). Przebiegi z crona i z wdrożenia nie nakładają się: drugi czeka na pierwszy (`flock`).

```sh
ssh serwer "tail -n 20 batchbook/backup.log"
ssh serwer "ls -l /mnt/backup/batchbook"
```

**Odtworzenie bazy z kopii** (na serwerze, `ssh serwer`):

```sh
cd ~/batchbook
sh backup-db.sh                     # najpierw kopia obecnego stanu
docker compose stop app
docker compose run --rm --no-deps -v /mnt/backup/batchbook:/backup:ro app \
  sh -c 'cp /backup/app-RRRRMMDD-GGMMSS.db var/data/app.db && rm -f var/data/app.db-journal var/data/app.db-wal var/data/app.db-shm'
docker compose up -d
```

Przy starcie kontener wykona migracje, których kopia jeszcze nie ma.

Test skryptu (lokalnie, z PowerShella, przy uruchomionym Docker Desktop) buduje obraz `prod`, uruchamia z niego tymczasowy kontener i robi kopie do katalogu wewnątrz kontenera `docker:cli`. Serwera nie dotyka:

```sh
docker build --target prod -t batchbook-backup-test .
docker run --rm -v //var/run/docker.sock:/var/run/docker.sock -v "${PWD}:/repo:ro" docker:cli sh /repo/tests/backup/backup-db.test.sh
```
