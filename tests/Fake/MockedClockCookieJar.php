<?php

namespace App\Tests\Fake;

use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Component\Clock\Clock;

/**
 * The test client's cookies (the test.client.cookiejar service) on the time of the application's frozen clock.
 *
 * The application counts a cookie's validity from the test clock (e.g. 15.03.2026 + 90 days), but Symfony puts into
 * Max-Age the difference from the real time(), and BrowserKit counts it from the real time() again. The Owner's cookie
 * would therefore expire before it reached the browser. Here Max-Age is computed from the `expires` date relative to
 * the test clock.
 * The browser does not discard the cookie when a test moves the clock: the application checks the expiry.
 */
final class MockedClockCookieJar extends CookieJar
{
    private const EXPIRES_FORMAT = 'D, d M Y H:i:s T';

    public function updateFromSetCookie(array $setCookies, ?string $uri = null): void
    {
        parent::updateFromSetCookie(array_map(self::withMaxAgeFromClock(...), $setCookies), $uri);
    }

    private static function withMaxAgeFromClock(string $setCookie): string
    {
        if (1 !== preg_match('/;\s*expires=([^;]+)/i', $setCookie, $match)) {
            return $setCookie;
        }
        $expires = \DateTimeImmutable::createFromFormat(self::EXPIRES_FORMAT, trim($match[1]));
        if (false === $expires) {
            return $setCookie;
        }
        $maxAge = max(0, $expires->getTimestamp() - Clock::get()->now()->getTimestamp());

        return preg_replace('/;\s*max-age=[^;]*/i', '', $setCookie).'; Max-Age='.$maxAge;
    }
}
