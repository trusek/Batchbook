<?php

namespace App\Tests;

use App\Tests\Fake\DiscordBotApi;
use App\Tests\Fake\DiscordWebhook;
use App\Tests\Fake\FailingController;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The Monolog log (#59): one line of JSON per record. It always has application errors, every attempt to send
 * to Discord and every Service Health check, and never the Discord webhook URL and bot token or the GitHub token.
 *
 * The default test time: Sunday 15.03.2026 12:00 (Europe/Warsaw), so "tomorrow" is 16.03.
 */
final class LogTest extends AppWebTestCase
{
    public function testFailedDiscordDeliveryLogsErrorWithReason(): void
    {
        $this->addTomorrowEntry();
        DiscordWebhook::respondWith(new MockResponse('{"message": "Unknown Webhook"}', ['http_code' => 404]));

        $this->console(['command' => 'app:reminders:send']);

        $entry = $this->onlyEntryOf('discord');
        self::assertSame('ERROR', $entry['level_name']);
        self::assertSame('reminder', $entry['context']['kind'] ?? null);
        self::assertSame('failed', $entry['context']['outcome'] ?? null);
        self::assertSame('Discord responded with HTTP 404: {"message": "Unknown Webhook"}', $entry['context']['reason'] ?? null);
    }

    public function testDeliveryThroughBotLogsItsRoute(): void
    {
        $this->addTomorrowEntry();
        $this->withDiscordBot();

        $this->console(['command' => 'app:reminders:send']);

        $entry = $this->onlyEntryOf('discord');
        self::assertSame('INFO', $entry['level_name']);
        self::assertSame(['kind' => 'reminder', 'outcome' => 'sent', 'route' => 'bot'], $entry['context']);
    }

    public function testDeliveryThroughWebhookAfterBotFailureLogsRouteAndWhyFallbackWasUsed(): void
    {
        $this->addTomorrowEntry();
        $this->withDiscordBot();
        DiscordBotApi::respondWith(new MockResponse('{"message": "Missing Access"}', ['http_code' => 403]));

        $this->console(['command' => 'app:reminders:send']);

        self::assertSame([
            'kind' => 'reminder',
            'outcome' => 'sent',
            'route' => 'webhook',
            'fallback_reason' => 'Discord responded with HTTP 403: {"message": "Missing Access"}',
        ], $this->onlyEntryOf('discord')['context']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function incompleteBotConfigurations(): iterable
    {
        yield 'no channel ID' => [self::BOT_TOKEN, '', 'Bot not configured (empty: DISCORD_CHANNEL_ID).'];
        yield 'no token' => ['', self::BOT_CHANNEL_ID, 'Bot not configured (empty: DISCORD_BOT_TOKEN).'];
        yield 'neither' => ['', '', 'Bot not configured (empty: DISCORD_BOT_TOKEN, DISCORD_CHANNEL_ID).'];
    }

    #[DataProvider('incompleteBotConfigurations')]
    public function testIncompleteBotConfigurationSendsThroughWebhookAndLogsWhatIsMissing(string $token, string $channelId, string $expected): void
    {
        $this->addTomorrowEntry();
        $this->withDiscordBot($token, $channelId);

        $this->console(['command' => 'app:reminders:send']);

        self::assertSame([], $this->botMessages());
        self::assertCount(1, $this->webhookMessages());
        $context = $this->onlyEntryOf('discord')['context'];
        self::assertSame('webhook', $context['route'] ?? null);
        self::assertSame($expected, $context['fallback_reason'] ?? null);
    }

    public function testDisabledDeliveryLogsMissingSettingsOfBothRoutes(): void
    {
        $this->addTomorrowEntry();
        $this->withoutDiscordWebhook();

        $this->console(['command' => 'app:reminders:send']);

        $entry = $this->onlyEntryOf('discord');
        self::assertSame('INFO', $entry['level_name']);
        self::assertSame([
            'kind' => 'reminder',
            'outcome' => 'disabled',
            'reason' => 'Bot not configured (empty: DISCORD_BOT_TOKEN, DISCORD_CHANNEL_ID). DISCORD_WEBHOOK_URL is empty.',
        ], $entry['context']);
    }

    public function testServiceCheckLogsEachServiceAndFailingOneAsWarningWithWhatToFix(): void
    {
        $this->console(['command' => 'app:health:check', '--dry-run' => true]);

        $entries = [];
        foreach ($this->entriesOf('health') as $entry) {
            $entries[(string) ($entry['context']['service'] ?? '')] = $entry;
        }
        self::assertSame(['backups', 'feedback', 'discord', 'login'], array_keys($entries), 'A record for every service.');
        self::assertSame('WARNING', $entries['backups']['level_name']);
        self::assertStringStartsWith('No information about backups', (string) ($entries['backups']['context']['detail'] ?? ''));
        self::assertSame('INFO', $entries['feedback']['level_name']);
        self::assertSame('The token works.', $entries['feedback']['context']['detail'] ?? null);
    }

    public function testCheckNowButtonLogsServiceCheck(): void
    {
        $crawler = $this->client->request('GET', '/health');
        $this->client->submit($crawler->selectButton('Check now')->form());

        self::assertCount(4, $this->entriesOf('health'));
    }

    public function testUncaughtExceptionLogsError(): void
    {
        $this->client->request('GET', FailingController::PATH);

        self::assertResponseStatusCodeSame(500);
        $errors = array_filter($this->logEntries(), static fn (array $entry): bool => $entry['level'] >= 400
            && str_contains($entry['message'], FailingController::MESSAGE));
        self::assertNotEmpty($errors, 'An uncaught exception leaves a record at the error level or higher.');
    }

    public function testEveryLogEntryHasVersion(): void
    {
        $this->withVersion('1.4');

        $this->console(['command' => 'app:health:check', '--dry-run' => true]);
        $this->client->request('GET', FailingController::PATH);

        self::assertNotEmpty($this->entriesOf('health'));
        self::assertNotEmpty($this->entriesOf('request'), 'The uncaught exception.');
        foreach ($this->logEntries() as $entry) {
            self::assertSame('1.4', $entry['extra']['version'] ?? null, $entry['message']);
        }
    }

    public function testMissingPageIsNotLoggedAsError(): void
    {
        $this->client->request('GET', '/no-such-page');

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], array_filter($this->logEntries(), static fn (array $entry): bool => $entry['level'] >= 400));
    }

    /**
     * Sending, failed sending with the URL in the HTTP client's error, a service check (GET to the webhook, the GitHub
     * token) and reporting feedback: everything that touches secrets.
     */
    public function testWebhookUrlAndGitHubTokenNeverReachLog(): void
    {
        $this->addTomorrowEntry();
        $this->console(['command' => 'app:reminders:send']);
        DiscordWebhook::respondWith(new MockResponse('', ['error' => 'Idle timeout reached for "https://discord.com/api/webhooks/1/test-token".']));
        $this->console(['command' => 'app:reminders:send']);
        $this->console(['command' => 'app:health:check']);
        $this->reportFeedback('Typo');

        $log = $this->logContents();
        self::assertGreaterThanOrEqual(5, \count($this->logEntries()), 'The log has records of these operations.');
        self::assertStringNotContainsString('discord.com/api/webhooks', $log);
        self::assertStringNotContainsString('test-token', $log, 'The GitHub token and the webhook URL (both from .env.test) contain test-token.');
    }

    /**
     * The token goes in a request header, and the text of the HTTP client's exceptions is not up to us: today Symfony
     * gives only the name of the invalid header in them, but the test must also pass if it starts quoting the value.
     */
    public function testBotTokenNeverReachesLogOrMessages(): void
    {
        $this->addTomorrowEntry();
        $this->withDiscordBot();
        $output = '';
        foreach ([
            new MockResponse('{"id": "300"}', ['http_code' => 200]),
            new MockResponse('{"message": "401: Unauthorized", "code": 0}', ['http_code' => 401]),
            new MockResponse('', ['error' => 'Invalid header: CR/LF/NUL found in "Authorization: Bot '.self::BOT_TOKEN.'".']),
        ] as $response) {
            DiscordBotApi::respondWith($response);
            $output .= implode('', $this->console(['command' => 'app:reminders:send']));
            $output .= implode('', $this->console(['command' => 'app:health:check']));
        }
        $this->withoutDiscordWebhook();
        $result = $this->console(['command' => 'app:reminders:send']);

        self::assertCount(7, $this->botMessages(), 'Every sending tried the bot.');
        self::assertNotSame(0, $result['exitCode']);
        self::assertStringNotContainsString(self::BOT_TOKEN, $output.implode('', $result));
        self::assertStringNotContainsString(self::BOT_TOKEN, $this->logContents());
        self::assertStringNotContainsString(self::BOT_TOKEN, implode('', [...$this->botMessages(), ...$this->webhookMessages()]));
    }

    private function addTomorrowEntry(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack', '2026-03-16');
    }

    /**
     * @return array{message: string, context: array<string, mixed>, extra: array<string, mixed>, level: int, level_name: string, channel: string, datetime: string}
     */
    private function onlyEntryOf(string $channel): array
    {
        $entries = $this->entriesOf($channel);
        self::assertCount(1, $entries, sprintf('Expected one record in the "%s" channel.', $channel));

        return $entries[0];
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>, extra: array<string, mixed>, level: int, level_name: string, channel: string, datetime: string}>
     */
    private function entriesOf(string $channel): array
    {
        return array_values(array_filter($this->logEntries(), static fn (array $entry): bool => $entry['channel'] === $channel));
    }
}
