<?php

namespace App\Discord;

/**
 * Webhook dostaje zawsze sam tekst: Discord nie przyjmuje od niego przycisków (ADR 0004).
 */
final readonly class Message
{
    /** Flaga wiadomości złożonej z komponentów (Components V2). */
    public const COMPONENTS_FLAG = 1 << 15;

    /**
     * @param list<array<string, mixed>>|null $components układ dla bota (Components V2), null = bot też wysyła tekst
     */
    public function __construct(
        public string $text,
        public ?array $components = null,
    ) {
    }
}
