<?php

namespace App\Discord;

/**
 * Co się stało z treścią przekazaną do DiscordChannel::deliver(); komendy wypisują na tej podstawie komunikat do logu crona.
 */
enum DeliveryOutcome
{
    /** Discord przyjął wiadomość. */
    case Sent;
    /** Treść tylko do wypisania (--dry-run), nic nie wysłano. */
    case DryRun;
    /** Pusty DISCORD_WEBHOOK_URL: wysyłka wyłączona. */
    case Disabled;
    /** Nie było treści, więc nic nie wysłano. */
    case NothingToSend;
    /** Discord nie przyjął wiadomości albo nie odpowiedział. */
    case Failed;
}
