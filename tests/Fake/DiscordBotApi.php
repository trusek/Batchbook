<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fake Discord bot API in the test environment: ExternalHttp routes requests to PATH_PREFIX paths here,
 * and the others for the same host to DiscordWebhook.
 *
 * By default everything works, and the click address matches APP_URL from .env.test. The response fields are
 * as in Discord's documentation (Get Current Application, Get Channel, Create Message).
 */
final class DiscordBotApi
{
    use FakeHttpService;

    public const PATH_PREFIX = '/api/v10/';
    public const APPLICATION_URL = 'https://discord.com/api/v10/applications/@me';
    public const CHANNEL_URL = 'https://discord.com/api/v10/channels/200';
    public const MESSAGES_URL = self::CHANNEL_URL.'/messages';

    private static function defaultResponse(string $method, string $url): MockResponse
    {
        return new MockResponse(match ($method.' '.$url) {
            'GET '.self::APPLICATION_URL => '{"id": "100", "name": "Batchbook", "interactions_endpoint_url": "http://batchbook.test/discord/clicks"}',
            'GET '.self::CHANNEL_URL => '{"id": "200", "type": 0, "name": "reminders"}',
            default => '{"id": "300", "channel_id": "200", "type": 0}',
        }, ['http_code' => 200]);
    }
}
