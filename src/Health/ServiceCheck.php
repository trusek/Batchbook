<?php

namespace App\Health;

/**
 * Sprawdzenie jednej usługi Stanu usług (Service). Każda usługa zna własne reguły (co znaczy „działa”
 * i co poprawić), a ServiceHealth tylko zbiera wyniki.
 */
interface ServiceCheck
{
    public function check(\DateTimeImmutable $now): CheckResult;
}
