# Publiczny podgląd przez Tailscale Funnel, zapis za hasłem Właściciela

Dziennik jest dostępny z internetu pod stałym adresem `https://batchbook.<tailnet>.ts.net`, który wystawia Tailscale Funnel z serwera domowego. Każdy Gość może go czytać. Zapis wymaga zalogowania: nastawy, wpisy, „Zgłoś uwagę” i odświeżenie stanu usług. Logowanie to samo hasło Właściciela, bez nazwy użytkownika i bez kont. Jego hash leży w `.env` na serwerze.

Odwracamy tym ustalenie z triage #31: prywatny tunel, dostęp tylko dla Właściciela, bez logowania. Właściciel chce pokazywać dziennik innym. Jedno hasło wystarcza, bo pisze tylko jedna osoba. Konta, role i rejestracja niczego by nie dodały.

## Rozważone opcje

- **Cloudflare Tunnel z własną domeną**: daje ładny adres, ale wymaga kupienia domeny i przeniesienia jej DNS do Cloudflare'a. Bez domeny adres `trycloudflare.com` zmienia się przy każdym restarcie.
- **Przekierowanie portów + reverse proxy z Let's Encrypt**: otwiera port domowego routera na świat i wymaga domeny lub DDNS.
- **Prywatny tunel bez logowania** (pierwotny kierunek z #31): nie pozwala pokazać dziennika nikomu poza Właścicielem.

Funnel daje stały adres z HTTPS bez domeny i bez otwierania routera. Cena to mniej czytelny adres i zależność od infrastruktury Tailscale.

## Konsekwencje

- Obok Funnela zostaje wejście z sieci domowej po HTTP (`http://192.168.1.12:8080`). Pierwotnie miało zniknąć, żeby hasło nigdy nie szło otwartym HTTP; przy #71 Właściciel zdecydował inaczej. Sieć domowa to kilka znanych urządzeń za NAT-em routera, więc podsłuch wymagałby celowego działania kogoś z dostępem do Wi-Fi, a dostęp z LAN działa też bez internetu i bez Tailscale. Z tego samego powodu omijanie `ufw` przez Dockera (#32) nie ma znaczenia: portu nie widać z internetu. Linki w przypomnieniach (`APP_URL`) wskazują adres Funnela, bo działa wszędzie.
- Gość nie widzi przycisków zapisu, „Zgłoś uwagę” ani niczego ze stanu usług: kropki, komunikatu na pulpicie, strony. Zgłoszenia zakładają issue tokenem serwera w publicznym repozytorium (ADR 0001), a stan usług opisuje infrastrukturę, nie dziennik. Strony mają `noindex`.
- Pusty hash w `.env` oznacza, że nikt się nie zaloguje (aplikacja działa wtedy tylko do odczytu), a stan usług zgłasza brak konfiguracji. Sesja trwa 90 dni od ostatniej wizyty. Zmiana hasła wylogowuje wszystkie urządzenia.
- Ochronę przed zgadywaniem daje tylko limit prób: 5 nieudanych na 15 minut, każda zapisana w logu. Tailscale nie dokumentuje, czy Funnel przekazuje IP klienta, więc przy #71 sprawdziliśmy to na produkcji: Funnel łączy się z aplikacją z `127.0.0.1` i podaje zewnętrzne IP klienta w `X-Forwarded-For`. Aplikacja ufa temu nagłówkowi tylko od `127.0.0.1`, więc limit liczy się osobno dla każdego klienta i zgadujący nie zablokuje logowania Właścicielowi.
- Funnel wystawiamy dopiero wtedy, gdy logowanie działa na produkcji.

## Dopisek: Klucz (#118)

Obok hasła Właściciel może zalogować się **Kluczem** (WebAuthn), jednym, zapisanym w `OWNER_SECURITY_KEY` tak jak hash hasła, bez kont i bez zmian w bazie. Każdy sposób sam wystarcza. Zmienia to dwa ustalenia powyżej: pusty hash wyłącza zapis tylko wtedy, gdy nie ma też Klucza, a limit prób chroni tylko hasło, bo podpisu Klucza nie da się zgadnąć. Wystarcza dotknięcie, bez PIN-u; przyjmujemy, że znalazca Klucza może się zalogować, dopóki Klucz nie zniknie z konfiguracji. W sieci domowej po HTTP Klucz nie działa, bo przeglądarki wymagają HTTPS; zostaje tam hasło.
