<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Clicks on Reminder buttons: Discord delivers them in a signed HTTP request (ADR 0004), and the effect is visible
 * in the batch's journal. The requests have the shape from Discord's documentation (Receiving and Responding to Interactions).
 */
final class DiscordClicksTest extends AppWebTestCase
{
    use BatchesWithEntries;
    use EntryEditing;
    use ReminderMessages;

    private const PATH = '/discord/clicks';
    private const LEGACY_PATH = '/discord/klikniecia';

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
     * The Polish address may still be registered in the Discord Developer Portal.
     */
    public function testSignedPingToOldAddressStillGetsPong(): void
    {
        $this->withDiscordClicks();
        $this->logOut();

        $response = $this->sendSigned(['type' => self::PING], self::LEGACY_PATH);

        self::assertSame(['type' => self::PONG], $response);
    }

    /**
     * @return iterable<string, array{callable(string, string): array<string, string>}> body and timestamp => headers
     */
    public static function invalidSignatures(): iterable
    {
        $signature = static fn (string $signed): string => bin2hex(sodium_crypto_sign_detached($signed, sodium_crypto_sign_secretkey(self::discordKeyPair())));

        yield 'no signature' => [static fn (): array => []];
        yield 'no timestamp' => [static fn (string $body): array => ['HTTP_X_SIGNATURE_ED25519' => $signature($body)]];
        yield 'signature of a different body' => [static fn (string $body, string $timestamp): array => [
            'HTTP_X_SIGNATURE_ED25519' => $signature($timestamp.$body.' '),
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp,
        ]];
        yield 'different timestamp' => [static fn (string $body, string $timestamp): array => [
            'HTTP_X_SIGNATURE_ED25519' => $signature($timestamp.$body),
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp.'1',
        ]];
        yield 'signature that is not a signature' => [static fn (string $body, string $timestamp): array => [
            'HTTP_X_SIGNATURE_ED25519' => 'bad-signature',
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp,
        ]];
    }

