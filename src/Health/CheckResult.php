<?php

namespace App\Health;

/**
 * Wynik sprawdzenia jednej usługi: działa albo nie, z opisem dla właściciela (co jest, co poprawić).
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
