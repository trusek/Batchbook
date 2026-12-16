<?php

namespace App\Tests\Fake;

use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Component\Clock\Clock;

/**
 * Ciasteczka klienta testowego (usługa test.client.cookiejar) z czasem zamrożonego zegara aplikacji.
 *
 * Aplikacja liczy ważność ciasteczka od zegara testu (np. 15.03.2026 + 90 dni), ale Symfony wpisuje do Max-Age
 * różnicę względem prawdziwego time(), a BrowserKit liczy ją znów od prawdziwego time(). Ciasteczko Właściciela
 * byłoby więc przeterminowane, zanim trafi do przeglądarki. Tu Max-Age liczymy z daty `expires` względem zegara testu.
 * Przeglądarka nie wyrzuca ciasteczka, gdy test przesunie zegar: wygaśnięcie sprawdza aplikacja.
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
