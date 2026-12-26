<?php

namespace App\Health;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * The details are for the Owner: what the state is and what to fix. They are messages, not text, because cron does the
 * checking and whoever reads the result chooses the language. Parameters must be plain values, because the status file keeps them.
 */
final readonly class CheckResult
{
    /**
     * @param list<TranslatableMessage> $details
     */
    private function __construct(
        public bool $working,
        public array $details,
    ) {
    }

    public static function working(TranslatableMessage ...$details): self
    {
        return new self(true, array_values($details));
    }

    public static function failing(TranslatableMessage ...$details): self
    {
        return new self(false, array_values($details));
    }
}
