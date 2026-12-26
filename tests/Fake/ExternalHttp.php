<?php

namespace App\Tests\Fake;

use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * All HTTP requests of the application in the test environment (framework.http_client.mock_response_factory).
 * A request to any other host fails the test, so no test connects to a real service.
 */
final class ExternalHttp
{
    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): ResponseInterface
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return match ($host) {
            GitHubApi::HOST => (new GitHubApi())($method, $url, $options),
            DiscordWebhook::HOST => str_starts_with((string) parse_url($url, \PHP_URL_PATH), DiscordBotApi::PATH_PREFIX)
                ? (new DiscordBotApi())($method, $url, $options)
                : (new DiscordWebhook())($method, $url, $options),
            default => throw new \LogicException(sprintf('The test sent a request to an unknown host: %s %s', $method, $url)),
        };
    }
}
