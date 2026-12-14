<?php

namespace App\Discord;

/**
 * Wartość trafia do kontekstu wpisu w logu.
 */
enum DeliveryOutcome: string
{
    case Sent = 'sent';
    case DryRun = 'dry_run';
    /** Pusty DISCORD_WEBHOOK_URL: wysyłka wyłączona. */
    case Disabled = 'disabled';
    case NothingToSend = 'nothing_to_send';
    case Failed = 'failed';
}
