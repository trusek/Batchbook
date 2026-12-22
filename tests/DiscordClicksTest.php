<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Kliknięcia przycisków Przypomnienia: Discord dostarcza je podpisanym żądaniem HTTP (ADR 0004), a skutek widać
 * w dzienniku nastawu. Żądania mają kształt z dokumentacji Discorda (Receiving and Responding to Interactions).
 */
final class DiscordClicksTest extends AppWebTestCase
{
    use BatchesWithEntries;
    use EntryEditing;
    use ReminderMessages;

    private const PATH = '/discord/klikniecia';

    private const PING = 1;
    private const BUTTON_CLICK = 3;
    private const MODAL_SUBMIT = 5;

    private const PONG = 1;
    private const CHANNEL_MESSAGE = 4;
    private const UPDATE_MESSAGE = 7;
    private const MODAL = 9;

    private const EPHEMERAL = 64;

    public function testSignedPingGetsPongWithoutLogin(): void
    {
        $this->withDiscordClicks();
        $this->logOut();

        $response = $this->sendSigned(['type' => self::PING]);

        self::assertSame(['type' => self::PONG], $response);
    }

    /**
     * @return iterable<string, array{callable(string, string): array<string, string>}> treść i znacznik czasu => nagłówki
     */
    public static function invalidSignatures(): iterable
    {
        $signature = static fn (string $signed): string => bin2hex(sodium_crypto_sign_detached($signed, sodium_crypto_sign_secretkey(self::discordKeyPair())));

        yield 'bez podpisu' => [static fn (): array => []];
        yield 'bez znacznika czasu' => [static fn (string $body): array => ['HTTP_X_SIGNATURE_ED25519' => $signature($body)]];
        yield 'podpis innej treści' => [static fn (string $body, string $timestamp): array => [
            'HTTP_X_SIGNATURE_ED25519' => $signature($timestamp.$body.' '),
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp,
        ]];
        yield 'inny znacznik czasu' => [static fn (string $body, string $timestamp): array => [
            'HTTP_X_SIGNATURE_ED25519' => $signature($timestamp.$body),
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp.'1',
        ]];
        yield 'podpis, który nie jest podpisem' => [static fn (string $body, string $timestamp): array => [
            'HTTP_X_SIGNATURE_ED25519' => 'zly-podpis',
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp,
        ]];
    }

    /**
     * @param callable(string, string): array<string, string> $headers
     */
    #[DataProvider('invalidSignatures')]
    public function testRequestWithBadOrMissingSignatureGets401AndChangesNothing(callable $headers): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie']]);
        $message = $this->sendReminder();
        $body = json_encode($this->confirmation($message, $this->customId($message, 'chmielenie', 'Zrobione')), \JSON_THROW_ON_ERROR);

        $this->client->request('POST', self::PATH, server: $headers($body, '1773572400') + ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(401);
        $this->assertStillPlan('IPA', 'chmielenie', '16.03.2026');
    }

    public function testWithoutPublicKeyEveryRequestGets401(): void
    {
        $this->withDiscordClicks(publicKey: '');

        $this->requestSigned(['type' => self::PING]);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function modalTitles(): iterable
    {
        yield 'Zrobione' => ['Zrobione', 'Oznaczyć jako zrobione?'];
        yield 'Anuluj' => ['Anuluj', 'Anulować plan?'];
    }

    #[DataProvider('modalTitles')]
    public function testButtonOpensModalWithBatchAndNoteAndChangesNothing(string $label, string $title): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie'], ['2026-03-18', 'butelkowanie']]);
        $message = $this->sendReminder();

        $response = $this->sendSigned($this->buttonClick($message, $this->customId($message, 'chmielenie', $label)));

        self::assertSame(self::MODAL, $response['type']);
        self::assertSame($title, $response['data']['title']);
        self::assertNotEmpty($response['data']['custom_id']);
        self::assertSame([['type' => self::TEXT_DISPLAY, 'content' => "**IPA**\nchmielenie"]], $response['data']['components']);
        $this->assertStillPlan('IPA', 'chmielenie', '16.03.2026');
    }

