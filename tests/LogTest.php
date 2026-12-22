<?php

namespace App\Tests;

use App\Tests\Fake\DiscordBotApi;
use App\Tests\Fake\DiscordWebhook;
use App\Tests\Fake\FailingController;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Log Monologa (#59): jedna linia JSON na wpis. Zawsze są w nim błędy aplikacji, każda próba wysyłki
 * na Discorda i każde sprawdzenie Stanu usług, a nigdy URL webhooka i token bota Discorda ani token GitHuba.
 *
 * Domyślna chwila testów: niedziela 15.03.2026 12:00 (Europe/Warsaw), więc „jutro” to 16.03.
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
        self::assertSame('Discord odpowiedział HTTP 404: {"message": "Unknown Webhook"}', $entry['context']['reason'] ?? null);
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
            'fallback_reason' => 'Discord odpowiedział HTTP 403: {"message": "Missing Access"}',
        ], $this->onlyEntryOf('discord')['context']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function incompleteBotConfigurations(): iterable
    {
        yield 'brak ID kanału' => [self::BOT_TOKEN, '', 'Bot nieskonfigurowany (pusty DISCORD_CHANNEL_ID).'];
        yield 'brak tokena' => ['', self::BOT_CHANNEL_ID, 'Bot nieskonfigurowany (pusty DISCORD_BOT_TOKEN).'];
        yield 'brak obu' => ['', '', 'Bot nieskonfigurowany (pusty DISCORD_BOT_TOKEN i DISCORD_CHANNEL_ID).'];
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
            'reason' => 'Bot nieskonfigurowany (pusty DISCORD_BOT_TOKEN i DISCORD_CHANNEL_ID). Pusty DISCORD_WEBHOOK_URL.',
        ], $entry['context']);
    }

    public function testServiceCheckLogsEachServiceAndFailingOneAsWarningWithWhatToFix(): void
    {
        $this->console(['command' => 'app:health:check', '--dry-run' => true]);

        $entries = [];
        foreach ($this->entriesOf('health') as $entry) {
            $entries[(string) ($entry['context']['service'] ?? '')] = $entry;
        }
        self::assertSame(['backups', 'feedback', 'discord', 'login'], array_keys($entries), 'Wpis dla każdej usługi.');
        self::assertSame('WARNING', $entries['backups']['level_name']);
        self::assertStringStartsWith('Brak informacji o kopiach', (string) ($entries['backups']['context']['detail'] ?? ''));
        self::assertSame('INFO', $entries['feedback']['level_name']);
        self::assertSame('Token działa.', $entries['feedback']['context']['detail'] ?? null);
    }

    public function testCheckNowButtonLogsServiceCheck(): void
    {
        $crawler = $this->client->request('GET', '/stan-uslug');
        $this->client->submit($crawler->selectButton('Sprawdź teraz')->form());

        self::assertCount(4, $this->entriesOf('health'));
    }

    public function testUncaughtExceptionLogsError(): void
    {
        $this->client->request('GET', FailingController::PATH);

        self::assertResponseStatusCodeSame(500);
        $errors = array_filter($this->logEntries(), static fn (array $entry): bool => $entry['level'] >= 400
            && str_contains($entry['message'], FailingController::MESSAGE));
        self::assertNotEmpty($errors, 'Niezłapany wyjątek zostawia wpis na poziomie error albo wyższym.');
    }

    public function testEveryLogEntryHasVersion(): void
    {
        $this->withVersion('1.4');

        $this->console(['command' => 'app:health:check', '--dry-run' => true]);
        $this->client->request('GET', FailingController::PATH);

        self::assertNotEmpty($this->entriesOf('health'));
        self::assertNotEmpty($this->entriesOf('request'), 'Niezłapany wyjątek.');
        foreach ($this->logEntries() as $entry) {
            self::assertSame('1.4', $entry['extra']['version'] ?? null, $entry['message']);
        }
    }

    public function testMissingPageIsNotLoggedAsError(): void
    {
        $this->client->request('GET', '/nie-ma-takiej-strony');

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], array_filter($this->logEntries(), static fn (array $entry): bool => $entry['level'] >= 400));
    }

    /**
     * Wysyłka, nieudana wysyłka z URL-em w błędzie klienta HTTP, sprawdzenie usług (GET na webhook, token GitHuba)
     * i zgłoszenie uwagi: wszystko, co dotyka sekretów.
     */
    public function testWebhookUrlAndGitHubTokenNeverReachLog(): void
    {
        $this->addTomorrowEntry();
        $this->console(['command' => 'app:reminders:send']);
        DiscordWebhook::respondWith(new MockResponse('', ['error' => 'Idle timeout reached for "https://discord.com/api/webhooks/1/test-token".']));
        $this->console(['command' => 'app:reminders:send']);
        $this->console(['command' => 'app:health:check']);
        $this->reportFeedback('Literówka');

        $log = $this->logContents();
        self::assertGreaterThanOrEqual(5, \count($this->logEntries()), 'Log ma wpisy z tych operacji.');
        self::assertStringNotContainsString('discord.com/api/webhooks', $log);
        self::assertStringNotContainsString('test-token', $log, 'Token GitHuba i URL webhooka (oba z .env.test) zawierają test-token.');
    }

    /**
     * Token idzie w nagłówku żądania, a treść wyjątków klienta HTTP nie zależy od nas: dziś Symfony podaje w nich
     * tylko nazwę błędnego nagłówka, ale test ma przejść także wtedy, gdy zacznie cytować wartość.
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

        self::assertCount(7, DiscordBotApi::requests(), 'Każda wysyłka próbowała bota.');
        self::assertNotSame(0, $result['exitCode']);
        self::assertStringNotContainsString(self::BOT_TOKEN, $output.implode('', $result));
        self::assertStringNotContainsString(self::BOT_TOKEN, $this->logContents());
        self::assertStringNotContainsString(self::BOT_TOKEN, implode('', [...$this->botMessages(), ...$this->webhookMessages()]));
    }

    private function addTomorrowEntry(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać', '2026-03-16');
    }

    /**
     * @return array{message: string, context: array<string, mixed>, extra: array<string, mixed>, level: int, level_name: string, channel: string, datetime: string}
     */
    private function onlyEntryOf(string $channel): array
    {
        $entries = $this->entriesOf($channel);
        self::assertCount(1, $entries, sprintf('Oczekiwano jednego wpisu w kanale „%s”.', $channel));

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
