<?php

namespace App\Entity;

enum EntryStatus: string
{
    case Planned = 'planned';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'zaplanowany',
            self::Done => 'zrobiony',
            self::Cancelled => 'anulowany',
        };
    }
}
