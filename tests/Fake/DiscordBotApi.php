<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Udawane API bota Discorda w środowisku test: ExternalHttp kieruje tu żądania do ścieżek PATH_PREFIX,
 * a pozostałe z tego samego hosta do DiscordWebhook.
 *
 * Domyślnie wszystko działa, a adres odbioru kliknięć zgadza się z APP_URL z .env.test. Pola odpowiedzi
 * jak w dokumentacji Discorda (Get Current Application, Get Channel, Create Message).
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
            'GET '.self::APPLICATION_URL => '{"id": "100", "name": "Batchbook", "interactions_endpoint_url": "http://batchbook.test/discord/klikniecia"}',
            'GET '.self::CHANNEL_URL => '{"id": "200", "type": 0, "name": "przypomnienia"}',
            default => '{"id": "300", "channel_id": "200", "type": 0}',
        }, ['http_code' => 200]);
    }
}
