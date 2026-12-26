<?php

namespace App\Health;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * A service around the application (GLOSSARY: "Service Health"), in display order.
 */
enum Service: string
{
    /** Database backups on a USB drive (bin/backup-db.sh run by cron). */
    case Backups = 'backups';
    case Feedback = 'feedback';
    case Discord = 'discord';
    /** The Owner's password and Security Key (App\Owner\LoginMethods). */
    case Login = 'login';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Backups => new TranslatableMessage('Database backups'),
            self::Feedback => new TranslatableMessage('Feedback (GitHub)'),
            self::Discord => new TranslatableMessage('Discord (reminders)'),
            self::Login => new TranslatableMessage('Login'),
        };
    }
}
