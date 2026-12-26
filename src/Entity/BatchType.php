<?php

namespace App\Entity;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * A new type = a new case with a label and its Polish translation; nothing else needs to change.
 */
enum BatchType: string
{
    case Wine = 'wine';
    case Beer = 'beer';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Wine => new TranslatableMessage('Wine'),
            self::Beer => new TranslatableMessage('Beer'),
        };
    }
}
