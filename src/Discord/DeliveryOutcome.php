<?php

namespace App\Discord;

enum DeliveryOutcome
{
    case Sent;
    case DryRun;
    /** Pusty DISCORD_WEBHOOK_URL: wysyłka wyłączona. */
    case Disabled;
    case NothingToSend;
    case Failed;
}
