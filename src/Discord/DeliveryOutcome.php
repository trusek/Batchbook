<?php

namespace App\Discord;

/**
 * The value goes into the context of the log record.
 */
enum DeliveryOutcome: string
{
    case Sent = 'sent';
    case DryRun = 'dry_run';
    case Disabled = 'disabled';
    case NothingToSend = 'nothing_to_send';
    case Failed = 'failed';
}
