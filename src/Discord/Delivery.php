<?php

namespace App\Discord;

/**
 * The reasons are fit for the log and for messages: they contain neither the webhook URL nor the bot token.
 */
final readonly class Delivery
{
    /**
     * @param string|null $reason         why the message was not sent
     * @param string|null $fallbackReason why the webhook was used instead of the bot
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
