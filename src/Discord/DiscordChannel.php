<?php

namespace App\Discord;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Kanał Discorda: wysyłka wiadomości przez webhook (POST z JSON-em {"content": …}), bez bota i ponawiania.
 * Z niego korzystają Przypomnienia i Stan usług; sam też jest usługą Stanu usług (check()).
 *
 * Kolejność kroków wysyłki (deliver()): brak treści → dry-run wypisuje → brak webhooka → wyślij.
 * Pusty DISCORD_WEBHOOK_URL wyłącza wysyłkę. URL webhooka to sekret: nie trafia do komunikatów błędów.
 * Linki w treści składa link() z APP_URL; pusty APP_URL znaczy „bez linków”.
 *
 * Klient `discord.client` (config/packages/framework.yaml) ma limit czasu;
 * w testach żądania przejmuje udawany webhook (tests/Fake/DiscordWebhook.php).
 */
final class DiscordChannel implements ServiceCheck
{
    /** Limit znaków wiadomości Discorda; dłuższą treść deliver() ucina. */
    public const MAX_LENGTH = 2000;

    private const UNAVAILABLE = 'Discord nie odpowiada (przekroczony czas albo błąd połączenia).';

    public function __construct(
        #[Autowire(service: 'discord.client')]
        private readonly HttpClientInterface $httpClient,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(env: 'DISCORD_WEBHOOK_URL')]
        private readonly string $webhookUrl,
        #[Autowire(env: 'APP_URL')]
        private readonly string $appUrl,
    ) {
    }

    /**
     * @param string|null $content treść albo null, gdy nie ma czego wysłać
     * @param bool        $dryRun  nie wysyłaj, tylko zwróć treść do wypisania
     */
    public function deliver(?string $content, bool $dryRun): Delivery
    {
        if (null === $content) {
            return Delivery::nothingToSend();
        }
        $content = mb_substr($content, 0, self::MAX_LENGTH);

        if ($dryRun) {
            return Delivery::dryRun($content);
        }
        if (!$this->isConfigured()) {
            return Delivery::disabled();
        }

        $problem = $this->post($content);

        return null === $problem ? Delivery::sent() : Delivery::failed($problem);
    }

    /**
     * Pełny adres strony aplikacji do wstawienia w wiadomość; null, gdy APP_URL jest pusty.
     *
     * @param array<string, mixed> $parameters
     */
    public function link(string $route, array $parameters = []): ?string
    {
        $appUrl = rtrim(trim($this->appUrl), '/');

        return '' === $appUrl ? null : $appUrl.$this->urls->generate($route, $parameters);
    }

    /**
     * Sprawdza webhook bez wysyłania wiadomości (Stan usług): GET na URL webhooka zwraca jego opis.
     */
    public function check(\DateTimeImmutable $now): CheckResult
    {
        if (!$this->isConfigured()) {
            return CheckResult::failing('Przypomnienia wyłączone: pusty DISCORD_WEBHOOK_URL w .env na serwerze (README: „Przypomnienia”).');
        }

        try {
            $status = $this->httpClient->request('GET', trim($this->webhookUrl))->getStatusCode();
        } catch (ExceptionInterface) {
            return CheckResult::failing(self::UNAVAILABLE);
        }

        return match (true) {
            $status >= 200 && $status < 300 => CheckResult::working('Webhook działa.'),
            401 === $status, 404 === $status => CheckResult::failing(sprintf('Discord nie zna webhooka (HTTP %d): został usunięty albo URL jest błędny. Utwórz nowy webhook i podmień DISCORD_WEBHOOK_URL w .env na serwerze.', $status)),
            default => CheckResult::failing(sprintf('Discord odpowiedział HTTP %d.', $status)),
        };
    }

    private function isConfigured(): bool
    {
        return '' !== trim($this->webhookUrl);
    }

    /**
     * @return string|null powód, dla którego Discord nie przyjął wiadomości (do logu), albo null, gdy przyjął
     */
    private function post(string $content): ?string
    {
        try {
            $response = $this->httpClient->request('POST', trim($this->webhookUrl), [
                'json' => ['content' => $content],
            ]);
            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return null;
            }
            $body = mb_substr(trim($response->getContent(false)), 0, 300);

            return sprintf('Discord odpowiedział HTTP %d%s', $status, '' === $body ? '.' : ': '.$body);
        } catch (ExceptionInterface) {
            return self::UNAVAILABLE;
        }
    }
}