    public function testConfirmedDoneSetsStatusAndTodayInPoland(): void
    {
        $this->addPlans('IPA', [['2026-03-08', 'chmielenie']]);
        $message = $this->sendReminder();
        $this->logOut();
        // W UTC jest jeszcze 16.03.
        $this->setNow('2026-03-17 00:30');

        $message = $this->clickAndConfirm($message, 'chmielenie', 'Zrobione');

        self::assertSame(['**Zaległe**', '• ~~IPA: chmielenie~~ ✅ Zrobione 17.03'], $this->linesWithoutLinks($message));
        $entry = $this->journalEntry('IPA', 'chmielenie');
        self::assertNull($entry->attr('data-entry-plan'));
        self::assertCount(0, $entry->filter('[data-entry-cancelled]'));
        self::assertSame('17.03.2026', trim($entry->filter('[data-entry-occurred-at]')->text()));
    }

    /**
     * @return iterable<string, array{string, string}> notatka zaczynająca się od „chmielenie” => jej zapis w przekreśleniu
     */
    public static function notesWithMarkdown(): iterable
    {
        yield 'tylda' => ['chmielenie ~~20 g', 'chmielenie \~\~20 g'];
        yield 'ukośnik na końcu' => ['chmielenie\\', 'chmielenie\\\\'];
        yield 'ukośnik przed tyldą' => ['chmielenie \~ 20 g', 'chmielenie \\\\\~ 20 g'];
        yield 'skrócenie między ukośnikiem a tyldą' => [
            'chmielenie'.str_repeat('x', 188).'\~~~',
            'chmielenie'.str_repeat('x', 188).'\\\\…',
        ];
    }

    #[DataProvider('notesWithMarkdown')]
    public function testMarkdownInNoteDoesNotBreakStrikethrough(string $note, string $struckThrough): void
    {
        $this->addPlans('IPA', [['2026-03-16', $note]]);

        $message = $this->clickAndConfirm($this->sendReminder(), 'chmielenie', 'Anuluj');

        self::assertSame(sprintf('• ~~IPA: %s~~ ❌ Anulowane', $struckThrough), $this->linesWithoutLinks($message)[1]);
    }

    public function testConfirmedCancelSetsOnlyStatus(): void
    {
        $this->addPlans('IPA', [['2026-03-08', 'chmielenie']]);
        $message = $this->sendReminder();
        $this->logOut();

        $message = $this->clickAndConfirm($message, 'chmielenie', 'Anuluj');

        self::assertSame(['**Zaległe**', '• ~~IPA: chmielenie~~ ❌ Anulowane'], $this->linesWithoutLinks($message));
        $entry = $this->journalEntry('IPA', 'chmielenie');
        self::assertCount(1, $entry->filter('[data-entry-cancelled]'));
        self::assertSame('08.03.2026', trim($entry->filter('[data-entry-occurred-at]')->text()));
    }

    public function testOtherDiscordAccountGetsRefusalVisibleOnlyToItself(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie']]);
        $message = $this->sendReminder();
        $customId = $this->customId($message, 'chmielenie', 'Zrobione');

        foreach ([$this->buttonClick($message, $customId, '999'), $this->confirmation($message, $customId, '999')] as $interaction) {
            $response = $this->sendSigned($interaction);

            self::assertSame(self::CHANNEL_MESSAGE, $response['type']);
            self::assertSame(self::EPHEMERAL, $response['data']['flags']);
            self::assertSame('Tylko Właściciel może oznaczać Plany.', $response['data']['content']);
            $this->assertStillPlan('IPA', 'chmielenie', '16.03.2026');
        }
    }

    public function testWithoutOwnerIdNobodyIsOwner(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie']]);
        $message = $this->sendReminder();
        $this->withDiscordClicks(ownerId: '');

        $response = $this->sendSigned($this->confirmation($message, $this->customId($message, 'chmielenie', 'Zrobione'), ''));

        self::assertSame(self::CHANNEL_MESSAGE, $response['type']);
        $this->assertStillPlan('IPA', 'chmielenie', '16.03.2026');
    }

