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
 * Kanał Discorda: wiadomości wysyła bot, a webhook jest zapasem (ADR 0004). Bez ponawiania.
 * Token bota i URL webhooka to sekrety: nie trafiają do komunikatów błędów ani do logu.
 * Każda próba wysyłki, także dry-run i pominięta, zostawia wpis w logu (kanał discord).
 *
 * Klient `discord.client` (config/packages/framework.yaml) ma limit czasu, osobny dla każdej drogi;
 * w testach żądania przejmuje udawany Discord (tests/Fake/DiscordBotApi.php i DiscordWebhook.php).
 */
#[WithMonologChannel('discord')]
final class DiscordChannel implements ServiceCheck
{
    /** Limit znaków wiadomości Discorda. */
    public const MAX_LENGTH = 2000;

    private const BOT_MESSAGES_URL = 'https://discord.com/api/v10/channels/%s/messages';

    /** Format wymagany przez API Discorda od botów; żądania z innym mogą być blokowane. */
    private const BOT_USER_AGENT = 'DiscordBot (https://github.com/trusek/Batchbook, 1)';

    private const UNAVAILABLE = 'Discord nie odpowiada (przekroczony czas albo błąd połączenia).';

    public function __construct(
        #[Autowire(service: 'discord.client')]
        private readonly HttpClientInterface $httpClient,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(env: 'DISCORD_WEBHOOK_URL')]
        private readonly string $webhookUrl,
        #[Autowire(env: 'DISCORD_BOT_TOKEN')]
        #[\SensitiveParameter]
        private readonly string $botToken,
        #[Autowire(env: 'DISCORD_CHANNEL_ID')]
        private readonly string $channelId,
        #[Autowire(env: 'APP_URL')]
        private readonly string $appUrl,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function deliver(MessageKind $kind, ?Message $message, bool $dryRun): Delivery
    {
        $delivery = $this->attempt($message, $dryRun);
        $this->log($kind, $delivery);

        return $delivery;
    }

    private function attempt(?Message $message, bool $dryRun): Delivery
    {
        if (null === $message) {
            return Delivery::nothingToSend();
        }
        $content = mb_substr($message->text, 0, self::MAX_LENGTH);

        if ($dryRun) {
            return Delivery::dryRun($content);
        }

        $botGap = $this->botConfigurationGap();

        return null === $botGap
            ? $this->sendByBotOrWebhook($content, $message->components)
            : $this->sendByWebhookOnly($content, $botGap);
    }

    /**
     * @param list<array<string, mixed>>|null $components
     */
    private function sendByBotOrWebhook(string $content, ?array $components): Delivery
    {
        $botProblem = $this->postAsBot(null === $components
            ? ['content' => $content]
            : ['flags' => Message::COMPONENTS_FLAG, 'components' => $components]);
        if (null === $botProblem) {
            return Delivery::sentByBot();
        }

        $webhookProblem = $this->hasWebhook() ? $this->postToWebhook($content) : 'pusty DISCORD_WEBHOOK_URL.';

        return null === $webhookProblem
            ? Delivery::sentByWebhook($botProblem)
            : Delivery::failed(sprintf('Bot: %s Webhook: %s', $botProblem, $webhookProblem));
    }

    private function sendByWebhookOnly(string $content, string $botGap): Delivery
    {
        if (!$this->hasWebhook()) {
            return Delivery::disabled($botGap.' Pusty DISCORD_WEBHOOK_URL.');
        }
        $problem = $this->postToWebhook($content);

        return null === $problem ? Delivery::sentByWebhook($botGap) : Delivery::failed($problem, $botGap);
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
        if (!$this->hasWebhook()) {
            return CheckResult::failing(sprintf(
                '%s: pusty DISCORD_WEBHOOK_URL w app.env na serwerze (README: „Przypomnienia”).',
                null === $this->botConfigurationGap() ? 'Brak drogi zapasowej dla bota' : 'Przypomnienia wyłączone',
            ));
        }

        try {
            $status = $this->httpClient->request('GET', trim($this->webhookUrl))->getStatusCode();
        } catch (ExceptionInterface) {
            return CheckResult::failing(self::UNAVAILABLE);
        }

        return match (true) {
            $status >= 200 && $status < 300 => CheckResult::working('Webhook działa.'),
            401 === $status, 404 === $status => CheckResult::failing(sprintf('Discord nie zna webhooka (HTTP %d): został usunięty albo URL jest błędny. Utwórz nowy webhook i podmień DISCORD_WEBHOOK_URL w app.env na serwerze.', $status)),
            default => CheckResult::failing(sprintf('Discord odpowiedział HTTP %d.', $status)),
        };
    }

    private function log(MessageKind $kind, Delivery $delivery): void
    {
        $context = array_filter([
            'kind' => $kind->value,
            'outcome' => $delivery->outcome->value,
            'route' => $delivery->route?->value,
            'reason' => $delivery->reason,
            'fallback_reason' => $delivery->fallbackReason,
        ], static fn (?string $value): bool => null !== $value);
        if (DeliveryOutcome::Failed === $delivery->outcome) {
            $this->logger->error('Nieudana wysyłka na Discorda.', $context);

            return;
        }

        $this->logger->info(match ($delivery->outcome) {
            DeliveryOutcome::Sent => 'Wysłano wiadomość na Discorda.',
            DeliveryOutcome::DryRun => 'Wiadomość na Discorda tylko wypisana (dry-run).',
            DeliveryOutcome::Disabled => 'Pominięto wysyłkę na Discorda: wyłączona.',
            DeliveryOutcome::NothingToSend => 'Pominięto wysyłkę na Discorda: nic do wysłania.',
        }, $context);
    }

    private function hasWebhook(): bool
    {
        return '' !== trim($this->webhookUrl);
    }

    /**
     * @return string|null czego brakuje w konfiguracji bota, null = jest kompletna
     */
    private function botConfigurationGap(): ?string
    {
        $missing = array_keys(array_filter(
            ['DISCORD_BOT_TOKEN' => $this->botToken, 'DISCORD_CHANNEL_ID' => $this->channelId],
            static fn (string $value): bool => '' === trim($value),
        ));

        return [] === $missing ? null : sprintf('Bot nieskonfigurowany (pusty %s).', implode(' i ', $missing));
    }

    private function postToWebhook(string $content): ?string
    {
        return $this->post(trim($this->webhookUrl), ['content' => $content]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function postAsBot(array $body): ?string
    {
        return $this->post(sprintf(self::BOT_MESSAGES_URL, rawurlencode(trim($this->channelId))), $body, [
            'Authorization' => 'Bot '.trim($this->botToken),
            'User-Agent' => self::BOT_USER_AGENT,
        ]);
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     *
     * @return string|null powód niepowodzenia, null = wysłano
     */
    private function post(string $url, array $body, array $headers = []): ?string
    {
        try {
            $response = $this->httpClient->request('POST', $url, [
                'headers' => $headers,
                'json' => $body,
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
