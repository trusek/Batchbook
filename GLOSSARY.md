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
Notatka z datą należąca do nastawu. Wpisy z przeszłości i z dzisiejszą datą tworzą dziennik, a wpis z datą późniejszą niż dzisiejsza jest **wpisem przyszłym** i służy za prosty plan.
_Unikaj_: krok (w MVP), notatka, log

**Dziennik**:
Wszystkie wpisy nastawu ułożone chronologicznie.
_Unikaj_: historia, timeline

**Przypomnienie** (kod: `Reminder`):
Poranna wiadomość na Discordzie z listą wpisów przyszłych, do których dnia zostały 3 dni albo 1 dzień kalendarzowy. Najwyżej jedna dziennie; gdy nie ma takich wpisów, nie powstaje. Przypomina o wpisach, niczego w nich nie zmienia.
_Unikaj_: powiadomienie, alert, notyfikacja

**Stan usług** (kod: `ServiceHealth`):
Wynik sprawdzenia usług, od których zależy aplikacja: kopii zapasowych bazy, zgłaszania uwag (token GitHuba), Discorda i logowania (hash hasła Właściciela). Każda usługa działa albo nie, z opisem, co poprawić. Widzi go tylko Właściciel: jako kropkę w pasku bocznym, komunikat na pulpicie (gdy nie wszystko działa) i stronę stanu usług; o problemach pisze raz dziennie na Discorda.
_Unikaj_: health check, monitoring (w UI)

**Właściciel**:
Osoba, która prowadzi dziennik, jedyna z prawem zapisu. Po zalogowaniu hasłem zakłada, zmienia i usuwa nastawy i wpisy, zgłasza uwagi i widzi stan usług.
_Unikaj_: admin, administrator, użytkownik, konto

**Gość**:
Każdy, kto ogląda dziennik bez logowania. Widzi nastawy i ich wpisy, ale niczego nie zmienia.
_Unikaj_: anonim, użytkownik niezalogowany

**Krok** (kod: `Step`):
Zarezerwowane na etap planowania. Oznacza zaplanowaną czynność w nastawie ze statusem (zaplanowany, wykonany, pominięty). Wykonanie kroku tworzy wpis. W MVP nie występuje.
_Unikaj_: zadanie, todo
