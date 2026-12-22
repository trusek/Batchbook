<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Udawany webhook Discorda w środowisku test: ExternalHttp kieruje tu żądania do HOST,
 * więc żaden test nie wysyła prawdziwej wiadomości.
 *
 * Domyślna odpowiedź to 204, jak w prawdziwym webhooku.
 */
final class DiscordWebhook
{
    use FakeHttpService;

    public const HOST = 'discord.com';

    private static function defaultResponse(string $method, string $url): MockResponse
    {
        return new MockResponse('', ['http_code' => 204]);
    }
}
