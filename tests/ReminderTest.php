<?php

namespace App\Tests;

use App\Tests\Fake\DiscordWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Przypomnienie: polecenie app:reminders:send wysyła na Discorda jedną wiadomość z wpisami przyszłymi,
 * do których dnia zostały 3 dni albo 1 dzień kalendarzowy. Discord jest udawany (Fake\DiscordWebhook).
 *
 * Domyślny dzień testów (--date) to niedziela 15.03.2026: „jutro” to pn 16.03, „za 3 dni” to śr 18.03.
 */
final class ReminderTest extends AppWebTestCase
{
    private const TODAY = '2026-03-15';
    private const WEBHOOK_URL = 'https://discord.com/api/webhooks/1/test-token';
    private const APP_URL = 'http://batchbook.test';

    public function testEntriesInThreeDaysAndTomorrowGoToOneMessageGroupedWithBatchTimeNoteAndLink(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-18T18:00' => 'zlać znad osadu']);
        $ipa = $this->addBatchWithEntries('IPA', ['2026-03-16T09:00' => 'chmielenie na zimno']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        $requests = $this->discordRequests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame(self::WEBHOOK_URL, $requests[0]['url']);
        self::assertSame(
            "**Za 3 dni** (śr 18.03)\n"
            ."• Merlot 2026: 18:00, zlać znad osadu → ".self::APP_URL.$merlot."\n"
            ."**Jutro** (pn 16.03)\n"
            ."• IPA: 09:00, chmielenie na zimno → ".self::APP_URL.$ipa,
            $this->sentMessage(),
        );
    }

    public function testEntriesInTwoAndFourDaysTodayAndInThePastAreLeftOut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', [
            '2026-03-14T10:00' => 'wczoraj',
            '2026-03-15T08:00' => 'dziś rano',
            '2026-03-15T18:00' => 'dziś wieczorem',
            '2026-03-16T12:00' => 'jutro',
            '2026-03-17T12:00' => 'za 2 dni',
            '2026-03-19T12:00' => 'za 4 dni',
        ]);

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: 12:00, jutro", $this->withoutLinks($this->sentMessage()));
    }

    public function testCalendarDaysCountNotHoursSoTomorrowLateAndInThreeDaysAtMidnightAreIncluded(): void
    {
        $this->addBatchWithEntries('Wino z aronii', [
            '2026-03-16T23:59' => 'jutro przed północą',
            '2026-03-18T00:00' => 'za 3 dni o północy',
            '2026-03-19T00:00' => 'za 4 dni o północy',
        ]);

        $this->sendReminders();

        self::assertSame(
            "**Za 3 dni** (śr 18.03)\n• Wino z aronii: 00:00, za 3 dni o północy\n"
            ."**Jutro** (pn 16.03)\n• Wino z aronii: 23:59, jutro przed północą",
            $this->withoutLinks($this->sentMessage()),
        );
    }

    public function testWithoutDateTodayComesFromAppClock(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-18T12:00' => 'zlać']);
        $this->setNow('2026-03-17 07:00');

        $result = $this->console(['command' => 'app:reminders:send']);

        self::assertSame(0, $result['exitCode']);
        self::assertSame("**Jutro** (śr 18.03)\n• Wino z aronii: 12:00, zlać", $this->withoutLinks($this->sentMessage()));
    }

    public function testNothingToRemindSendsNothingAndSucceeds(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-17T12:00' => 'za 2 dni']);

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('brak wpisów do przypomnienia', $result['output']);
        self::assertSame([], $this->discordRequests());
    }

    public function testDeletedEntryAndEntryOfDeletedBatchAreLeftOut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16T10:00' => 'zostaje', '2026-03-16T11:00' => 'usunięty wpis']);
        $this->deleteEntry('usunięty wpis');
        $this->addBatchWithEntries('Piwo usunięte', ['2026-03-16T12:00' => 'wpis usuniętego nastawu']);
        $this->deleteBatch('Piwo usunięte');

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: 10:00, zostaje", $this->withoutLinks($this->sentMessage()));
    }

    public function testDryRunPrintsMessageAndSendsNothing(): void
    {
        $merlot = $this->addBatchWithEntries('Merlot 2026', ['2026-03-16T18:00' => 'zlać znad osadu']);

        $result = $this->sendReminders(['--dry-run' => true]);

        self::assertSame(0, $result['exitCode']);
        self::assertSame(
            "**Jutro** (pn 16.03)\n• Merlot 2026: 18:00, zlać znad osadu → ".self::APP_URL.$merlot."\n",
            $result['output'],
        );
        self::assertSame([], $this->discordRequests());
    }

    public function testEmptyWebhookUrlDisablesRemindersWithoutError(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16T10:00' => 'zlać']);
        $this->withoutDiscordWebhook();

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('przypomnienia wyłączone', $result['output']);
        self::assertSame('', $result['errorOutput']);
        self::assertSame([], $this->discordRequests());
    }

    public function testEmptyWebhookUrlAndNothingToRemindSaysNothingToRemind(): void
    {
        $this->withoutDiscordWebhook();

        $result = $this->sendReminders();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('brak wpisów do przypomnienia', $result['output']);
        self::assertSame([], $this->discordRequests());
    }

    public function testEmptyAppUrlGivesMessageWithoutLinks(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16T10:00' => 'zlać']);
        $this->withoutAppUrl();

        $this->sendReminders();

        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: 10:00, zlać", $this->sentMessage());
    }

    public function testNoteLongerThan200CharactersIsCut(): void
    {
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16T10:00' => str_repeat('a', 150).' '.str_repeat('b', 150)]);

        $this->sendReminders();

        $expectedNote = str_repeat('a', 150).' '.str_repeat('b', 48).'…';
        self::assertSame(200, mb_strlen($expectedNote));
        self::assertSame("**Jutro** (pn 16.03)\n• Wino z aronii: 10:00, ".$expectedNote, $this->withoutLinks($this->sentMessage()));
    }

    public function testMessageOverDiscordLimitEndsWithCountOfOmittedItemsAndFits(): void
    {
        $entries = [];
        for ($i = 1; $i <= 15; ++$i) {
            $entries[] = [sprintf('2026-03-16T%02d:00', $i), sprintf('pozycja %02d ', $i).str_repeat('x', 180)];
        }
        $this->addBatchWithEntries('Wino z aronii', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(2000, mb_strlen($message));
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
            $entries[] = [sprintf('2026-03-16T%02d:00', $i), sprintf('jutro %02d ', $i).str_repeat('x', 150)];
        }
        for ($i = 1; $i <= 10; ++$i) {
            $entries[] = [sprintf('2026-03-18T%02d:00', $i), sprintf('za 3 dni %02d ', $i).str_repeat('x', 150)];
        }
        $this->addBatchWithEntries('Wino z aronii', $entries);

        $this->sendReminders();

        $message = $this->sentMessage();
        self::assertLessThanOrEqual(2000, mb_strlen($message));
        self::assertStringContainsString("\n**Jutro** (pn 16.03)\n", $message, 'Grupa „Jutro” zostaje.');
        [$inThreeDays, $tomorrow] = explode("\n**Jutro** (pn 16.03)\n", $message);
        self::assertSame(6, preg_match_all('/^• Wino z aronii: \d\d:00, jutro \d\d x+ → \S+$/mu', $tomorrow), 'Wszystkie pozycje „Jutro” zostają.');
        self::assertSame(6, substr_count($tomorrow, "\n") + 1, 'Pod „Jutro” nie ma dopisku „…i N innych”.');
        self::assertStringStartsWith("**Za 3 dni** (śr 18.03)\n• Wino z aronii: 01:00, za 3 dni 01 ", $inThreeDays, 'Ucinane są pozycje z końca grupy.');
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
        $this->addBatchWithEntries('Wino z aronii', ['2026-03-16T10:00' => 'zlać']);
        DiscordWebhook::respondWith($response);

        $result = $this->sendReminders();

        self::assertNotSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: nie wysłano przypomnienia', $result['errorOutput']);
        self::assertStringNotContainsString('test-token', $result['errorOutput'], 'URL webhooka to sekret.');
        self::assertCount(1, $this->discordRequests(), 'Bez ponawiania.');
    }

    /**
     * Treść bez części „ → link”, dla testów, w których linki nie są sprawdzane.
     */
    private function withoutLinks(string $message): string
    {
        return (string) preg_replace('/ → \S+$/mu', '', $message);
    }

    /**
     * @param array<string, string>|list<array{string, string}> $entries czas wpisu (datetime-local) => notatka
     *                                                                     albo lista par [czas, notatka]
     *
     * @return string ścieżka strony nastawu, np. /nastawy/7
     */
    private function addBatchWithEntries(string $name, array $entries): string
    {
        $this->addBatch($name);
        $this->openBatch($name);
        $path = $this->client->getRequest()->getPathInfo();

        foreach ($entries as $occurredAt => $note) {
            [$occurredAt, $note] = \is_array($note) ? $note : [(string) $occurredAt, $note];
            $this->addEntry($note, $occurredAt);
            self::assertResponseIsSuccessful();
        }

        return $path;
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

    /**
     * Treść jedynej wiadomości wysłanej na Discorda.
     */
    private function sentMessage(): string
    {
        $requests = $this->discordRequests();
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
