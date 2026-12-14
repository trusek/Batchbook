<?php

namespace App\Feedback;

enum FeedbackFailure
{
    case NotConfigured;
    case InvalidToken;
    case NoPermission;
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
