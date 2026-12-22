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
use Symfony\Contracts\HttpClient\ResponseInterface;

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

    private const BOT_API_URL = 'https://discord.com/api/v10';
    private const APPLICATION_URL = self::BOT_API_URL.'/applications/@me';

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
        private readonly Clicks $clicks,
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
     * Każda skonfigurowana droga osobno, żeby działający webhook nie ukrył awarii bota (ADR 0004).
     * Bez wysyłania wiadomości, same odczyty: dlatego brak uprawnienia bota do pisania na kanale wychodzi dopiero przy wysyłce.
     */
    public function check(\DateTimeImmutable $now): CheckResult
    {
        $botUsed = $this->isBotUsed();
        if (!$botUsed && !$this->hasWebhook()) {
            return CheckResult::failing('Przypomnienia wyłączone: bot nie jest skonfigurowany, pusty DISCORD_WEBHOOK_URL w app.env na serwerze (README: „Przypomnienia”).');
        }

        $problems = [
            ...($botUsed ? [...$this->botConfigurationProblems(), ...$this->botProblems()] : []),
            ...($this->hasWebhook() ? $this->webhookProblems() : []),
        ];
        if ([] !== $problems) {
            return CheckResult::failing(implode(' ', $problems));
        }

        return CheckResult::working(implode(' ', [
            ...($botUsed ? ['Bot działa. Odbiór kliknięć działa.'] : []),
            ...($this->hasWebhook() ? ['Webhook działa.'] : []),
        ]));
    }

    /**
     * Wystarczy jedna zmienna bota albo odbioru kliknięć: wtedy brak pozostałych to pomyłka, a nie rezygnacja z bota.
     */
    private function isBotUsed(): bool
    {
        return [] !== array_filter($this->botAndClicksSettings(), static fn (string $value): bool => '' !== $value);
    }

    /**
     * @return list<string>
     */
    private function botConfigurationProblems(): array
    {
        $problems = [];
        $missing = self::missing($this->botAndClicksSettings());
        if ([] !== $missing) {
            $problems[] = sprintf('Bot: niekompletna konfiguracja, pusty %s w app.env na serwerze (README: „Przypomnienia”).', implode(', ', $missing));
        }
        if ($this->clicks->hasMalformedPublicKey()) {
            $problems[] = 'Odbiór kliknięć: DISCORD_PUBLIC_KEY w app.env na serwerze jest błędny. Skopiuj Public Key z Discord Developer Portal.';
        }
        if (null === $this->link('discord_clicks')) {
            $problems[] = 'Odbiór kliknięć: pusty APP_URL w app.env na serwerze, więc nie wiadomo, jaki adres powinien mieć Discord.';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function botProblems(): array
    {
        if ('' === trim($this->botToken)) {
            return [];
        }

        try {
            $response = $this->getAsBot(self::APPLICATION_URL);
            $status = $response->getStatusCode();
            // Po 401 i braku odpowiedzi pytanie o kanał nie udałoby się z tego samego powodu.
            if (401 === $status) {
                return ['Bot: Discord odrzucił token (HTTP 401). Wygeneruj nowy token i podmień DISCORD_BOT_TOKEN w app.env na serwerze.'];
            }
            if (!self::isSuccess($status)) {
                return [sprintf('Bot: Discord odpowiedział HTTP %d.', $status), ...$this->channelProblems()];
            }
            $clickAddress = $response->toArray()['interactions_endpoint_url'] ?? null;
        } catch (ExceptionInterface) {
            return ['Bot: '.self::UNAVAILABLE];
        }

        return [...$this->channelProblems(), ...$this->clickAddressProblems(\is_string($clickAddress) ? $clickAddress : '')];
    }

    /**
     * Discord sam usuwa adres z ustawień aplikacji, która źle sprawdza podpisy (ADR 0004).
     *
     * @return list<string>
     */
    private function clickAddressProblems(string $actual): array
    {
        $expected = $this->link('discord_clicks');
        // Pusty APP_URL zgłasza już botConfigurationProblems(), także gdy Discord nie odpowiada.
        if (null === $expected || $expected === $actual) {
            return [];
        }

        return [sprintf(
            'Odbiór kliknięć: %s, wpisz %s w Discord Developer Portal (General Information → Interactions Endpoint URL).',
            '' === $actual ? 'Discord nie ma adresu odbioru kliknięć' : sprintf('Discord ma inny adres odbioru kliknięć (%s)', $actual),
            $expected,
        )];
    }

    /**
     * @return list<string>
     */
    private function channelProblems(): array
    {
        if ('' === trim($this->channelId)) {
            return [];
        }

        try {
            $status = $this->getAsBot($this->channelUrl())->getStatusCode();
        } catch (ExceptionInterface) {
            return ['Bot: '.self::UNAVAILABLE];
        }

        return match (true) {
            self::isSuccess($status) => [],
            // 400 to odpowiedź Discorda na ID kanału, które nie jest liczbą.
            400 === $status, 403 === $status, 404 === $status => [sprintf('Bot: nie ma dostępu do kanału (HTTP %d). Zaproś bota na serwer Discorda i daj mu na kanale uprawnienia do podglądu kanału i wysyłania wiadomości albo popraw DISCORD_CHANNEL_ID w app.env na serwerze.', $status)],
            default => [sprintf('Bot: Discord odpowiedział HTTP %d na pytanie o kanał.', $status)],
        };
    }

    /**
     * @return list<string>
     */
    private function webhookProblems(): array
    {
        try {
            $status = $this->httpClient->request('GET', trim($this->webhookUrl))->getStatusCode();
        } catch (ExceptionInterface) {
            return ['Webhook: '.self::UNAVAILABLE];
        }

        return match (true) {
            self::isSuccess($status) => [],
            401 === $status, 404 === $status => [sprintf('Webhook: Discord nie zna webhooka (HTTP %d): został usunięty albo URL jest błędny. Utwórz nowy webhook i podmień DISCORD_WEBHOOK_URL w app.env na serwerze.', $status)],
            default => [sprintf('Webhook: Discord odpowiedział HTTP %d.', $status)],
        };
    }

    private static function isSuccess(int $status): bool
    {
        return $status >= 200 && $status < 300;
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
        $missing = self::missing($this->botSettings());

        return [] === $missing ? null : sprintf('Bot nieskonfigurowany (pusty %s).', implode(' i ', $missing));
    }

    /**
     * @return array<string, string> zmienna środowiskowa => wartość, pusta = brak
     */
    private function botSettings(): array
    {
        return ['DISCORD_BOT_TOKEN' => trim($this->botToken), 'DISCORD_CHANNEL_ID' => trim($this->channelId)];
    }

    /**
     * @return array<string, string> zmienna środowiskowa => wartość, pusta = brak
     */
    private function botAndClicksSettings(): array
    {
        return [...$this->botSettings(), ...$this->clicks->settings()];
    }

    /**
     * @param array<string, string> $settings
     *
     * @return list<string>
     */
    private static function missing(array $settings): array
    {
        return array_keys($settings, '', true);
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
        return $this->post($this->channelUrl().'/messages', $body, $this->botHeaders());
    }

    private function getAsBot(string $url): ResponseInterface
    {
        return $this->httpClient->request('GET', $url, ['headers' => $this->botHeaders()]);
    }

    private function channelUrl(): string
    {
        return self::BOT_API_URL.'/channels/'.rawurlencode(trim($this->channelId));
    }

    /**
     * @return array<string, string>
     */
    private function botHeaders(): array
    {
        return [
            'Authorization' => 'Bot '.trim($this->botToken),
            'User-Agent' => self::BOT_USER_AGENT,
        ];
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
            if (self::isSuccess($status)) {
                return null;
            }
            $body = mb_substr(trim($response->getContent(false)), 0, 300);

            return sprintf('Discord odpowiedział HTTP %d%s', $status, '' === $body ? '.' : ': '.$body);
        } catch (ExceptionInterface) {
            return self::UNAVAILABLE;
        }
    }
}
