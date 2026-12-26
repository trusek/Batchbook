<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fake Discord webhook in the test environment: ExternalHttp routes requests to HOST here,
 * so no test sends a real message.
 *
 * The default response is 204, as from the real webhook.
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
