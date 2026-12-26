<?php

// RateLimiter and Security's remember-me read the time from microtime() and time(), not from ClockInterface, so the
// frozen clock of the tests (AppWebTestCase::setNow) would not affect them. A call without a leading backslash from
// the component's namespace first goes to a function in the same namespace. Loaded in tests/bootstrap.php, before
// the components first check the time.

namespace Symfony\Component\RateLimiter\Policy {
    use Symfony\Component\Clock\Clock;

    function microtime(bool $as_float = false): string|float
    {
        $now = Clock::get()->now();

        return $as_float ? (float) $now->format('U.u') : $now->format('0.u U');
    }
}

// The expiry date of a new remember-me cookie.
namespace Symfony\Component\Security\Http\RememberMe {
    use Symfony\Component\Clock\Clock;

    function time(): int
    {
        return Clock::get()->now()->getTimestamp();
    }
}

// The check whether the remember-me cookie has expired.
namespace Symfony\Component\Security\Core\Signature {
    use Symfony\Component\Clock\Clock;

    function time(): int
    {
        return Clock::get()->now()->getTimestamp();
    }
}
