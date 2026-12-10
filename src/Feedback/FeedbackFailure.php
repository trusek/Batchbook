<?php

namespace App\Feedback;

/**
 * Rodzaj niepowodzenia zgłoszenia uwagi, z komunikatem dla użytkownika.
 */
enum FeedbackFailure
{
    /** Pusty GITHUB_TOKEN. */
    case NotConfigured;
    /** GitHub odpowiedział 401. */
    case InvalidToken;
    /** GitHub odpowiedział 403 albo 404. */
    case NoPermission;
    /** Przekroczony czas, błąd połączenia, 5xx albo inna nieoczekiwana odpowiedź. */
    case GitHubUnavailable;

    public function message(): string
    {
        return match ($this) {
            self::NotConfigured => 'Zgłaszanie nie jest skonfigurowane: brak GITHUB_TOKEN w .env, patrz README.',
            self::InvalidToken => 'GitHub odrzucił token: jest nieprawidłowy albo wygasł. Wygeneruj nowy token i podmień GITHUB_TOKEN w .env (instrukcja w README).',
            self::NoPermission => sprintf('Token nie ma uprawnień do zakładania issue w %s. Wygeneruj token z uprawnieniem „Issues: read and write” do tego repozytorium (instrukcja w README).', Feedback::REPOSITORY),
            self::GitHubUnavailable => 'GitHub nie odpowiada, spróbuj później.',
        };
    }
}
