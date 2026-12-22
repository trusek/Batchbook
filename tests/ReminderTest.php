<?php

namespace App\Tests;

use App\Discord\DiscordChannel;
use App\Tests\Fake\DiscordBotApi;
use App\Tests\Fake\DiscordWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Przypomnienie: polecenie app:reminders:send wysyła na Discorda jedną wiadomość z Planami zaległymi i Planami,
 * do których dnia zostały 3 dni albo 1 dzień kalendarzowy. Discord jest udawany (Fake\DiscordBotApi, Fake\DiscordWebhook).
 *
 * Domyślny dzień testów (--date) to niedziela 15.03.2026: „jutro” to pn 16.03, „za 3 dni” to śr 18.03.
 */
final class ReminderTest extends AppWebTestCase
{
    use BatchesWithEntries;

    private const TODAY = '2026-03-15';
    private const WEBHOOK_URL = 'https://discord.com/api/webhooks/1/test-token';
    private const APP_URL = 'http://batchbook.test';

    public function testEntriesInThreeDaysAndTomorrowGoToOneMessageGroupedWithBatchNoteAndLinkWithoutTime(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-18' => 'zlać znad osadu']);
        $ipa = $this->addBatchWithEntries('IPA', ['2026-03-16' => 'chmielenie na zimno']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        $requests = $this->webhookRequests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame(self::WEBHOOK_URL, $requests[0]['url']);
        self::assertSame(
            "**Za 3 dni** (śr 18.03)\n"
            ."• Merlot 2026: zlać znad osadu → ".self::APP_URL.$merlot."\n"
            ."**Jutro** (pn 16.03)\n"
            ."• IPA: chmielenie na zimno → ".self::APP_URL.$ipa,
            $this->sentMessage(),
        );
    }

    public function testOverduePlansGoToOverdueSectionAtTheStartWithBatchNoteAndLink(): void
    {
        $merlot = $this->addPlans('Merlot 2026', ['2026-03-08' => 'zlać znad osadu']);
        $ipa = $this->addPlans('IPA', ['2026-03-14' => 'chmielenie na zimno', '2026-03-16' => 'butelkowanie']);

        $this->sendReminders();

        self::assertSame(
            "**Zaległe**\n"
            ."• Merlot 2026: zlać znad osadu → ".self::APP_URL.$merlot."\n"
            ."• IPA: chmielenie na zimno → ".self::APP_URL.$ipa."\n"
            ."**Jutro** (pn 16.03)\n"
            ."• IPA: butelkowanie → ".self::APP_URL.$ipa,
            $this->sentMessage(),
        );
    }

    public function testOnlyOverduePlansStillGiveReminder(): void
    {
        $this->addPlans('Wino z aronii', ['2026-03-12' => 'zlać']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertSame("**Zaległe**\n• Wino z aronii: zlać", $this->withoutLinks($this->sentMessage()));
    }

    public function testMessageOverDiscordLimitCutsOverdueSectionLastAndKeepsHeadings(): void
    {
        $entries = [];
        for ($i = 1; $i <= 12; ++$i) {
            $entries[] = ['2026-03-10', sprintf('zaległe %02d ', $i).str_repeat('x', 150)];
        }
        for ($i = 1; $i <= 3; ++$i) {
            $entries[] = ['2026-03-16', sprintf('jutro %02d ', $i).str_repeat('x', 150)];
            $entries[] = ['2026-03-18', sprintf('za 3 dni %02d ', $i).str_repeat('x', 150)];
        }
        $this->addPlans('Wino z aronii', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(DiscordChannel::MAX_LENGTH, mb_strlen($message));
        self::assertSame(1, preg_match(
            '/^\*\*Zaległe\*\*\n(.*)\n\*\*Za 3 dni\*\* \(śr 18\.03\)\n…i 3 innych\n\*\*Jutro\*\* \(pn 16\.03\)\n…i 3 innych$/su',
            $message,
            $overdue,
        ), 'Nagłówki zostają w kolejności Zaległe, Za 3 dni, Jutro; najpierw ucinane są dalsze sekcje.');
        self::assertStringStartsWith('• Wino z aronii: zaległe 01 ', $overdue[1], 'Ucinane są pozycje z końca sekcji.');
        self::assertSame(1, preg_match('/\n…i (\d+) innych$/u', $overdue[1], $omitted), 'Dopisek „…i N innych” zamyka sekcję „Zaległe”.');
        self::assertSame(12, preg_match_all('/^• /mu', $overdue[1]) + (int) $omitted[1]);
    }

    public function testCancelledEntryInThreeDaysIsLeftOut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', [
            '2026-03-18' => 'anulowany, za 3 dni',
            '2026-03-16' => 'plan na jutro',
        ]);
        $plan = $this->entryWithNote($this->openBatch('Wino z aronii'), 'anulowany, za 3 dni');
        $this->client->submit($plan->selectButton('Anuluj')->form());
        self::assertResponseRedirects(null, 303);

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: plan na jutro", $this->withoutLinks($this->sentMessage()));
    }

