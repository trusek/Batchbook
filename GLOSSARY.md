# Dziennik nastawów

Domowy dziennik produkcji wina i piwa: co, kiedy i z czym zostało nastawione oraz co się z tym później działo.

## Język

**Nastaw** (kod: `Batch`):
Jedna partia napoju w produkcji, od nastawienia do końca. Ma nazwę, typ, opcjonalną datę rozpoczęcia i opis.
_Unikaj_: partia, warka, batch (w UI)

**Typ nastawu** (kod: `BatchType`):
Rodzaj napoju w nastawie: wino albo piwo. Miód pitny, cydr i podobne zapisujemy jako wino.
_Unikaj_: kategoria, rodzaj

**Wpis** (kod: `Entry`):
Notatka z datą należąca do nastawu, w jednym ze statusów: **zaplanowany**, **zrobiony** albo **anulowany**. Wpis dodany z dzisiejszą lub wcześniejszą datą od razu jest zrobiony, a z późniejszą jest **Planem**.
„Dziś” to zawsze dzień kalendarzowy w Polsce, niezależnie od tego, gdzie jest Właściciel, Gość czy serwer.
_Unikaj_: notatka, log, wpis przyszły

**Plan**:
**Wpis** w statusie zaplanowany: czynność, którą Właściciel zamierza wykonać w danym dniu. Przestaje być planem dopiero, gdy Właściciel oznaczy go jako zrobiony (data zmienia się wtedy na dzień oznaczenia) albo anulowany; sam upływ czasu niczego nie zmienia.
_Unikaj_: krok, zadanie, todo

**Plan zaległy**:
**Plan**, którego data już minęła, a który nie został ani zrobiony, ani anulowany.
_Unikaj_: przeterminowany, spóźniony

**Dziennik**:
Wszystkie wpisy nastawu ułożone chronologicznie, łącznie z anulowanymi.
_Unikaj_: historia, timeline

**Przypomnienie** (kod: `Reminder`):
Poranna wiadomość na Discordzie z listą **Planów**, do których dnia zostały 3 dni albo 1 dzień kalendarzowy, oraz wszystkich **Planów zaległych**. Najwyżej jedna dziennie; gdy nie ma takich planów, nie powstaje. Samo niczego we wpisach nie zmienia, ale Właściciel może z niego oznaczyć **Plan** jako zrobiony albo anulowany.
_Unikaj_: powiadomienie, alert, notyfikacja

**Stan usług** (kod: `ServiceHealth`):
Wynik sprawdzenia usług, od których zależy aplikacja: kopii zapasowych bazy, zgłaszania uwag (token GitHuba), Discorda i logowania (hash hasła i **Klucz** Właściciela). Każda usługa działa albo nie, z opisem, co poprawić. Widzi go tylko Właściciel: jako kropkę w pasku bocznym, komunikat na pulpicie (gdy nie wszystko działa) i stronę stanu usług; o problemach pisze raz dziennie na Discorda.
_Unikaj_: health check, monitoring (w UI)

**Wersja**:
Numer wydania aplikacji (np. 1.0), nadawany tagiem przy wydaniu; ponowne wdrożenie go nie zmienia. Widzi go tylko Właściciel, na stronie stanu usług.
_Unikaj_: release, build

**Właściciel**:
Osoba, która prowadzi dziennik, jedyna z prawem zapisu. Po zalogowaniu hasłem albo **Kluczem** zakłada, zmienia i usuwa nastawy i wpisy, zgłasza uwagi i widzi stan usług. Na Discordzie rozpoznawany po swoim koncie, może tam tylko oznaczać **Plany** z **Przypomnienia** jako zrobione albo anulowane.
_Unikaj_: admin, administrator, użytkownik, konto

**Klucz**:
Fizyczne urządzenie na USB (np. YubiKey), którym Właściciel loguje się przez dotknięcie, zamiast wpisywać hasło. Hasło i Klucz działają niezależnie: każde z nich samo wystarcza do zalogowania.
_Unikaj_: U2F, passkey, token, drugi składnik

**Gość**:
Każdy, kto ogląda dziennik bez logowania. Widzi nastawy i ich wpisy, ale niczego nie zmienia.
_Unikaj_: anonim, użytkownik niezalogowany
