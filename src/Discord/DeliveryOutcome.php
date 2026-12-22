<?php

namespace App\Discord;

/**
 * Wartość trafia do kontekstu wpisu w logu.
 */
enum DeliveryOutcome: string
{
    case Sent = 'sent';
    case DryRun = 'dry_run';
    /** Bot nieskonfigurowany i pusty DISCORD_WEBHOOK_URL: wysyłka wyłączona. */
    case Disabled = 'disabled';
    case NothingToSend = 'nothing_to_send';
    case Failed = 'failed';
}
