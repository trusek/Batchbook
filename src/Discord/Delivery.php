<?php

namespace App\Discord;

/**
 * Wynik wysyłki na kanał Discorda (DiscordChannel::deliver()): co się stało z treścią.
 * Przy dry-runie niesie treść do wypisania, przy błędzie powód nadający się do logu (bez URL-a webhooka).
 */
final readonly class Delivery
{
    private function __construct(
        public DeliveryOutcome $outcome,
        public ?string $content = null,
        public ?string $reason = null,
    ) {
    }

    public static function sent(): self
    {
        return new self(DeliveryOutcome::Sent);
    }

    public static function dryRun(string $content): self
    {
        return new self(DeliveryOutcome::DryRun, content: $content);
    }

    public static function disabled(): self
    {
        return new self(DeliveryOutcome::Disabled);
    }

    public static function nothingToSend(): self
    {
        return new self(DeliveryOutcome::NothingToSend);
    }

    public static function failed(string $reason): self
    {
        return new self(DeliveryOutcome::Failed, reason: $reason);
    }
}
