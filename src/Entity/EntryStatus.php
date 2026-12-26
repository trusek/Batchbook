<?php

namespace App\Entity;

use Symfony\Component\Translation\TranslatableMessage;

enum EntryStatus: string
{
    case Planned = 'planned';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Planned => new TranslatableMessage('planned'),
            self::Done => new TranslatableMessage('done'),
            self::Cancelled => new TranslatableMessage('cancelled'),
        };
    }
}
