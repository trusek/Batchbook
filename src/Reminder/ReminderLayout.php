<?php

namespace App\Reminder;

use App\Entity\Entry;
use App\Repository\EntryRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The application does not store sent messages, so the message itself carries the IDs of its entries: the id of a
 * text component is ENTRY_ID_OFFSET + entry ID. It also stays on an item without buttons, and Discord sends it
 * back with every click.
 */
final class ReminderLayout
{
    /** Separates entries from other components. Sent messages work indefinitely, so it must not change. */
    private const ENTRY_ID_OFFSET = 1000;

    private const ACTION_ROW = 1;
    private const BUTTON = 2;
    private const TEXT = 10;

    private const GREEN = 3;
    private const GRAY = 2;

    /** Discord's limits for a message; nested components count too, here the buttons in rows. */
    private const MAX_COMPONENTS = 40;
    private const MAX_TEXT_LENGTH = 4000;

    private const LABEL_SHORTENING_STEP = 10;

    public function __construct(
        private readonly EntryLine $line,
        private readonly EntryRepository $entries,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<string|Entry> $rows as in compose()
     */
    public function fits(array $rows): bool
    {
        $components = $this->compose($rows);
        $nested = array_sum(array_map(static fn (array $component): int => \count($component['components'] ?? []), $components));

        return \count($components) + $nested <= self::MAX_COMPONENTS && self::textLength($components) <= self::MAX_TEXT_LENGTH;
    }

    /**
     * @param list<string|Entry> $rows fixed rows (section headings, "…and N more") and entries, in message order
     *
     * @return list<array<string, mixed>>
     */
    public function compose(array $rows): array
    {
        $components = [];
        foreach ($rows as $i => $row) {
            array_push($components, ...\is_string($row) ? [self::text($i + 1, $row)] : $this->item($row));
        }

        return $components;
    }

    /**
     * Fixed rows stay as they were sent, because the application does not store what they were made from.
     *
     * @param array<array<string, mixed>> $sent message components sent back by Discord
     *
     * @return list<array<string, mixed>>
     */
    public function refresh(array $sent): array
    {
        // Button rows are built anew together with the items.
        $texts = array_values(array_filter($sent, static fn (array $component): bool => self::TEXT === $component['type']));
        $entryIds = array_map(static fn (array $text): int => $text['id'] - self::ENTRY_ID_OFFSET, $texts);
        $entries = $this->entries->findWithDeleted(array_values(array_filter($entryIds, static fn (int $id): bool => $id > 0)));

        // State labels and longer notes may not fit within the limit, and every item should stay visible.
        $maxLabelLength = EntryLine::MAX_LABEL_LENGTH;
        do {
            $components = [];
            foreach ($texts as $i => $text) {
                array_push($components, ...match (true) {
                    $entryIds[$i] <= 0 => [self::text($text['id'], $text['content'])],
                    isset($entries[$entryIds[$i]]) => $this->item($entries[$entryIds[$i]], $maxLabelLength),
                    default => [self::text($text['id'], '• '.$this->translator->trans('Deleted'))],
                });
            }
            $maxLabelLength -= self::LABEL_SHORTENING_STEP;
        } while ($maxLabelLength > 0 && self::textLength($components) > self::MAX_TEXT_LENGTH);

        return $components;
    }

    /**
     * @return array<string, mixed> a Discord dialog (modal) with text only, no fields
     */
    public function question(PlanButton $button, Entry $plan): array
    {
        return [
            'custom_id' => $button->customId(),
            'title' => $button->action->question()->trans($this->translator),
            'components' => [[
                'type' => self::TEXT,
                'content' => EntryLine::shorten(sprintf("**%s**\n%s", $plan->getBatch()->getName(), trim((string) $plan->getNote())), self::MAX_TEXT_LENGTH),
            ]],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function item(Entry $entry, int $maxLabelLength = EntryLine::MAX_LABEL_LENGTH): array
    {
        $id = (int) $entry->getId();
        $text = self::text(self::ENTRY_ID_OFFSET + $id, $this->line->render($entry, $maxLabelLength));

        return $entry->isOpenPlan() ? [$text, $this->buttons($id)] : [$text];
    }

    /**
     * @return array<string, mixed>
     */
    private static function text(int $id, string $content): array
    {
        return ['type' => self::TEXT, 'id' => $id, 'content' => $content];
    }

    /**
     * @return array<string, mixed>
     */
    private function buttons(int $entryId): array
    {
        return ['type' => self::ACTION_ROW, 'components' => array_map(fn (PlanAction $action): array => [
            'type' => self::BUTTON,
            'style' => PlanAction::Done === $action ? self::GREEN : self::GRAY,
            'label' => $action->label()->trans($this->translator),
            'custom_id' => (new PlanButton($action, $entryId))->customId(),
        ], PlanAction::cases())];
    }

    /**
     * @param list<array<string, mixed>> $components
     */
    private static function textLength(array $components): int
    {
        return mb_strlen(implode('', array_column($components, 'content')));
    }
}
