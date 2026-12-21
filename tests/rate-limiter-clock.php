<?php

// RateLimiter czyta czas z microtime(), a nie z ClockInterface, więc zamrożony zegar testów (AppWebTestCase::setNow)
// by go nie dotyczył. Wywołanie bez ukośnika z przestrzeni nazw limitera trafia najpierw do tej funkcji.
// Ładowane w tests/bootstrap.php, zanim limiter pierwszy raz wywoła microtime().

namespace Symfony\Component\RateLimiter\Policy;

use Symfony\Component\Clock\Clock;

function microtime(bool $as_float = false): string|float
{
    $now = Clock::get()->now();

    return $as_float ? (float) $now->format('U.u') : $now->format('0.u U');
}
