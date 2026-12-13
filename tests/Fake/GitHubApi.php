<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Udawane API GitHuba w środowisku test: ExternalHttp kieruje tu żądania do HOST,
 * więc żaden test nie wysyła żądań do prawdziwego GitHuba.
 *
 * Stan jest statyczny, bo klient testowy przebudowuje kontener przed każdym żądaniem.
 * AppWebTestCase czyści go przed każdym testem. Domyślna odpowiedź to 201 z issue #101.
 */
final class GitHubApi
{
    public const HOST = 'api.github.com';

    private const DEFAULT_ISSUE_NUMBER = 101;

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

        return self::$nextResponse ?? self::issueCreated(self::DEFAULT_ISSUE_NUMBER);
    }

    private static function issueCreated(int $number): MockResponse
    {
        return new MockResponse(
            json_encode([
                'number' => $number,
                'html_url' => sprintf('https://github.com/trusek/Batchbook/issues/%d', $number),
            ], \JSON_THROW_ON_ERROR),
            ['http_code' => 201, 'response_headers' => ['content-type' => 'application/json']],
        );
    }
}
