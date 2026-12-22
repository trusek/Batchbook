<?php

namespace App\Health;

/**
 * Usługa wokół aplikacji (GLOSSARY: „Stan usług”), w kolejności wyświetlania.
 */
enum Service: string
{
    /** Kopie zapasowe bazy na pendrivie (bin/backup-db.sh z crona). */
    case Backups = 'backups';
    case Feedback = 'feedback';
    case Discord = 'discord';
    /** Hasło i Klucz Właściciela (App\Owner\LoginMethods). */
    case Login = 'login';

    public function label(): string
    {
        return match ($this) {
            self::Backups => 'Kopie zapasowe bazy',
            self::Feedback => 'Zgłaszanie uwag (GitHub)',
            self::Discord => 'Discord (przypomnienia)',
            self::Login => 'Logowanie',
        };
    }
}
