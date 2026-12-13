<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Wspólna część udawanych usług HTTP (GitHubApi, DiscordWebhook): zapis żądań i odpowiedź ustawiona przez test.
 *
 * Stan jest statyczny, bo klient testowy przebudowuje kontener przed każdym żądaniem. Każda klasa z tym
 * traitem ma własny stan; AppWebTestCase czyści go przed każdym testem. Bez respondWith() usługa
 * odpowiada defaultResponse().
 */
trait FakeHttpService
{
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

        return self::$nextResponse ?? self::defaultResponse();
    }

    abstract private static function defaultResponse(): MockResponse;
}
