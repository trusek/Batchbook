<?php

namespace App\Health;

/**
 * Opis jest dla właściciela: co jest i co poprawić.
 */
final readonly class CheckResult
{
    private function __construct(
        public bool $working,
        public string $detail,
    ) {
    }

    public static function working(string $detail): self
    {
        return new self(true, $detail);
    }

    public static function failing(string $detail): self
    {
        return new self(false, $detail);
    }
}
