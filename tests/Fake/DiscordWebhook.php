<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Udawany webhook Discorda w środowisku test: ExternalHttp kieruje tu żądania do HOST,
 * więc żaden test nie wysyła prawdziwej wiadomości.
 *
 * Stan jest statyczny jak w GitHubApi; AppWebTestCase czyści go przed każdym testem.
 * Domyślna odpowiedź to 204, jak w prawdziwym webhooku.
 */
final class DiscordWebhook
{
    public const HOST = 'discord.com';

    private static ?MockResponse $nextResponse = null;

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private static array $requests = [];

    public static function reset(): void
    {
        self::$nextResponse = null;
        self::$requests = [];
    }

    public static function respondWith(MockResponse $response): void
    {
        self::$nextResponse = $response;
    }

    /**
     * @return list<array{method: string, url: string, options: array<string, mixed>}>
     */
    public static function requests(): array
    {
        return self::$requests;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): ResponseInterface
    {
        self::$requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

        return self::$nextResponse ?? new MockResponse('', ['http_code' => 204]);
    }
}