    public function testAfterActionAllItemsShowCurrentStateAndRemainingPlansHaveButtons(): void
    {
        $this->addPlans('IPA', [
            ['2026-03-08', 'zaległy'],
            ['2026-03-16', 'chmielenie'],
            ['2026-03-16', 'do anulowania'],
            ['2026-03-16', 'do poprawki'],
            ['2026-03-18', 'butelkowanie'],
        ]);
        $message = $this->sendReminder();
        $this->openBatch('IPA');
        $this->editEntry('do anulowania', ['entry_edit[status]' => 'cancelled']);
        $this->editEntry('do poprawki', ['entry_edit[note]' => 'poprawiony']);

        $message = $this->clickAndConfirm($message, 'chmielenie', 'Zrobione');

        self::assertSame(32768, $message['flags']);
        self::assertSame([
            '**Zaległe**',
            '• IPA: zaległy',
            '[Zrobione] [Anuluj]',
            '**Za 3 dni** (śr 18.03)',
            '• IPA: butelkowanie',
            '[Zrobione] [Anuluj]',
            '**Jutro** (pn 16.03)',
            '• ~~IPA: chmielenie~~ ✅ Zrobione 15.03',
            '• ~~IPA: do anulowania~~ ❌ Anulowane',
            '• IPA: poprawiony',
            '[Zrobione] [Anuluj]',
        ], $this->linesWithoutLinks($message));
    }

