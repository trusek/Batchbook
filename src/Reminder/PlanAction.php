<?php

namespace App\Reminder;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * The action of a button in a Reminder. The values are in the buttons of messages already sent, which are meant to
 * work indefinitely, so they must not change.
 */
enum PlanAction: string
{
    case Done = 'done';
    case Cancel = 'cancel';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Done => new TranslatableMessage('Done'),
            self::Cancel => new TranslatableMessage('Cancel'),
        };
    }

    public function question(): TranslatableMessage
    {
        return match ($this) {
            self::Done => new TranslatableMessage('Mark as done?'),
            self::Cancel => new TranslatableMessage('Cancel the plan?'),
        };
    }
}
