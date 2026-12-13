<?php

namespace App\Reminder;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Wysyłka wiadomości na kanał Discorda przez webhook (POST z JSON-em {"content": …}), bez bota i ponawiania.
 * Pusty DISCORD_WEBHOOK_URL wyłącza przypomnienia. URL webhooka to sekret: nie trafia do komunikatów błędów.
 * W testach żądania przejmuje udawany webhook (tests/Fake/DiscordWebhook.php).
 */
final class DiscordWebhook
{
    /** Ile sekund czekamy na Discorda. */
    private const TIMEOUT = 10;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(env: 'DISCORD_WEBHOOK_URL')]
        private readonly string $url,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->url);
    }

    /**
     * @throws MessageNotSent gdy Discord odpowie spoza 2xx, nie odpowie w czasie albo zawiedzie połączenie
     */
    public function send(string $content): void
    {
        try {
            $response = $this->httpClient->request('POST', trim($this->url), [
                'json' => ['content' => $content],
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                $body = mb_substr(trim($response->getContent(false)), 0, 300);
                throw new MessageNotSent(sprintf('Discord odpowiedział HTTP %d%s', $status, '' === $body ? '.' : ': '.$body));
            }
        } catch (ExceptionInterface) {
            throw new MessageNotSent(sprintf('Discord nie odpowiada (przekroczony czas %d s albo błąd połączenia).', self::TIMEOUT));
        }
    }
}