    public function testAfterTwoActionsBothClosedItemsAreVisibleAndReopenedPlanGetsButtonsBack(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'pierwszy'], ['2026-03-16', 'drugi'], ['2026-03-16', 'trzeci']]);
        $message = $this->sendReminder();

        $message = $this->clickAndConfirm($message, 'pierwszy', 'Zrobione');
        $message = $this->clickAndConfirm($message, 'drugi', 'Anuluj');

        self::assertSame([
            '**Jutro** (pn 16.03)',
            '• ~~IPA: pierwszy~~ ✅ Zrobione 15.03',
            '• ~~IPA: drugi~~ ❌ Anulowane',
            '• IPA: trzeci',
            '[Zrobione] [Anuluj]',
        ], $this->linesWithoutLinks($message));

        $this->openBatch('IPA');
        $this->editEntry('drugi', ['entry_edit[status]' => 'planned']);
        $message = $this->clickAndConfirm($message, 'trzeci', 'Zrobione');

        self::assertSame([
            '**Jutro** (pn 16.03)',
            '• ~~IPA: pierwszy~~ ✅ Zrobione 15.03',
            '• IPA: drugi',
            '[Zrobione] [Anuluj]',
            '• ~~IPA: trzeci~~ ✅ Zrobione 15.03',
        ], $this->linesWithoutLinks($message));
    }

    public function testActionOnAlreadyClosedEntryChangesNothingAndShowsItsState(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie'], ['2026-03-18', 'butelkowanie']]);
        $sent = $this->sendReminder();
        $this->clickAndConfirm($sent, 'chmielenie', 'Zrobione');
        $this->clickAndConfirm($sent, 'butelkowanie', 'Anuluj');
        $this->setNow('2026-03-17 09:00');
        $expected = [
            '**Za 3 dni** (śr 18.03)',
            '• ~~IPA: butelkowanie~~ ❌ Anulowane',
            '**Jutro** (pn 16.03)',
            '• ~~IPA: chmielenie~~ ✅ Zrobione 15.03',
        ];

        foreach (['chmielenie' => 'Anuluj', 'butelkowanie' => 'Zrobione'] as $note => $label) {
            $customId = $this->customId($sent, $note, $label);
            foreach ([$this->buttonClick($sent, $customId), $this->confirmation($sent, $customId)] as $interaction) {
                self::assertSame($expected, $this->linesWithoutLinks($this->updated($sent, $this->sendSigned($interaction))));
            }
        }

        self::assertSame([['18.03.2026', 'butelkowanie'], ['15.03.2026', 'chmielenie']], $this->journal($this->openBatch('IPA')));
        self::assertCount(1, $this->journalEntry('IPA', 'butelkowanie')->filter('[data-entry-cancelled]'));
        self::assertCount(0, $this->journalEntry('IPA', 'chmielenie')->filter('[data-entry-cancelled]'));
    }

    public function testDeletedEntryAndEntryOfDeletedBatchAreShownAsDeleted(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'usunięty wpis'], ['2026-03-16', 'zostaje']]);
        $this->addPlans('Merlot', [['2026-03-16', 'wpis usuniętego nastawu']]);
        $message = $this->sendReminder();
        $this->openBatch('IPA');
        $this->deleteEntry('usunięty wpis');
        $this->deleteBatch('Merlot');
        $expected = [
            '**Jutro** (pn 16.03)',
            '• ~~IPA: usunięty wpis~~ Usunięty',
            '• IPA: zostaje',
            '[Zrobione] [Anuluj]',
            '• ~~Merlot: wpis usuniętego nastawu~~ Usunięty',
        ];

        foreach (['usunięty wpis', 'wpis usuniętego nastawu'] as $note) {
            $customId = $this->customId($message, $note, 'Zrobione');
            foreach ([$this->buttonClick($message, $customId), $this->confirmation($message, $customId)] as $interaction) {
                self::assertSame($expected, $this->linesWithoutLinks($this->updated($message, $this->sendSigned($interaction))));
            }
        }

        self::assertCount(1, $this->journal($this->openBatch('IPA')));
    }

    public function testUpdatedMessageStaysWithinCharacterLimit(): void
    {
        $this->addPlans(str_repeat('n', 255), array_map(
            static fn (int $i): array => ['2026-03-16', $i.str_repeat('x', 199)],
            range(1, 8),
        ));
        $message = $this->sendReminder();
        self::assertGreaterThan(3900, $this->textLength($message), 'Wiadomość jest blisko limitu, więc dopiski go przekroczą.');

        foreach (range(1, 8) as $i) {
            $message = $this->clickAndConfirm($message, $i.'x', 'Anuluj');
        }

        self::assertLessThanOrEqual(4000, $this->textLength($message));
        self::assertCount(9, $this->lines($message));
        self::assertCount(8, preg_grep('/^• ~~n+.*…~~ ❌ Anulowane → \S+$/u', $this->lines($message)) ?: []);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unknownInteractions(): iterable
    {
        yield 'komenda' => [['type' => 2]];
        yield 'cudzy przycisk' => [['data' => ['custom_id' => 'inny:done:1']]];
        yield 'nieznana akcja' => [['data' => ['custom_id' => 'plan:usun:1']]];
        yield 'bez wiadomości' => [['message' => null]];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('unknownInteractions')]
    public function testSignedButUnknownInteractionIsRejectedAndChangesNothing(array $changes): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie']]);
        $message = $this->sendReminder();

        $this->requestSigned($changes + $this->confirmation($message, $this->customId($message, 'chmielenie', 'Zrobione')));

        self::assertResponseStatusCodeSame(400);
        $this->assertStillPlan('IPA', 'chmielenie', '16.03.2026');
        self::assertSame('unknown', $this->clickLog()[0]['context']['reason'] ?? null);
    }

    public function testAcceptedAndRejectedClicksAreLoggedWithoutSecrets(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'chmielenie']]);
        $message = $this->sendReminder();
        $customId = $this->customId($message, 'chmielenie', 'Zrobione');

        $this->clickAndConfirm($message, 'chmielenie', 'Zrobione');
        $this->sendSigned($this->confirmation($message, $customId));
        $this->sendSigned($this->buttonClick($message, $customId, '999'));
        $this->client->request('POST', self::PATH, server: ['HTTP_X_SIGNATURE_ED25519' => 'zly-podpis'], content: '{}');

        $log = $this->clickLog();
        $entryId = $log[0]['context']['entry'] ?? null;
        self::assertIsInt($entryId);
        self::assertSame([
            ['INFO', ['step' => 'button', 'action' => 'done', 'entry' => $entryId, 'outcome' => 'asked']],
            ['INFO', ['step' => 'confirmation', 'action' => 'done', 'entry' => $entryId, 'outcome' => 'changed']],
            ['INFO', ['step' => 'confirmation', 'action' => 'done', 'entry' => $entryId, 'outcome' => 'unchanged']],
            ['WARNING', ['reason' => 'not_owner', 'user' => '999']],
            ['WARNING', ['reason' => 'signature']],
        ], array_map(static fn (array $entry): array => [$entry['level_name'], $entry['context']], $log));
        foreach ([self::BOT_TOKEN, 'sekret-klikniecia', 'zly-podpis'] as $secret) {
            self::assertStringNotContainsString($secret, $this->logContents());
        }
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>, extra: array<string, mixed>, level: int, level_name: string, channel: string, datetime: string}>
     */
    private function clickLog(): array
    {
        return array_values(array_filter(
            $this->logEntries(),
            static fn (array $entry): bool => 'discord' === $entry['channel'] && str_contains($entry['message'], 'kliknięcie'),
        ));
    }

    private function assertStillPlan(string $batch, string $note, string $date): void
    {
        $entry = $this->journalEntry($batch, $note);
        self::assertNotNull($entry->attr('data-entry-plan'), 'Wpis zostaje Planem.');
        self::assertSame($date, trim($entry->filter('[data-entry-occurred-at]')->text()));
    }

    private function journalEntry(string $batch, string $note): Crawler
    {
        return $this->entryWithNote($this->openBatch($batch), $note);
    }

    /**
     * @param array<string, mixed> $message
     */
    private function customId(array $message, string $note, string $label): string
    {
        foreach ($message['components'] as $i => $component) {
            if (str_contains($component['content'] ?? '', ': '.$note)) {
                foreach ($message['components'][$i + 1]['components'] ?? [] as $button) {
                    if ($button['label'] === $label) {
                        return $button['custom_id'];
                    }
                }
            }
        }
        self::fail(sprintf('Brak przycisku „%s” pod „%s”.', $label, $note));
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    private function buttonClick(array $message, string $customId, string $userId = self::DISCORD_OWNER_ID): array
    {
        return $this->interaction(self::BUTTON_CLICK, $message, $userId, ['custom_id' => $customId, 'component_type' => self::BUTTON]);
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed> wiadomość po aktualizacji
     */
    private function clickAndConfirm(array $message, string $note, string $label): array
    {
        $modal = $this->sendSigned($this->buttonClick($message, $this->customId($message, $note, $label)));
        self::assertSame(self::MODAL, $modal['type']);

        return $this->updated($message, $this->sendSigned($this->confirmation($message, $modal['data']['custom_id'])));
    }

    /**
     * @param array<string, mixed> $message
     * @param array<string, mixed> $response
     *
     * @return array<string, mixed>
     */
    private function updated(array $message, array $response): array
    {
        self::assertSame(self::UPDATE_MESSAGE, $response['type']);

        return $this->withComponentIds(['components' => $response['data']['components']] + $message);
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    private function confirmation(array $message, string $customId, string $userId = self::DISCORD_OWNER_ID): array
    {
        return $this->interaction(self::MODAL_SUBMIT, $message, $userId, ['custom_id' => $customId, 'components' => [['type' => self::TEXT_DISPLAY, 'id' => 1]]]);
    }

    /**
     * @param array<string, mixed> $message
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function interaction(int $type, array $message, string $userId, array $data): array
    {
        return [
            'type' => $type,
            'token' => 'sekret-klikniecia',
            'member' => ['user' => ['id' => $userId, 'username' => 'ktos']],
            'message' => ['id' => '300'] + $message,
            'data' => $data,
        ];
    }

    /**
     * @param array<string, mixed> $interaction
     *
     * @return array<string, mixed>
     */
    private function sendSigned(array $interaction): array
    {
        $this->requestSigned($interaction);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $response = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($response);

        return $response;
    }

    /**
     * @param array<string, mixed> $interaction
     */
    private function requestSigned(array $interaction): void
    {
        $body = json_encode($interaction, \JSON_THROW_ON_ERROR);
        $timestamp = '1773572400';
        $this->client->request('POST', self::PATH, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => bin2hex(sodium_crypto_sign_detached($timestamp.$body, sodium_crypto_sign_secretkey(self::discordKeyPair()))),
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp,
        ], content: $body);
    }
}
