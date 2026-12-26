<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The state is static, because the test client rebuilds the container before every request. Every class with this
 * trait has its own state; AppWebTestCase clears it before every test.
 */
trait FakeHttpService
{
    private static ?MockResponse $nextResponse = null;

    /** @var array<string, MockResponse> "method URL" => response */
    private static array $responsesTo = [];

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private static array $requests = [];

    public static function reset(): void
    {
        self::$nextResponse = null;
        self::$responsesTo = [];
        self::$requests = [];
    }

    public static function respondWith(MockResponse $response): void
    {
        self::$nextResponse = $response;
    }

    /**
     * Takes precedence over respondWith(), which applies to all requests.
     */
    public static function respondTo(string $method, string $url, MockResponse $response): void
    {
        self::$responsesTo[$method.' '.$url] = $response;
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

        return self::$responsesTo[$method.' '.$url] ?? self::$nextResponse ?? self::defaultResponse($method, $url);
    }

    abstract private static function defaultResponse(string $method, string $url): MockResponse;
}
