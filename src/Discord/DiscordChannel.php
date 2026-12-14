<?php

namespace App\Discord;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Kanał Discorda: wysyłka wiadomości przez webhook, bez bota i ponawiania.
 * URL webhooka to sekret: nie trafia do komunikatów błędów ani do logu.
 * Każda próba wysyłki, także dry-run i pominięta, zostawia wpis w logu (kanał discord).
 *
 * Klient `discord.client` (config/packages/framework.yaml) ma limit czasu;
 * w testach żądania przejmuje udawany webhook (tests/Fake/DiscordWebhook.php).
 */
#[WithMonologChannel('discord')]
final class DiscordChannel implements ServiceCheck
{
    /** Limit znaków wiadomości Discorda. */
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
        private readonly LoggerInterface $logger,
    ) {
    }

    public function deliver(MessageKind $kind, ?string $content, bool $dryRun): Delivery
    {
        $delivery = $this->attempt($content, $dryRun);
        $this->log($kind, $delivery);

        return $delivery;
    }

    private function attempt(?string $content, bool $dryRun): Delivery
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
     * @param array<string, mixed> $parameters
     */
    public function link(string $route, array $parameters = []): ?string
    {
        $appUrl = rtrim(trim($this->appUrl), '/');

        return '' === $appUrl ? null : $appUrl.$this->urls->generate($route, $parameters);
    }

    /**
     * Bez wysyłania wiadomości: GET na URL webhooka zwraca jego opis.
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

    private function log(MessageKind $kind, Delivery $delivery): void
    {
        $context = ['kind' => $kind->value, 'outcome' => $delivery->outcome->value];
        if (DeliveryOutcome::Failed === $delivery->outcome) {
            $this->logger->error('Nieudana wysyłka na Discorda.', $context + ['reason' => $delivery->reason]);

            return;
        }

        $this->logger->info(match ($delivery->outcome) {
            DeliveryOutcome::Sent => 'Wysłano wiadomość na Discorda.',
            DeliveryOutcome::DryRun => 'Wiadomość na Discorda tylko wypisana (dry-run).',
            DeliveryOutcome::Disabled => 'Pominięto wysyłkę na Discorda: pusty DISCORD_WEBHOOK_URL.',
            DeliveryOutcome::NothingToSend => 'Pominięto wysyłkę na Discorda: nic do wysłania.',
        }, $context);
    }

    private function isConfigured(): bool
    {
        return '' !== trim($this->webhookUrl);
    }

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
