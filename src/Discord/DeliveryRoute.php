<?php

namespace App\Discord;

/**
 * The value goes into the context of the log record.
 */
enum DeliveryRoute: string
{
    case Bot = 'bot';
    /** The fallback when the bot is not configured or did not send the message (ADR 0004). */
    case Webhook = 'webhook';
}
