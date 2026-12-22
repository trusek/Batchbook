<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Udawane API bota Discorda w środowisku test: ExternalHttp kieruje tu żądania do ścieżek PATH_PREFIX,
 * a pozostałe z tego samego hosta do DiscordWebhook.
 *
 * Domyślna odpowiedź to 200 z utworzoną wiadomością, jak w prawdziwym API.
 */
final class DiscordBotApi
{
    use FakeHttpService;

    public const PATH_PREFIX = '/api/v10/';

    private static function defaultResponse(): MockResponse
    {
        return new MockResponse('{"id": "300", "channel_id": "200", "type": 0}', ['http_code' => 200]);
    }
}