    /**
     * Zrobiony wpis nie może dostać przyszłej daty w edycji, więc każdy jest dodany przy zegarze ustawionym na jego dzień.
     */
    public function testDoneEntriesInThreeDaysAndTomorrowAreLeftOut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'plan na jutro']);
        $this->setNow('2026-03-16 12:00');
        $this->addEntry('zrobiony, jutro', '2026-03-16');
        $this->setNow('2026-03-18 12:00');
        $this->addEntry('zrobiony, za 3 dni', '2026-03-18');
        $this->setNow(self::DEFAULT_NOW);
        $journal = $this->openBatch('Wino z aronii');
        self::assertSame([
            ['18.03.2026', 'zrobiony, za 3 dni'],
            ['16.03.2026', 'zrobiony, jutro'],
            ['16.03.2026', 'plan na jutro'],
        ], $this->journal($journal));
        self::assertCount(1, $journal->filter('[data-entry-plan]'), 'Planem jest tylko „plan na jutro”.');

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: plan na jutro", $this->withoutLinks($this->sentMessage()));
    }

    public function testPlanForTodayIsLeftOut(): void
    {
        $this->addPlans('Wino z aronii', ['2026-03-15' => 'plan na dziś', '2026-03-16' => 'plan na jutro']);

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: plan na jutro", $this->withoutLinks($this->sentMessage()));
    }

    public function testPlansInTwoAndFourDaysAndDoneEntriesForTodayAndYesterdayAreLeftOut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', [
            '2026-03-14' => 'wczoraj',
            '2026-03-15' => 'dziś',
            '2026-03-16' => 'jutro',
            '2026-03-17' => 'za 2 dni',
            '2026-03-19' => 'za 4 dni',
        ]);

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: jutro", $this->withoutLinks($this->sentMessage()));
    }

    public function testWithoutDateTodayComesFromAppClock(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-18' => 'zlać']);
        $this->setNow('2026-03-17 07:00');

        $result = $this->console(['command' => 'app:reminders:send']);

        self::assertSame(0, $result['exitCode']);
        self::assertSame("**Jutro** (śr 18.03)\n• Wino z aronii: zlać", $this->withoutLinks($this->sentMessage()));
    }

    public function testNothingToRemindSendsNothingAndSucceeds(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-17' => 'za 2 dni']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('brak wpisów do przypomnienia', $result['output']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testDeletedEntryAndEntryOfDeletedBatchAreLeftOut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', [['2026-03-16', 'zostaje'], ['2026-03-16', 'usunięty wpis']]);
        $this->deleteEntry('usunięty wpis');
        $this->addBatchWithEntries('Piwo usunięte', ['2026-03-16' => 'wpis usuniętego nastawu']);
        $this->deleteBatch('Piwo usunięte');

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: zostaje", $this->withoutLinks($this->sentMessage()));
    }

    public function testDryRunPrintsMessageAndSendsNothing(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-16' => 'zlać znad osadu']);

        $this->withDiscordBot();
        $result = $this->sendReminders(['--dry-run' => true]);

        self::assertSame(0, $result['exitCode']);
        self::assertSame([], DiscordBotApi::requests());
        self::assertSame(
            "**Jutro** (pn 16.03)\n• Merlot 2026: zlać znad osadu → ".self::APP_URL.$merlot."\n",
            $result['output'],
        );
        self::assertSame([], $this->webhookRequests());
    }

    public function testEmptyWebhookUrlDisablesRemindersWithoutError(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'zlać']);
        $this->withoutDiscordWebhook();

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('przypomnienia wyłączone', $result['output']);
        self::assertSame('', $result['errorOutput']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testDisabledRemindersMessageNamesMissingSettingsOfBothRoutes(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'zlać']);
        $this->withoutDiscordWebhook();
        $this->withDiscordBot(channelId: '');

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertSame(
            '2026-03-15: przypomnienia wyłączone. Bot nieskonfigurowany (pusty DISCORD_CHANNEL_ID). Pusty DISCORD_WEBHOOK_URL.',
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
        self::assertStringContainsString('brak wpisów do przypomnienia', $result['output']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testEmptyAppUrlGivesMessageWithoutLinks(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'zlać']);
        $this->withoutAppUrl();

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: zlać", $this->sentMessage());
    }

    public function testNoteLongerThan200CharactersIsCut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => str_repeat('a', 150).' '.str_repeat('b', 150)]);

        $this->sendReminders();

        $expectedNote = str_repeat('a', 150).' '.str_repeat('b', 48).'…';
        self::assertSame(200, mb_strlen($expectedNote));
        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: ".$expectedNote, $this->withoutLinks($this->sentMessage()));
    }

    public function testMessageOverDiscordLimitEndsWithCountOfOmittedItemsAndFits(): void
    {
        $entries = [];
        for ($i = 1; $i <= 15; ++$i) {
            $entries[] = ['2026-03-16', sprintf('pozycja %02d ', $i).str_repeat('x', 180)];
        }
        $this->addBatchWithEntries('Wino z aronii', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(DiscordChannel::MAX_LENGTH, mb_strlen($message));
        self::assertSame(1, preg_match('/\n…i (\d+) innych$/u', $message, $omitted), 'Brak dopisku „…i N innych”.');
        $kept = preg_match_all('/^• /mu', $message);
        self::assertGreaterThan(0, $kept);
        self::assertSame(15, $kept + (int) $omitted[1]);
        self::assertStringContainsString('pozycja 01 ', $message, 'Ucinane są pozycje z końca.');
    }

    public function testMessageOverDiscordLimitDropsInThreeDaysItemsBeforeTomorrowItems(): void
    {
        $entries = [];
        for ($i = 1; $i <= 6; ++$i) {
            $entries[] = ['2026-03-16', sprintf('jutro %02d ', $i).str_repeat('x', 150)];
        }
        for ($i = 1; $i <= 10; ++$i) {
            $entries[] = ['2026-03-18', sprintf('za 3 dni %02d ', $i).str_repeat('x', 150)];
        }
        $this->addBatchWithEntries('Wino z aronii', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(DiscordChannel::MAX_LENGTH, mb_strlen($message));
        self::assertStringContainsString("\n**Jutro** (pn 16.03)\n", $message, 'Grupa „Jutro” zostaje.');
        [$inThreeDays, $tomorrow] = explode("\n**Jutro** (pn 16.03)\n", $message);
        self::assertSame(6, preg_match_all('/^• Wino z aronii: jutro \d\d x+ → \S+$/mu', $tomorrow), 'Wszystkie pozycje „Jutro” zostają.');
        self::assertSame(6, substr_count($tomorrow, "\n") + 1, 'Pod „Jutro” nie ma dopisku „…i N innych”.');
        self::assertStringStartsWith("**Za 3 dni** (śr 18.03)\n• Wino z aronii: za 3 dni 01 ", $inThreeDays, 'Ucinane są pozycje z końca grupy.');
        self::assertSame(1, preg_match('/\n…i (\d+) innych$/u', $inThreeDays, $omitted), 'Dopisek „…i N innych” zamyka grupę „Za 3 dni”.');
        self::assertSame(10, preg_match_all('/^• /mu', $inThreeDays) + (int) $omitted[1]);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function discordFailures(): iterable
    {
        yield '404 nieznany webhook' => [new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404])];
        yield '400 odrzucona treść' => [new MockResponse('{"content": ["Must be 2000 or fewer in length."]}', ['http_code' => 400])];
        yield '500 błąd Discorda' => [new MockResponse('', ['http_code' => 500])];
        yield 'przekroczony czas' => [new MockResponse('', ['error' => 'Idle timeout reached for "'.self::WEBHOOK_URL.'".'])];
    }

    #[DataProvider('discordFailures')]
    public function testDiscordFailureGivesErrorMessageAndNonZeroExitCode(MockResponse $response): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'zlać']);
        DiscordWebhook::respondWith($response);

        $result = $this->sendReminders();

        self::assertNotSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: nie wysłano przypomnienia', $result['errorOutput']);
        self::assertStringNotContainsString('test-token', $result['errorOutput'], 'URL webhooka to sekret.');
        self::assertCount(1, $this->webhookRequests(), 'Bez ponawiania.');
    }

    public function testConfiguredBotSendsReminderToItsChannelAndWebhookGetsNothing(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-16' => 'zlać znad osadu']);
        $this->withDiscordBot();

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: wysłano przypomnienie.', $result['output']);
        $requests = DiscordBotApi::requests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame('https://discord.com/api/v10/channels/200/messages', $requests[0]['url']);
        self::assertContains('Authorization: Bot sekret-bota', $requests[0]['options']['headers'] ?? []);
        self::assertSame(["**Jutro** (pn 16.03)\n• Merlot 2026: zlać znad osadu → ".self::APP_URL.$merlot], $this->botMessages());
        self::assertSame([], $this->webhookRequests());
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function botFailures(): iterable
    {
        yield '401 odrzucony token' => [new MockResponse('{"message": "401: Unauthorized", "code": 0}', ['http_code' => 401])];
        yield '403 brak dostępu do kanału' => [new MockResponse('{"message": "Missing Access", "code": 50001}', ['http_code' => 403])];
        yield '500 błąd Discorda' => [new MockResponse('', ['http_code' => 500])];
        yield 'przekroczony czas' => [new MockResponse('', ['error' => 'Idle timeout reached for "https://discord.com/api/v10/channels/200/messages".'])];
    }

    #[DataProvider('botFailures')]
    public function testAfterBotFailureSameReminderGoesThroughWebhook(MockResponse $response): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'zlać']);
        $this->withDiscordBot();
        DiscordBotApi::respondWith($response);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertSame('', $result['errorOutput']);
        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: zlać", $this->withoutLinks($this->sentMessage()));
        self::assertSame([$this->sentMessage()], $this->botMessages(), 'Ta sama treść, bez ponawiania.');
    }

    public function testBotAndWebhookFailureGivesBothReasonsAndNonZeroExitCode(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'zlać']);
        $this->withDiscordBot();
        DiscordBotApi::respondWith(new MockResponse('{"message": "Missing Access", "code": 50001}', ['http_code' => 403]));
        DiscordWebhook::respondWith(new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404]));

        $result = $this->sendReminders();

        self::assertNotSame(0, $result['exitCode']);
        self::assertSame(
            '2026-03-15: nie wysłano przypomnienia. Bot: Discord odpowiedział HTTP 403: {"message": "Missing Access", "code": 50001}'
            .' Webhook: Discord odpowiedział HTTP 404: {"message": "Unknown Webhook", "code": 10015}',
            trim($result['errorOutput']),
        );
    }

    public function testBotFailureWithoutWebhookGivesReasonsAndNonZeroExitCode(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16' => 'zlać']);
        $this->withDiscordBot();
        $this->withoutDiscordWebhook();
        DiscordBotApi::respondWith(new MockResponse('', ['http_code' => 401]));

        $result = $this->sendReminders();

        self::assertNotSame(0, $result['exitCode']);
        self::assertSame(
            '2026-03-15: nie wysłano przypomnienia. Bot: Discord odpowiedział HTTP 401. Webhook: pusty DISCORD_WEBHOOK_URL.',
            trim($result['errorOutput']),
        );
        self::assertSame([], $this->webhookRequests());
    }

    /**
     * Treść bez części „ → link”, dla testów, w których linki nie są sprawdzane.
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
        self::assertCount(1, $requests, 'Oczekiwano dokładnie jednej wiadomości na Discordzie.');
        $body = $requests[0]['options']['body'] ?? '';
        self::assertIsString($body);
        $json = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        self::assertSame(['content'], array_keys($json));
        self::assertIsString($json['content']);

        return $json['content'];
    }
}
