<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fake GitHub API in the test environment: ExternalHttp routes requests to HOST here,
 * so no test sends requests to the real GitHub.
 */
final class GitHubApi
{
    use FakeHttpService;

    public const HOST = 'api.github.com';

    private const DEFAULT_ISSUE_NUMBER = 101;

    private static function defaultResponse(string $method, string $url): MockResponse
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
