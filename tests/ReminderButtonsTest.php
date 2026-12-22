<?php

namespace App\Tests;

use App\Tests\Fake\DiscordBotApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Przyciski Zrobione i Anuluj w Przypomnieniu od bota: układ wiadomości (Components V2) wysłanej do udawanego Discorda.
 *
 * Dzień testów to niedziela 15.03.2026: „jutro” to pn 16.03, „za 3 dni” to śr 18.03.
 */
final class ReminderButtonsTest extends AppWebTestCase
{
    use BatchesWithEntries;
    use ReminderMessages;

    public function testPlansHaveTheirOwnButtonsAndLinksInSections(): void
    {
        $merlot = $this->addPlans('Merlot 2026', [['2026-03-08', 'zlać znad osadu'], ['2026-03-18', 'siarkować']]);
        $ipa = $this->addPlans('IPA', [['2026-03-16', 'chmielenie na zimno']]);

        $message = $this->sendReminder();

        self::assertArrayNotHasKey('content', $message, 'Discord odrzuca content razem z Components V2.');
        self::assertSame(32768, $message['flags'] ?? null, 'Flaga IS_COMPONENTS_V2.');
        self::assertSame([
            '**Zaległe**',
            '• Merlot 2026: zlać znad osadu → http://batchbook.test'.$merlot,
            '[Zrobione] [Anuluj]',
            '**Za 3 dni** (śr 18.03)',
            '• Merlot 2026: siarkować → http://batchbook.test'.$merlot,
            '[Zrobione] [Anuluj]',
            '**Jutro** (pn 16.03)',
            '• IPA: chmielenie na zimno → http://batchbook.test'.$ipa,
            '[Zrobione] [Anuluj]',
        ], $this->lines($message));
        $customIds = array_column($this->buttons($message), 'custom_id');
        self::assertCount(6, array_unique($customIds), 'Każdy przycisk ma własny identyfikator.');
        self::assertSame([], $this->webhookRequests());
        self::assertCount(1, DiscordBotApi::requests());
    }

    public function testTooManyPlansFitInComponentLimitAndFarthestSectionIsCutFirst(): void
    {
        $this->addPlans('IPA', [
            ...$this->numbered('2026-03-10', 'zaległy', 5),
            ...$this->numbered('2026-03-16', 'jutro', 5),
            ...$this->numbered('2026-03-18', 'za 3 dni', 5),
        ]);

        $message = $this->sendReminder();

        self::assertLessThanOrEqual(40, $this->componentCount($message));
        self::assertSame([
            '**Zaległe**',
            '• IPA: zaległy 1',
            '• IPA: zaległy 2',
            '• IPA: zaległy 3',
            '• IPA: zaległy 4',
            '• IPA: zaległy 5',
            '**Za 3 dni** (śr 18.03)',
            '…i 5 innych',
            '**Jutro** (pn 16.03)',
            '• IPA: jutro 1',
            '• IPA: jutro 2',
            '• IPA: jutro 3',
            '…i 2 innych',
        ], $this->withoutButtonRows($message));
        self::assertCount(16, $this->buttons($message));
    }

    public function testOverduePlansAreCutLastWhenTheyAloneExceedComponentLimit(): void
    {
        $this->addPlans('IPA', [
            ...$this->numbered('2026-03-10', 'zaległy', 12),
            ...$this->numbered('2026-03-16', 'jutro', 2),
            ...$this->numbered('2026-03-18', 'za 3 dni', 2),
        ]);

        $message = $this->sendReminder();

        self::assertLessThanOrEqual(40, $this->componentCount($message));
        $lines = $this->withoutButtonRows($message);
        self::assertSame(
            ['…i 4 innych', '**Za 3 dni** (śr 18.03)', '…i 2 innych', '**Jutro** (pn 16.03)', '…i 2 innych'],
            \array_slice($lines, 9),
        );
        self::assertSame('• IPA: zaległy 8', $lines[8]);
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
        self::assertGreaterThanOrEqual(7, $kept, 'Zostaje tyle Planów, ile się mieści.');
        self::assertSame(sprintf('…i %d innych', 9 - $kept), $lines[$kept + 1]);
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function incompleteClickConfigurations(): iterable
    {
        yield 'brak klucza publicznego' => ['', self::DISCORD_OWNER_ID];
        yield 'brak ID Właściciela' => [null, ''];
        yield 'klucz, który nie jest kluczem' => ['zly-klucz', self::DISCORD_OWNER_ID];
    }

    #[DataProvider('incompleteClickConfigurations')]
    public function testWithoutPublicKeyOrOwnerIdBotSendsListWithoutButtons(?string $publicKey, string $ownerId): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie na zimno']]);
        $this->withDiscordBot();
        $this->withDiscordClicks($publicKey, $ownerId);

        $this->console(['command' => 'app:reminders:send']);

        $message = $this->lastBotMessage();
        self::assertSame(['content'], array_keys($message));
        self::assertStringStartsWith("**Jutro** (pn 16.03)\n• IPA: chmielenie na zimno → ", $message['content']);
    }

    public function testFallbackWebhookMessageStaysPlainTextWithoutButtons(): void
    {
        $ipa = $this->addPlans('IPA', [['2026-03-16', 'chmielenie na zimno']]);
        DiscordBotApi::respondWith(new MockResponse('', ['http_code' => 500]));

        $this->sendReminder();

        $requests = $this->webhookRequests();
        self::assertCount(1, $requests);
        $body = $requests[0]['options']['body'] ?? '';
        self::assertIsString($body);
        self::assertSame(
            ['content' => "**Jutro** (pn 16.03)\n• IPA: chmielenie na zimno → http://batchbook.test".$ipa],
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