    /**
     * @param callable(string, string): array<string, string> $headers
     */
    #[DataProvider('invalidSignatures')]
    public function testRequestWithBadOrMissingSignatureGets401AndChangesNothing(callable $headers): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);
        $message = $this->sendReminder();
        $body = json_encode($this->confirmation($message, $this->customId($message, 'dry hopping', 'Done')), \JSON_THROW_ON_ERROR);

        $this->client->request('POST', self::PATH, server: $headers($body, '1773572400') + ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(401);
        $this->assertStillPlan('IPA', 'dry hopping', '16.03.2026');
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
        yield 'Done' => ['Done', 'Mark as done?'];
        yield 'Cancel' => ['Cancel', 'Cancel the plan?'];
    }

    #[DataProvider('modalTitles')]
    public function testButtonOpensModalWithBatchAndNoteAndChangesNothing(string $label, string $title): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping'], ['2026-03-18', 'bottling']]);
        $message = $this->sendReminder();

        $response = $this->sendSigned($this->buttonClick($message, $this->customId($message, 'dry hopping', $label)));

        self::assertSame(self::MODAL, $response['type']);
        self::assertSame($title, $response['data']['title']);
        self::assertNotEmpty($response['data']['custom_id']);
        self::assertSame([['type' => self::TEXT_DISPLAY, 'content' => "**IPA**\ndry hopping"]], $response['data']['components']);
        $this->assertStillPlan('IPA', 'dry hopping', '16.03.2026');
    }

    public function testConfirmedDoneSetsStatusAndTodayInPoland(): void
    {
        $this->addPlans('IPA', [['2026-03-08', 'dry hopping']]);
        $message = $this->sendReminder();
        $this->logOut();
        // In UTC it is still 16.03.
        $this->setNow('2026-03-17 00:30');

        $message = $this->clickAndConfirm($message, 'dry hopping', 'Done');

        self::assertSame(['**Overdue**', '• ~~IPA: dry hopping~~ ✅ Done 17.03'], $this->linesWithoutLinks($message));
        $entry = $this->journalEntry('IPA', 'dry hopping');
        self::assertNull($entry->attr('data-entry-plan'));
        self::assertCount(0, $entry->filter('[data-entry-cancelled]'));
        self::assertSame('17.03.2026', trim($entry->filter('[data-entry-occurred-at]')->text()));
    }

    /**
     * @return iterable<string, array{string, string}> note starting with "dry hopping" => how it is written inside the strikethrough
     */
    public static function notesWithMarkdown(): iterable
    {
        yield 'tilde' => ['dry hopping ~~20 g', 'dry hopping \~\~20 g'];
        yield 'backslash at the end' => ['dry hopping\\', 'dry hopping\\\\'];
        yield 'backslash before a tilde' => ['dry hopping \~ 20 g', 'dry hopping \\\\\~ 20 g'];
        yield 'shortening between a backslash and a tilde' => [
            'dry hopping'.str_repeat('x', 187).'\~~~',
            'dry hopping'.str_repeat('x', 187).'\\\\…',
        ];
    }

    #[DataProvider('notesWithMarkdown')]
    public function testMarkdownInNoteDoesNotBreakStrikethrough(string $note, string $struckThrough): void
    {
        $this->addPlans('IPA', [['2026-03-16', $note]]);

        $message = $this->clickAndConfirm($this->sendReminder(), 'dry hopping', 'Cancel');

        self::assertSame(sprintf('• ~~IPA: %s~~ ❌ Cancelled', $struckThrough), $this->linesWithoutLinks($message)[1]);
    }

    public function testConfirmedCancelSetsOnlyStatus(): void
    {
        $this->addPlans('IPA', [['2026-03-08', 'dry hopping']]);
        $message = $this->sendReminder();
        $this->logOut();

        $message = $this->clickAndConfirm($message, 'dry hopping', 'Cancel');

        self::assertSame(['**Overdue**', '• ~~IPA: dry hopping~~ ❌ Cancelled'], $this->linesWithoutLinks($message));
        $entry = $this->journalEntry('IPA', 'dry hopping');
        self::assertCount(1, $entry->filter('[data-entry-cancelled]'));
        self::assertSame('08.03.2026', trim($entry->filter('[data-entry-occurred-at]')->text()));
    }

    public function testOtherDiscordAccountGetsRefusalVisibleOnlyToItself(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);
        $message = $this->sendReminder();
        $customId = $this->customId($message, 'dry hopping', 'Done');

        foreach ([$this->buttonClick($message, $customId, '999'), $this->confirmation($message, $customId, '999')] as $interaction) {
            $response = $this->sendSigned($interaction);

            self::assertSame(self::CHANNEL_MESSAGE, $response['type']);
            self::assertSame(self::EPHEMERAL, $response['data']['flags']);
            self::assertSame('Only the Owner can mark Plans.', $response['data']['content']);
            $this->assertStillPlan('IPA', 'dry hopping', '16.03.2026');
        }
    }

    public function testWithoutOwnerIdNobodyIsOwner(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);
        $message = $this->sendReminder();
        $this->withDiscordClicks(ownerId: '');

        $response = $this->sendSigned($this->confirmation($message, $this->customId($message, 'dry hopping', 'Done'), ''));

        self::assertSame(self::CHANNEL_MESSAGE, $response['type']);
        $this->assertStillPlan('IPA', 'dry hopping', '16.03.2026');
    }

    public function testAfterActionAllItemsShowCurrentStateAndRemainingPlansHaveButtons(): void
    {
        $this->addPlans('IPA', [
            ['2026-03-08', 'overdue'],
            ['2026-03-16', 'dry hopping'],
            ['2026-03-16', 'to cancel'],
            ['2026-03-16', 'to correct'],
            ['2026-03-18', 'bottling'],
        ]);
        $message = $this->sendReminder();
        $this->openBatch('IPA');
        $this->editEntry('to cancel', ['entry_edit[status]' => 'cancelled']);
        $this->editEntry('to correct', ['entry_edit[note]' => 'corrected']);

        $message = $this->clickAndConfirm($message, 'dry hopping', 'Done');

        self::assertSame(32768, $message['flags']);
        self::assertSame([
            '**Overdue**',
            '• IPA: overdue',
            '[Done] [Cancel]',
            '**In 3 days** (Wed 18.03)',
            '• IPA: bottling',
            '[Done] [Cancel]',
            '**Tomorrow** (Mon 16.03)',
            '• ~~IPA: dry hopping~~ ✅ Done 15.03',
            '• ~~IPA: to cancel~~ ❌ Cancelled',
            '• IPA: corrected',
            '[Done] [Cancel]',
        ], $this->linesWithoutLinks($message));
    }

    public function testAfterTwoActionsBothClosedItemsAreVisibleAndReopenedPlanGetsButtonsBack(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'first'], ['2026-03-16', 'second'], ['2026-03-16', 'third']]);
        $message = $this->sendReminder();

        $message = $this->clickAndConfirm($message, 'first', 'Done');
        $message = $this->clickAndConfirm($message, 'second', 'Cancel');

        self::assertSame([
            '**Tomorrow** (Mon 16.03)',
            '• ~~IPA: first~~ ✅ Done 15.03',
            '• ~~IPA: second~~ ❌ Cancelled',
            '• IPA: third',
            '[Done] [Cancel]',
        ], $this->linesWithoutLinks($message));

        $this->openBatch('IPA');
        $this->editEntry('second', ['entry_edit[status]' => 'planned']);
        $message = $this->clickAndConfirm($message, 'third', 'Done');

        self::assertSame([
            '**Tomorrow** (Mon 16.03)',
            '• ~~IPA: first~~ ✅ Done 15.03',
            '• IPA: second',
            '[Done] [Cancel]',
            '• ~~IPA: third~~ ✅ Done 15.03',
        ], $this->linesWithoutLinks($message));
    }

    public function testActionOnAlreadyClosedEntryChangesNothingAndShowsItsState(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping'], ['2026-03-18', 'bottling']]);
        $sent = $this->sendReminder();
        $this->clickAndConfirm($sent, 'dry hopping', 'Done');
        $this->clickAndConfirm($sent, 'bottling', 'Cancel');
        $this->setNow('2026-03-17 09:00');
        $expected = [
            '**In 3 days** (Wed 18.03)',
            '• ~~IPA: bottling~~ ❌ Cancelled',
            '**Tomorrow** (Mon 16.03)',
            '• ~~IPA: dry hopping~~ ✅ Done 15.03',
        ];

        foreach (['dry hopping' => 'Cancel', 'bottling' => 'Done'] as $note => $label) {
            $customId = $this->customId($sent, $note, $label);
            foreach ([$this->buttonClick($sent, $customId), $this->confirmation($sent, $customId)] as $interaction) {
                self::assertSame($expected, $this->linesWithoutLinks($this->updated($sent, $this->sendSigned($interaction))));
            }
        }

        self::assertSame([['18.03.2026', 'bottling'], ['15.03.2026', 'dry hopping']], $this->journal($this->openBatch('IPA')));
        self::assertCount(1, $this->journalEntry('IPA', 'bottling')->filter('[data-entry-cancelled]'));
        self::assertCount(0, $this->journalEntry('IPA', 'dry hopping')->filter('[data-entry-cancelled]'));
    }

    public function testDeletedEntryAndEntryOfDeletedBatchAreShownAsDeleted(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'deleted entry'], ['2026-03-16', 'stays']]);
        $this->addPlans('Merlot', [['2026-03-16', 'entry of deleted batch']]);
        $message = $this->sendReminder();
        $this->openBatch('IPA');
        $this->deleteEntry('deleted entry');
        $this->deleteBatch('Merlot');
        $expected = [
            '**Tomorrow** (Mon 16.03)',
            '• ~~IPA: deleted entry~~ Deleted',
            '• IPA: stays',
            '[Done] [Cancel]',
            '• ~~Merlot: entry of deleted batch~~ Deleted',
        ];

        foreach (['deleted entry', 'entry of deleted batch'] as $note) {
            $customId = $this->customId($message, $note, 'Done');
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
        self::assertGreaterThan(3900, $this->textLength($message), 'The message is close to the limit, so the state labels will exceed it.');

        foreach (range(1, 8) as $i) {
            $message = $this->clickAndConfirm($message, $i.'x', 'Cancel');
        }

        self::assertLessThanOrEqual(4000, $this->textLength($message));
        self::assertCount(9, $this->lines($message));
        self::assertCount(8, preg_grep('/^• ~~n+.*…~~ ❌ Cancelled → \S+$/u', $this->lines($message)) ?: []);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unknownInteractions(): iterable
    {
        yield 'command' => [['type' => 2]];
        yield 'button of another application' => [['data' => ['custom_id' => 'other:done:1']]];
        yield 'unknown action' => [['data' => ['custom_id' => 'plan:delete:1']]];
        yield 'no message' => [['message' => null]];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('unknownInteractions')]
    public function testSignedButUnknownInteractionIsRejectedAndChangesNothing(array $changes): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);
        $message = $this->sendReminder();

        $this->requestSigned($changes + $this->confirmation($message, $this->customId($message, 'dry hopping', 'Done')));

        self::assertResponseStatusCodeSame(400);
        $this->assertStillPlan('IPA', 'dry hopping', '16.03.2026');
        self::assertSame('unknown', $this->clickLog()[0]['context']['reason'] ?? null);
    }

    public function testAcceptedAndRejectedClicksAreLoggedWithoutSecrets(): void
    {
        $this->addPlans('IPA', [['2026-03-16', 'dry hopping']]);
        $message = $this->sendReminder();
        $customId = $this->customId($message, 'dry hopping', 'Done');

        $this->clickAndConfirm($message, 'dry hopping', 'Done');
        $this->sendSigned($this->confirmation($message, $customId));
        $this->sendSigned($this->buttonClick($message, $customId, '999'));
        $this->client->request('POST', self::PATH, server: ['HTTP_X_SIGNATURE_ED25519' => 'bad-signature'], content: '{}');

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
        foreach ([self::BOT_TOKEN, 'click-secret', 'bad-signature'] as $secret) {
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
            static fn (array $entry): bool => 'discord' === $entry['channel'] && str_contains($entry['message'], 'a click from Discord'),
        ));
    }

    private function assertStillPlan(string $batch, string $note, string $date): void
    {
        $entry = $this->journalEntry($batch, $note);
        self::assertNotNull($entry->attr('data-entry-plan'), 'The entry stays a Plan.');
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
        self::fail(sprintf('No "%s" button under "%s".', $label, $note));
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
     * @return array<string, mixed> the updated message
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
            'token' => 'click-secret',
            'member' => ['user' => ['id' => $userId, 'username' => 'someone']],
            'message' => ['id' => '300'] + $message,
            'data' => $data,
        ];
    }

    /**
     * @param array<string, mixed> $interaction
     *
     * @return array<string, mixed>
     */
    private function sendSigned(array $interaction, string $path = self::PATH): array
    {
        $this->requestSigned($interaction, $path);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $response = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($response);

        return $response;
    }

    /**
     * @param array<string, mixed> $interaction
     */
    private function requestSigned(array $interaction, string $path = self::PATH): void
    {
        $body = json_encode($interaction, \JSON_THROW_ON_ERROR);
        $timestamp = '1773572400';
        $this->client->request('POST', $path, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => bin2hex(sodium_crypto_sign_detached($timestamp.$body, sodium_crypto_sign_secretkey(self::discordKeyPair()))),
            'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp,
        ], content: $body);
    }
}
