<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Udawane API GitHuba w środowisku test: ExternalHttp kieruje tu żądania do HOST,
 * więc żaden test nie wysyła żądań do prawdziwego GitHuba.
 *
 * Domyślna odpowiedź to 201 z issue #101.
 */
final class GitHubApi
{
    use FakeHttpService;

    public const HOST = 'api.github.com';

    private const DEFAULT_ISSUE_NUMBER = 101;

    private static function defaultResponse(): MockResponse
    {
        return self::issueCreated(self::DEFAULT_ISSUE_NUMBER);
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
