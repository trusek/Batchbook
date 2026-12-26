<?php

namespace App\Discord;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The Discord channel: the bot sends messages and the webhook is the fallback (ADR 0004). No retries.
 * The bot token and the webhook URL are secrets: they go neither into error messages nor into the log.
 * Every attempt to send, including a dry run and a skipped one, leaves a log record (the discord channel).
 *
 * The `discord.client` client (config/packages/framework.yaml) has a timeout, separate for each route; in tests a
 * fake Discord intercepts the requests (tests/Fake/DiscordBotApi.php and DiscordWebhook.php).
 */
#[WithMonologChannel('discord')]
final class DiscordChannel implements ServiceCheck
{
    /** Discord's character limit for a message. */
    public const MAX_LENGTH = 2000;

    private const BOT_API_URL = 'https://discord.com/api/v10';
    private const APPLICATION_URL = self::BOT_API_URL.'/applications/@me';

    /** The format Discord's API requires from bots; requests with another one may be blocked. */
    private const BOT_USER_AGENT = 'DiscordBot (https://github.com/trusek/Batchbook, 1)';

    private const UNAVAILABLE = 'Discord is not responding (timeout or connection error).';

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

        $webhookProblem = $this->hasWebhook() ? $this->postToWebhook($content) : 'DISCORD_WEBHOOK_URL is empty.';

