<?php

namespace App\Reminder;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Wysyłka wiadomości na kanał Discorda przez webhook (POST z JSON-em {"content": …}), bez bota i ponawiania.
 * Pusty DISCORD_WEBHOOK_URL wyłącza przypomnienia. URL webhooka to sekret: nie trafia do komunikatów błędów.
 * Klient `discord.client` (config/packages/framework.yaml) ma limit czasu;
 * w testach żądania przejmuje udawany webhook (tests/Fake/DiscordWebhook.php).
 */
final class DiscordWebhook
{
    public function __construct(
        #[Autowire(service: 'discord.client')]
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
     * Sprawdza webhook bez wysyłania wiadomości (stan usług, #42): GET na URL webhooka zwraca jego opis.
     *
     * @return string|null powód, dla którego webhook nie działa, albo null, gdy działa
     */
    public function problem(): ?string
    {
        if (!$this->isConfigured()) {
            return 'Przypomnienia wyłączone: pusty DISCORD_WEBHOOK_URL w .env na serwerze (README: „Przypomnienia”).';
        }

        try {
            $status = $this->httpClient->request('GET', trim($this->url))->getStatusCode();
        } catch (ExceptionInterface) {
            return 'Discord nie odpowiada (przekroczony czas albo błąd połączenia).';
        }

        return match (true) {
            $status >= 200 && $status < 300 => null,
            401 === $status, 404 === $status => sprintf('Discord nie zna webhooka (HTTP %d): został usunięty albo URL jest błędny. Utwórz nowy webhook i podmień DISCORD_WEBHOOK_URL w .env na serwerze.', $status),
            default => sprintf('Discord odpowiedział HTTP %d.', $status),
        };
    }

    /**
     * @throws MessageNotSent gdy Discord odpowie spoza 2xx, nie odpowie w czasie albo zawiedzie połączenie
     */
    public function send(string $content): void
    {
        try {
            $response = $this->httpClient->request('POST', trim($this->url), [
                'json' => ['content' => $content],
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                $body = mb_substr(trim($response->getContent(false)), 0, 300);
                throw new MessageNotSent(sprintf('Discord odpowiedział HTTP %d%s', $status, '' === $body ? '.' : ': '.$body));
            }
        } catch (ExceptionInterface) {
            throw new MessageNotSent('Discord nie odpowiada (przekroczony czas albo błąd połączenia).');
        }
    }
}
