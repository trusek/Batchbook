# Kliknięcia z Discorda przychodzą przez HTTP, a Właściciela rozpoznajemy po koncie Discord

Właściciel oznacza **Plany** jako zrobione albo anulowane przyciskami w **Przypomnieniu** na Discordzie. Wiadomości wysyła bot, a kliknięcia Discord dostarcza podpisanym żądaniem HTTP na publiczny adres aplikacji (Funnel, ADR 0003). To druga droga zapisu obok hasła Właściciela: zamiast hasła wystarcza ważny podpis Discorda i ID konta Właściciela wpisane w konfiguracji na serwerze.

## Rozważone opcje

- **Gateway** (stałe połączenie bota z Discordem): nie potrzebuje publicznego adresu, ale wymaga osobnego, stale działającego procesu, który trzeba uruchamiać, pilnować i wdrażać. Publiczny adres z HTTPS już mamy.
- **Sam webhook kanału** (dotychczasowa droga): Discord nie przyjmuje przycisków z webhooka, który nie należy do aplikacji Discorda.
- **Usunięcie webhooka po dodaniu bota**: jedna droga wysyłki i mniej konfiguracji. Właściciel wolał zostawić webhook jako zapas, żeby Przypomnienie doszło także przy zepsutym bocie.

## Konsekwencje

- Kto przejmie konto Discord Właściciela, może zamykać Plany z Przypomnień, ale nic więcej. Pozostały zapis nadal wymaga zalogowania (hasłem albo Kluczem).
- Gdy Funnel nie działa, Przypomnienie przychodzi, ale jego przyciski nie działają.
- Webhook wysyła wiadomość bez przycisków, gdy bot nie jest skonfigurowany, Discord odrzuci jego wiadomość albo nie odpowie w czasie. Po braku odpowiedzi nie wiadomo, czy wiadomość bota doszła, więc może przyjść dwa razy: wolimy to niż brak Przypomnienia.
- Webhook ukrywałby awarię bota, dlatego **Stan usług** zgłasza każdą skonfigurowaną, a zepsutą drogę.
- Discord celowo wysyła też żądania z błędnym podpisem i usuwa adres aplikacji, która ich nie odrzuca. Kontrola podpisu jest więc warunkiem działania przycisków, nie tylko zabezpieczeniem.
