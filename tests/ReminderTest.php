<?php

namespace App\Tests;

use App\Discord\DiscordChannel;
use App\Tests\Fake\DiscordBotApi;
use App\Tests\Fake\DiscordWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Reminder: the app:reminders:send command sends one Discord message with overdue Plans and Plans whose day is
 * 3 calendar days or 1 calendar day away. Discord is fake (Fake\DiscordBotApi, Fake\DiscordWebhook).
 *
 * The default test day (--date) is Sunday 15.03.2026: "tomorrow" is Mon 16.03, "in 3 days" is Wed 18.03.
 */
final class ReminderTest extends AppWebTestCase
{
    use BatchesWithEntries;

    private const TODAY = '2026-03-15';
    private const WEBHOOK_URL = 'https://discord.com/api/webhooks/1/test-token';
    private const APP_URL = 'http://batchbook.test';

    public function testEntriesInThreeDaysAndTomorrowGoToOneMessageGroupedWithBatchNoteAndLinkWithoutTime(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-18' => 'rack off the lees']);
        $ipa = $this->addBatchWithEntries('IPA', ['2026-03-16' => 'dry hopping']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        $requests = $this->webhookRequests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame(self::WEBHOOK_URL, $requests[0]['url']);
        self::assertSame(
            "**In 3 days** (Wed 18.03)\n"
            ."• Merlot 2026: rack off the lees → ".self::APP_URL.$merlot."\n"
            ."**Tomorrow** (Mon 16.03)\n"
            ."• IPA: dry hopping → ".self::APP_URL.$ipa,
            $this->sentMessage(),
        );
    }

    public function testOverduePlansGoToOverdueSectionAtTheStartWithBatchNoteAndLink(): void
    {
        $merlot = $this->addPlans('Merlot 2026', ['2026-03-08' => 'rack off the lees']);
        $ipa = $this->addPlans('IPA', ['2026-03-14' => 'dry hopping', '2026-03-16' => 'bottling']);

        $this->sendReminders();

        self::assertSame(
            "**Overdue**\n"
            ."• Merlot 2026: rack off the lees → ".self::APP_URL.$merlot."\n"
            ."• IPA: dry hopping → ".self::APP_URL.$ipa."\n"
            ."**Tomorrow** (Mon 16.03)\n"
            ."• IPA: bottling → ".self::APP_URL.$ipa,
            $this->sentMessage(),
        );
    }

    public function testOnlyOverduePlansStillGiveReminder(): void
    {
        $this->addPlans('Chokeberry wine', ['2026-03-12' => 'rack']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertSame("**Overdue**\n• Chokeberry wine: rack", $this->withoutLinks($this->sentMessage()));
    }

    public function testMessageOverDiscordLimitCutsOverdueSectionLastAndKeepsHeadings(): void
    {
        $entries = [];
        for ($i = 1; $i <= 12; ++$i) {
            $entries[] = ['2026-03-10', sprintf('overdue %02d ', $i).str_repeat('x', 150)];
        }
        for ($i = 1; $i <= 3; ++$i) {
            $entries[] = ['2026-03-16', sprintf('tomorrow %02d ', $i).str_repeat('x', 150)];
            $entries[] = ['2026-03-18', sprintf('in 3 days %02d ', $i).str_repeat('x', 150)];
        }
        $this->addPlans('Chokeberry wine', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(DiscordChannel::MAX_LENGTH, mb_strlen($message));
        self::assertSame(1, preg_match(
            '/^\*\*Overdue\*\*\n(.*)\n\*\*In 3 days\*\* \(Wed 18\.03\)\n…and 3 more\n\*\*Tomorrow\*\* \(Mon 16\.03\)\n…and 3 more$/su',
            $message,
            $overdue,
        ), 'Headings stay in the order Overdue, In 3 days, Tomorrow; farther sections are cut first.');
        self::assertStringStartsWith('• Chokeberry wine: overdue 01 ', $overdue[1], 'Items are cut from the end of the section.');
        self::assertSame(1, preg_match('/\n…and (\d+) more$/u', $overdue[1], $omitted), 'The "…and N more" row ends the "Overdue" section.');
        self::assertSame(12, preg_match_all('/^• /mu', $overdue[1]) + (int) $omitted[1]);
    }

    public function testCancelledEntryInThreeDaysIsLeftOut(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', [
            '2026-03-18' => 'cancelled, in 3 days',
            '2026-03-16' => 'plan for tomorrow',
        ]);
        $plan = $this->entryWithNote($this->openBatch('Chokeberry wine'), 'cancelled, in 3 days');
        $this->client->submit($plan->selectButton('Cancel')->form());
        self::assertResponseRedirects(null, 303);

        $this->sendReminders();

        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: plan for tomorrow", $this->withoutLinks($this->sentMessage()));
    }

    /**
     * A done entry cannot get a future date when edited, so each one is added with the clock set to its day.
     */
    public function testDoneEntriesInThreeDaysAndTomorrowAreLeftOut(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'plan for tomorrow']);
        $this->setNow('2026-03-16 12:00');
        $this->addEntry('done, tomorrow', '2026-03-16');
        $this->setNow('2026-03-18 12:00');
        $this->addEntry('done, in 3 days', '2026-03-18');
        $this->setNow(self::DEFAULT_NOW);
        $journal = $this->openBatch('Chokeberry wine');
        self::assertSame([
            ['18.03.2026', 'done, in 3 days'],
            ['16.03.2026', 'done, tomorrow'],
            ['16.03.2026', 'plan for tomorrow'],
        ], $this->journal($journal));
        self::assertCount(1, $journal->filter('[data-entry-plan]'), 'Only "plan for tomorrow" is a Plan.');

