<?php

namespace App\Health;

/**
 * Usługa wokół aplikacji, której stan sprawdza ServiceHealth (GLOSSARY: „Stan usług”), w kolejności wyświetlania.
 */
enum Service: string
{
    /** Kopie zapasowe bazy na pendrivie (bin/backup-db.sh z crona). */
    case Backups = 'backups';
    /** Zgłaszanie uwag przez API GitHuba (ADR 0001). */
    case Feedback = 'feedback';
    /** Webhook Discorda: przypomnienia i wiadomości o stanie usług. */
    case Discord = 'discord';

    public function label(): string
    {
        return match ($this) {
            self::Backups => 'Kopie zapasowe bazy',
            self::Feedback => 'Zgłaszanie uwag (GitHub)',
            self::Discord => 'Discord (przypomnienia)',
        };
    }
}
