<?php

namespace App\Discord;

/**
 * Wartość trafia do kontekstu wpisu w logu.
 */
enum DeliveryRoute: string
{
    case Bot = 'bot';
    /** Zapas, gdy bot nie jest skonfigurowany albo nie wysłał wiadomości (ADR 0004). */
    case Webhook = 'webhook';
}