        $this->sendReminders();

        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: plan for tomorrow", $this->withoutLinks($this->sentMessage()));
    }

    public function testPlanForTodayIsLeftOut(): void
    {
        $this->addPlans('Chokeberry wine', ['2026-03-15' => 'plan for today', '2026-03-16' => 'plan for tomorrow']);

        $this->sendReminders();

        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: plan for tomorrow", $this->withoutLinks($this->sentMessage()));
    }

    public function testPlansInTwoAndFourDaysAndDoneEntriesForTodayAndYesterdayAreLeftOut(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', [
            '2026-03-14' => 'yesterday',
            '2026-03-15' => 'today',
            '2026-03-16' => 'tomorrow',
            '2026-03-17' => 'in 2 days',
            '2026-03-19' => 'in 4 days',
        ]);

        $this->sendReminders();

        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: tomorrow", $this->withoutLinks($this->sentMessage()));
    }

    public function testWithoutDateTodayComesFromAppClock(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-18' => 'rack']);
        $this->setNow('2026-03-17 07:00');

        $result = $this->console(['command' => 'app:reminders:send']);

        self::assertSame(0, $result['exitCode']);
        self::assertSame("**Tomorrow** (Wed 18.03)\n• Chokeberry wine: rack", $this->withoutLinks($this->sentMessage()));
    }

    public function testNothingToRemindSendsNothingAndSucceeds(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-17' => 'in 2 days']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('nothing to remind about', $result['output']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testDeletedEntryAndEntryOfDeletedBatchAreLeftOut(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', [['2026-03-16', 'stays'], ['2026-03-16', 'deleted entry']]);
        $this->deleteEntry('deleted entry');
        $this->addBatchWithEntries('Deleted beer', ['2026-03-16' => 'entry of deleted batch']);
        $this->deleteBatch('Deleted beer');

        $this->sendReminders();

        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: stays", $this->withoutLinks($this->sentMessage()));
    }

    public function testDryRunPrintsMessageAndSendsNothing(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-16' => 'rack off the lees']);

        $this->withDiscordBot();
        $result = $this->sendReminders(['--dry-run' => true]);

        self::assertSame(0, $result['exitCode']);
        self::assertSame([], DiscordBotApi::requests());
        self::assertSame(
            "**Tomorrow** (Mon 16.03)\n• Merlot 2026: rack off the lees → ".self::APP_URL.$merlot."\n",
            $result['output'],
        );
        self::assertSame([], $this->webhookRequests());
    }

    public function testEmptyWebhookUrlDisablesRemindersWithoutError(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'rack']);
        $this->withoutDiscordWebhook();

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('reminders disabled', $result['output']);
        self::assertSame('', $result['errorOutput']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testDisabledRemindersMessageNamesMissingSettingsOfBothRoutes(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'rack']);
        $this->withoutDiscordWebhook();
        $this->withDiscordBot(channelId: '');

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertSame(
            '2026-03-15: reminders disabled. Bot not configured (empty: DISCORD_CHANNEL_ID). DISCORD_WEBHOOK_URL is empty.',
            trim($result['output']),
        );
        self::assertSame([], $this->webhookRequests());
        self::assertSame([], DiscordBotApi::requests());
    }

    public function testEmptyWebhookUrlAndNothingToRemindSaysNothingToRemind(): void
    {
        $this->withoutDiscordWebhook();

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('nothing to remind about', $result['output']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testEmptyAppUrlGivesMessageWithoutLinks(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'rack']);
        $this->withoutAppUrl();

        $this->sendReminders();

        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: rack", $this->sentMessage());
    }

    public function testNoteLongerThan200CharactersIsCut(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => str_repeat('a', 150).' '.str_repeat('b', 150)]);

        $this->sendReminders();

        $expectedNote = str_repeat('a', 150).' '.str_repeat('b', 48).'…';
        self::assertSame(200, mb_strlen($expectedNote));
        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: ".$expectedNote, $this->withoutLinks($this->sentMessage()));
    }

    public function testMessageOverDiscordLimitEndsWithCountOfOmittedItemsAndFits(): void
    {
        $entries = [];
        for ($i = 1; $i <= 15; ++$i) {
            $entries[] = ['2026-03-16', sprintf('item %02d ', $i).str_repeat('x', 180)];
        }
        $this->addBatchWithEntries('Chokeberry wine', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(DiscordChannel::MAX_LENGTH, mb_strlen($message));
        self::assertSame(1, preg_match('/\n…and (\d+) more$/u', $message, $omitted), 'The "…and N more" row is missing.');
        $kept = preg_match_all('/^• /mu', $message);
        self::assertGreaterThan(0, $kept);
        self::assertSame(15, $kept + (int) $omitted[1]);
        self::assertStringContainsString('item 01 ', $message, 'Items are cut from the end.');
    }

    public function testMessageOverDiscordLimitDropsInThreeDaysItemsBeforeTomorrowItems(): void
    {
        $entries = [];
        for ($i = 1; $i <= 6; ++$i) {
            $entries[] = ['2026-03-16', sprintf('tomorrow %02d ', $i).str_repeat('x', 150)];
        }
        for ($i = 1; $i <= 10; ++$i) {
            $entries[] = ['2026-03-18', sprintf('in 3 days %02d ', $i).str_repeat('x', 150)];
        }
        $this->addBatchWithEntries('Chokeberry wine', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(DiscordChannel::MAX_LENGTH, mb_strlen($message));
        self::assertStringContainsString("\n**Tomorrow** (Mon 16.03)\n", $message, 'The "Tomorrow" group stays.');
        [$inThreeDays, $tomorrow] = explode("\n**Tomorrow** (Mon 16.03)\n", $message);
        self::assertSame(6, preg_match_all('/^• Chokeberry wine: tomorrow \d\d x+ → \S+$/mu', $tomorrow), 'All "Tomorrow" items stay.');
        self::assertSame(6, substr_count($tomorrow, "\n") + 1, 'There is no "…and N more" row under "Tomorrow".');
        self::assertStringStartsWith("**In 3 days** (Wed 18.03)\n• Chokeberry wine: in 3 days 01 ", $inThreeDays, 'Items are cut from the end of the group.');
        self::assertSame(1, preg_match('/\n…and (\d+) more$/u', $inThreeDays, $omitted), 'The "…and N more" row ends the "In 3 days" group.');
        self::assertSame(10, preg_match_all('/^• /mu', $inThreeDays) + (int) $omitted[1]);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function discordFailures(): iterable
    {
        yield '404 unknown webhook' => [new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404])];
        yield '400 rejected content' => [new MockResponse('{"content": ["Must be 2000 or fewer in length."]}', ['http_code' => 400])];
        yield '500 Discord error' => [new MockResponse('', ['http_code' => 500])];
        yield 'timeout' => [new MockResponse('', ['error' => 'Idle timeout reached for "'.self::WEBHOOK_URL.'".'])];
    }

    #[DataProvider('discordFailures')]
    public function testDiscordFailureGivesErrorMessageAndNonZeroExitCode(MockResponse $response): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'rack']);
        DiscordWebhook::respondWith($response);

        $result = $this->sendReminders();

        self::assertNotSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: reminder not sent', $result['errorOutput']);
        self::assertStringNotContainsString('test-token', $result['errorOutput'], 'The webhook URL is a secret.');
        self::assertCount(1, $this->webhookRequests(), 'No retries.');
    }

    public function testConfiguredBotSendsReminderToItsChannelAndWebhookGetsNothing(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-16' => 'rack off the lees']);
        $this->withDiscordBot();

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: reminder sent.', $result['output']);
        $requests = DiscordBotApi::requests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame('https://discord.com/api/v10/channels/200/messages', $requests[0]['url']);
        self::assertContains('Authorization: Bot '.self::BOT_TOKEN, $requests[0]['options']['headers'] ?? []);
        self::assertSame(["**Tomorrow** (Mon 16.03)\n• Merlot 2026: rack off the lees → ".self::APP_URL.$merlot], $this->botMessages());
        self::assertSame([], $this->webhookRequests());
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function botFailures(): iterable
    {
        yield '401 rejected token' => [new MockResponse('{"message": "401: Unauthorized", "code": 0}', ['http_code' => 401])];
        yield '403 no access to the channel' => [new MockResponse('{"message": "Missing Access", "code": 50001}', ['http_code' => 403])];
        yield '500 Discord error' => [new MockResponse('', ['http_code' => 500])];
        yield 'timeout' => [new MockResponse('', ['error' => 'Idle timeout reached for "https://discord.com/api/v10/channels/200/messages".'])];
    }

    #[DataProvider('botFailures')]
    public function testAfterBotFailureSameReminderGoesThroughWebhook(MockResponse $response): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'rack']);
        $this->withDiscordBot();
        DiscordBotApi::respondWith($response);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertSame('', $result['errorOutput']);
        self::assertSame("**Tomorrow** (Mon 16.03)\n• Chokeberry wine: rack", $this->withoutLinks($this->sentMessage()));
        self::assertSame([$this->sentMessage()], $this->botMessages(), 'The same content, no retries.');
    }

    public function testBotAndWebhookFailureGivesBothReasonsAndNonZeroExitCode(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'rack']);
        $this->withDiscordBot();
        DiscordBotApi::respondWith(new MockResponse('{"message": "Missing Access", "code": 50001}', ['http_code' => 403]));
        DiscordWebhook::respondWith(new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404]));

        $result = $this->sendReminders();

        self::assertNotSame(0, $result['exitCode']);
        self::assertSame(
            '2026-03-15: reminder not sent. Bot: Discord responded with HTTP 403: {"message": "Missing Access", "code": 50001}'
            .' Webhook: Discord responded with HTTP 404: {"message": "Unknown Webhook", "code": 10015}',
            trim($result['errorOutput']),
        );
    }

    public function testBotFailureWithoutWebhookGivesReasonsAndNonZeroExitCode(): void
    {
        $this->addBatchWithEntries('Chokeberry wine', ['2026-03-16' => 'rack']);
        $this->withDiscordBot();
        $this->withoutDiscordWebhook();
        DiscordBotApi::respondWith(new MockResponse('', ['http_code' => 401]));

        $result = $this->sendReminders();

        self::assertNotSame(0, $result['exitCode']);
        self::assertSame(
            '2026-03-15: reminder not sent. Bot: Discord responded with HTTP 401. Webhook: DISCORD_WEBHOOK_URL is empty.',
            trim($result['errorOutput']),
        );
        self::assertSame([], $this->webhookRequests());
    }

    /**
     * The content without the " → link" part, for tests that do not check links.
     */
    private function withoutLinks(string $message): string
    {
        return (string) preg_replace('/ → \S+$/mu', '', $message);
    }

    /**
     * @param array<string, string|bool> $options
     *
     * @return array{exitCode: int, output: string, errorOutput: string}
     */
    private function sendReminders(array $options = []): array
    {
        return $this->console(['command' => 'app:reminders:send', '--date' => self::TODAY] + $options);
    }

    private function sentMessage(): string
    {
        $requests = $this->webhookRequests();
        self::assertCount(1, $requests, 'Expected exactly one Discord message.');
        $body = $requests[0]['options']['body'] ?? '';
        self::assertIsString($body);
        $json = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        self::assertSame(['content'], array_keys($json));
        self::assertIsString($json['content']);

        return $json['content'];
    }
}
