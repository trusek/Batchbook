<?php

namespace App\Tests;

use App\Tests\Fake\DiscordWebhook;
use App\Tests\Fake\FailingController;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Log Monologa (#59): jedna linia JSON na wpis. Zawsze są w nim błędy aplikacji, każda próba wysyłki
 * na Discorda i każde sprawdzenie Stanu usług, a nigdy URL webhooka Discorda ani token GitHuba.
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