        return null === $webhookProblem
            ? Delivery::sentByWebhook($botProblem)
            : Delivery::failed(sprintf('Bot: %s Webhook: %s', $botProblem, $webhookProblem));
    }

    private function sendByWebhookOnly(string $content, string $botGap): Delivery
    {
        if (!$this->hasWebhook()) {
            return Delivery::disabled($botGap.' DISCORD_WEBHOOK_URL is empty.');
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
     * Every configured route separately, so a working webhook does not hide a bot failure (ADR 0004).
     * Reads only, no message is sent: that is why a bot without permission to write on the channel only shows
     * up when sending.
     */
    public function check(\DateTimeImmutable $now): CheckResult
    {
        $botUsed = $this->isBotUsed();
        if (!$botUsed && !$this->hasWebhook()) {
            return CheckResult::failing(new TranslatableMessage('Reminders are disabled: the bot is not configured and DISCORD_WEBHOOK_URL is empty in app.env on the server (README: "Reminders").'));
        }

        $problems = [
            ...($botUsed ? [...$this->botConfigurationProblems(), ...$this->botProblems()] : []),
            ...($this->hasWebhook() ? $this->webhookProblems() : []),
        ];
        if ([] !== $problems) {
            return CheckResult::failing(...$problems);
        }

        return CheckResult::working(...[
            ...($botUsed ? [new TranslatableMessage('The bot works. Click handling works.')] : []),
            ...($this->hasWebhook() ? [new TranslatableMessage('The webhook works.')] : []),
        ]);
    }

    /**
     * One variable of the bot or of click handling is enough: the others missing is then a mistake, not a
     * decision to do without the bot.
     */
    private function isBotUsed(): bool
    {
        return [] !== array_filter($this->botAndClicksSettings(), static fn (string $value): bool => '' !== $value);
    }

    /**
     * @return list<TranslatableMessage>
     */
    private function botConfigurationProblems(): array
    {
        $problems = [];
        $missing = self::missing($this->botAndClicksSettings());
        if ([] !== $missing) {
            $problems[] = new TranslatableMessage('Bot: incomplete configuration, empty in app.env on the server: %variables% (README: "Reminders").', ['%variables%' => implode(', ', $missing)]);
        }
        if ($this->clicks->hasMalformedPublicKey()) {
            $problems[] = new TranslatableMessage('Click handling: DISCORD_PUBLIC_KEY in app.env on the server is invalid. Copy the Public Key from the Discord Developer Portal.');
        }
        if (null === $this->link('discord_clicks')) {
            $problems[] = new TranslatableMessage('Click handling: APP_URL is empty in app.env on the server, so it is not known which address Discord should have.');
        }

        return $problems;
    }

    /**
     * @return list<TranslatableMessage>
     */
    private function botProblems(): array
    {
        if ('' === trim($this->botToken)) {
            return [];
        }

        try {
            $response = $this->getAsBot(self::APPLICATION_URL);
            $status = $response->getStatusCode();
            // After a 401 or no response, asking about the channel would fail for the same reason.
            if (401 === $status) {
                return [new TranslatableMessage('Bot: Discord rejected the token (HTTP 401). Generate a new token and replace DISCORD_BOT_TOKEN in app.env on the server.')];
            }
            if (!self::isSuccess($status)) {
                return [new TranslatableMessage('Bot: Discord responded with HTTP %status%.', ['%status%' => $status]), ...$this->channelProblems()];
            }
            $clickAddress = $response->toArray()['interactions_endpoint_url'] ?? null;
        } catch (ExceptionInterface) {
            return [new TranslatableMessage('Bot: Discord is not responding (timeout or connection error).')];
        }

        return [...$this->channelProblems(), ...$this->clickAddressProblems(\is_string($clickAddress) ? $clickAddress : '')];
    }

    /**
     * Discord itself removes the address from the settings of an application that verifies signatures
     * incorrectly (ADR 0004).
     *
     * @return list<TranslatableMessage>
     */
    private function clickAddressProblems(string $actual): array
    {
        $expected = $this->link('discord_clicks');
        // botConfigurationProblems() already reports an empty APP_URL, also when Discord does not respond.
        if (null === $expected || \in_array($actual, [$expected, $this->link('discord_clicks_legacy')], true)) {
            return [];
        }

        return ['' === $actual
            ? new TranslatableMessage('Click handling: Discord has no click address, enter %expected% in the Discord Developer Portal (General Information → Interactions Endpoint URL).', ['%expected%' => $expected])
            : new TranslatableMessage('Click handling: Discord has a different click address (%actual%), enter %expected% in the Discord Developer Portal (General Information → Interactions Endpoint URL).', ['%actual%' => $actual, '%expected%' => $expected]),
        ];
    }

    /**
     * @return list<TranslatableMessage>
     */
    private function channelProblems(): array
    {
        if ('' === trim($this->channelId)) {
            return [];
        }

        try {
            $status = $this->getAsBot($this->channelUrl())->getStatusCode();
        } catch (ExceptionInterface) {
            return [new TranslatableMessage('Bot: Discord is not responding (timeout or connection error).')];
        }

        return match (true) {
            self::isSuccess($status) => [],
            // 400 is Discord's response to a channel ID that is not a number.
            400 === $status, 403 === $status, 404 === $status => [new TranslatableMessage('Bot: no access to the channel (HTTP %status%). Invite the bot to the Discord server and give it permission to view the channel and send messages, or correct DISCORD_CHANNEL_ID in app.env on the server.', ['%status%' => $status])],
            default => [new TranslatableMessage('Bot: Discord responded with HTTP %status% when asked about the channel.', ['%status%' => $status])],
        };
    }

    /**
     * @return list<TranslatableMessage>
     */
    private function webhookProblems(): array
    {
        try {
            $status = $this->httpClient->request('GET', trim($this->webhookUrl))->getStatusCode();
        } catch (ExceptionInterface) {
            return [new TranslatableMessage('Webhook: Discord is not responding (timeout or connection error).')];
        }

        return match (true) {
            self::isSuccess($status) => [],
            401 === $status, 404 === $status => [new TranslatableMessage('Webhook: Discord does not know the webhook (HTTP %status%): it was deleted or the URL is wrong. Create a new webhook and replace DISCORD_WEBHOOK_URL in app.env on the server.', ['%status%' => $status])],
            default => [new TranslatableMessage('Webhook: Discord responded with HTTP %status%.', ['%status%' => $status])],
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
            $this->logger->error('Sending to Discord failed.', $context);

            return;
        }

        $this->logger->info(match ($delivery->outcome) {
            DeliveryOutcome::Sent => 'Sent a message to Discord.',
            DeliveryOutcome::DryRun => 'Discord message only printed (dry run).',
            DeliveryOutcome::Disabled => 'Skipped sending to Discord: disabled.',
            DeliveryOutcome::NothingToSend => 'Skipped sending to Discord: nothing to send.',
        }, $context);
    }

    private function hasWebhook(): bool
    {
        return '' !== trim($this->webhookUrl);
    }

    /**
     * @return string|null what is missing from the bot configuration, null = it is complete
     */
    private function botConfigurationGap(): ?string
    {
        $missing = self::missing($this->botSettings());

        return [] === $missing ? null : sprintf('Bot not configured (empty: %s).', implode(', ', $missing));
    }

    /**
     * @return array<string, string> environment variable => value, empty = missing
     */
    private function botSettings(): array
    {
        return ['DISCORD_BOT_TOKEN' => trim($this->botToken), 'DISCORD_CHANNEL_ID' => trim($this->channelId)];
    }

    /**
     * @return array<string, string> environment variable => value, empty = missing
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
     * @return string|null reason for the failure, null = sent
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

            return sprintf('Discord responded with HTTP %d%s', $status, '' === $body ? '.' : ': '.$body);
        } catch (ExceptionInterface) {
            return self::UNAVAILABLE;
        }
    }
}
