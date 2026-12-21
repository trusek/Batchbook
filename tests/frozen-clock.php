<?php

// RateLimiter i remember-me Security czytają czas z microtime() i time(), a nie z ClockInterface, więc zamrożony zegar
// testów (AppWebTestCase::setNow) by ich nie dotyczył. Wywołanie bez ukośnika z przestrzeni nazw komponentu trafia
// najpierw do funkcji z tej samej przestrzeni. Ładowane w tests/bootstrap.php, zanim komponenty pierwszy raz sprawdzą czas.

namespace Symfony\Component\RateLimiter\Policy {
    use Symfony\Component\Clock\Clock;

    function microtime(bool $as_float = false): string|float
    {
        $now = Clock::get()->now();

        return $as_float ? (float) $now->format('U.u') : $now->format('0.u U');
    }
}

// Data ważności nowego ciasteczka remember-me.
namespace Symfony\Component\Security\Http\RememberMe {
    use Symfony\Component\Clock\Clock;

    function time(): int
    {
        return Clock::get()->now()->getTimestamp();
    }
}

// Sprawdzenie, czy ciasteczko remember-me nie wygasło.
namespace Symfony\Component\Security\Core\Signature {
    use Symfony\Component\Clock\Clock;

    function time(): int
    {
        return Clock::get()->now()->getTimestamp();
    }
}
