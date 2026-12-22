<?php

namespace App\Tests\Fake;

use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Wszystkie żądania HTTP aplikacji w środowisku test (framework.http_client.mock_response_factory).
 * Żądanie do innego hosta kończy test błędem, więc żaden test nie łączy się z prawdziwą usługą.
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
            default => throw new \LogicException(sprintf('Test wysłał żądanie do nieznanego hosta: %s %s', $method, $url)),
        };
    }
}
