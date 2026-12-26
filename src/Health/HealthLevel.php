<?php

namespace App\Health;

use Symfony\Component\Translation\TranslatableMessage;

enum HealthLevel: string
{
    case AllWorking = 'ok';
    case SomeFailing = 'partial';
    case AllFailing = 'down';
    case Unknown = 'unknown';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::AllWorking => new TranslatableMessage('all services work'),
            self::SomeFailing => new TranslatableMessage('some services do not work'),
            self::AllFailing => new TranslatableMessage('no service works'),
            self::Unknown => new TranslatableMessage('unknown (no recent check)'),
        };
    }
}
