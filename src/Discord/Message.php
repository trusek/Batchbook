<?php

namespace App\Discord;

/**
 * The webhook always gets plain text: Discord accepts no buttons from it (ADR 0004).
 */
final readonly class Message
{
    /** The flag of a message built from components (Components V2). */
    public const COMPONENTS_FLAG = 1 << 15;

    /**
     * @param list<array<string, mixed>>|null $components the layout for the bot (Components V2), null = the bot sends text too
     */
    public function __construct(
        public string $text,
        public ?array $components = null,
    ) {
    }
}
