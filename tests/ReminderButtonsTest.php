<?php

namespace App\Tests;

use App\Tests\Fake\DiscordBotApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The Done and Cancel buttons in the bot's Reminder: the layout of the message (Components V2) sent to the fake Discord.
 *
 * The test day is Sunday 15.03.2026: "tomorrow" is Mon 16.03, "in 3 days" is Wed 18.03.
 */
final class ReminderButtonsTest extends AppWebTestCase
{
    use BatchesWithEntries;
    use ReminderMessages;

    public function testPlansHaveTheirOwnButtonsAndLinksInSections(): void
    {
        $merlot = $this->addPlans('Merlot 2026', [['2026-03-08', 'rack off the lees'], ['2026-03-18', 'add sulphite']]);
        $ipa = $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);

        $message = $this->sendReminder();

        self::assertArrayNotHasKey('content', $message, 'Discord rejects content together with Components V2.');
        self::assertSame(32768, $message['flags'] ?? null, 'The IS_COMPONENTS_V2 flag.');
        self::assertSame([
            '**Overdue**',
            '• Merlot 2026: rack off the lees → http://batchbook.test'.$merlot,
            '[Done] [Cancel]',
            '**In 3 days** (Wed 18.03)',
            '• Merlot 2026: add sulphite → http://batchbook.test'.$merlot,
            '[Done] [Cancel]',
            '**Tomorrow** (Mon 16.03)',
            '• IPA: dry hopping → http://batchbook.test'.$ipa,
            '[Done] [Cancel]',
        ], $this->lines($message));
        $customIds = array_column($this->buttons($message), 'custom_id');
        self::assertCount(6, array_unique($customIds), 'Every button has its own ID.');
        self::assertSame([], $this->webhookRequests());
        self::assertCount(1, DiscordBotApi::requests());
    }

    public function testTooManyPlansFitInComponentLimitAndFarthestSectionIsCutFirst(): void
    {
        $this->addPlans('IPA', [
            ...$this->numbered('2026-03-10', 'overdue', 5),
            ...$this->numbered('2026-03-16', 'tomorrow', 5),
            ...$this->numbered('2026-03-18', 'in 3 days', 5),
        ]);

        $message = $this->sendReminder();

        self::assertLessThanOrEqual(40, $this->componentCount($message));
        self::assertSame([
            '**Overdue**',
            '• IPA: overdue 1',
            '• IPA: overdue 2',
            '• IPA: overdue 3',
            '• IPA: overdue 4',
            '• IPA: overdue 5',
            '**In 3 days** (Wed 18.03)',
            '…and 5 more',
            '**Tomorrow** (Mon 16.03)',
            '• IPA: tomorrow 1',
            '• IPA: tomorrow 2',
            '• IPA: tomorrow 3',
            '…and 2 more',
        ], $this->withoutButtonRows($message));
        self::assertCount(16, $this->buttons($message));
    }

    public function testOverduePlansAreCutLastWhenTheyAloneExceedComponentLimit(): void
    {
        $this->addPlans('IPA', [
            ...$this->numbered('2026-03-10', 'overdue', 12),
            ...$this->numbered('2026-03-16', 'tomorrow', 2),
            ...$this->numbered('2026-03-18', 'in 3 days', 2),
        ]);

        $message = $this->sendReminder();

        self::assertLessThanOrEqual(40, $this->componentCount($message));
        $lines = $this->withoutButtonRows($message);
        self::assertSame(
            ['…and 4 more', '**In 3 days** (Wed 18.03)', '…and 2 more', '**Tomorrow** (Mon 16.03)', '…and 2 more'],
            \array_slice($lines, 9),
        );
        self::assertSame('• IPA: overdue 8', $lines[8]);
    }

    public function testLongPlansFitInCharacterLimit(): void
    {
        $this->addPlans(str_repeat('n', 255), array_map(
            static fn (int $i): array => ['2026-03-16', $i.str_repeat('x', 220)],
            range(1, 9),
        ));

        $message = $this->sendReminder();

        self::assertLessThanOrEqual(4000, $this->textLength($message));
        $lines = $this->withoutButtonRows($message);
        $kept = \count($lines) - 2;
        self::assertGreaterThanOrEqual(7, $kept, 'As many Plans stay as fit.');
        self::assertSame(sprintf('…and %d more', 9 - $kept), $lines[$kept + 1]);
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function incompleteClickConfigurations(): iterable
    {
        yield 'no public key' => ['', self::DISCORD_OWNER_ID];
        yield 'no Owner ID' => [null, ''];
        yield 'key that is not a key' => ['bad-key', self::DISCORD_OWNER_ID];
    }

    #[DataProvider('incompleteClickConfigurations')]
    public function testWithoutPublicKeyOrOwnerIdBotSendsListWithoutButtons(?string $publicKey, string $ownerId): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);
        $this->withDiscordBot();
        $this->withDiscordClicks($publicKey, $ownerId);

        $this->console(['command' => 'app:reminders:send']);

        $message = $this->lastBotMessage();
        self::assertSame(['content'], array_keys($message));
        self::assertStringStartsWith("**Tomorrow** (Mon 16.03)\n• IPA: dry hopping → ", $message['content']);
    }

    public function testFallbackWebhookMessageStaysPlainTextWithoutButtons(): void
    {
        $ipa = $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);
        DiscordBotApi::respondWith(new MockResponse('', ['http_code' => 500]));

        $this->sendReminder();

        $requests = $this->webhookRequests();
        self::assertCount(1, $requests);
        $body = $requests[0]['options']['body'] ?? '';
        self::assertIsString($body);
        self::assertSame(
            ['content' => "**Tomorrow** (Mon 16.03)\n• IPA: dry hopping → http://batchbook.test".$ipa],
            json_decode($body, true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return list<array{string, string}>
     */
    private function numbered(string $date, string $note, int $count): array
    {
        return array_map(static fn (int $i): array => [$date, $note.' '.$i], range(1, $count));
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return list<string>
     */
    private function withoutButtonRows(array $message): array
    {
        return array_values(array_filter($this->linesWithoutLinks($message), static fn (string $line): bool => !str_starts_with($line, '[')));
    }

    /**
     * @param array<string, mixed> $message
     */
    private function componentCount(array $message): int
    {
        return \count($message['components']) + \count($this->buttons($message));
    }
}
