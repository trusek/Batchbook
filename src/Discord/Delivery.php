<?php

namespace App\Discord;

/**
 * Powody nadają się do logu i komunikatów: są bez URL-a webhooka i tokena bota.
 */
final readonly class Delivery
{
    /**
     * @param string|null $reason         dlaczego wiadomość nie wyszła
     * @param string|null $fallbackReason dlaczego użyto webhooka zamiast bota
     */
    private function __construct(
        public DeliveryOutcome $outcome,
        public ?string $content = null,
        public ?string $reason = null,
        public ?DeliveryRoute $route = null,
        public ?string $fallbackReason = null,
    ) {
    }

    public static function sentByBot(): self
    {
        return new self(DeliveryOutcome::Sent, route: DeliveryRoute::Bot);
    }

    public static function sentByWebhook(string $fallbackReason): self
    {
        return new self(DeliveryOutcome::Sent, route: DeliveryRoute::Webhook, fallbackReason: $fallbackReason);
    }

    public static function dryRun(string $content): self
    {
        return new self(DeliveryOutcome::DryRun, content: $content);
    }

    public static function disabled(string $reason): self
    {
        return new self(DeliveryOutcome::Disabled, reason: $reason);
    }

    public static function nothingToSend(): self
    {
        return new self(DeliveryOutcome::NothingToSend);
    }

    public static function failed(string $reason, ?string $fallbackReason = null): self
    {
        return new self(DeliveryOutcome::Failed, reason: $reason, fallbackReason: $fallbackReason);
    }
}
