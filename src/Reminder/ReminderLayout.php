<?php

namespace App\Reminder;

use App\Entity\Entry;
use App\Repository\EntryRepository;

/**
 * Aplikacja nie zapisuje wysłanych wiadomości, więc wiadomość sama niesie ID swoich wpisów: id komponentu tekstowego to
 * ENTRY_ID_OFFSET + ID wpisu. Zostaje ono także przy pozycji bez przycisków, a Discord odsyła je z każdym kliknięciem.
 */
final class ReminderLayout
{
    /** Oddziela wpisy od pozostałych komponentów. Wysłane wiadomości działają bezterminowo, więc nie wolno go zmieniać. */
    private const ENTRY_ID_OFFSET = 1000;

    private const ACTION_ROW = 1;
    private const BUTTON = 2;
    private const TEXT = 10;

    private const GREEN = 3;
    private const GRAY = 2;

    /** Limity Discorda na wiadomość; do komponentów liczą się też zagnieżdżone, tu przyciski w wierszach. */
    private const MAX_COMPONENTS = 40;
    private const MAX_TEXT_LENGTH = 4000;

    private const LABEL_SHORTENING_STEP = 10;

    public function __construct(
        private readonly EntryLine $line,
        private readonly EntryRepository $entries,
    ) {
    }

    /**
     * @param list<string|Entry> $rows jak w compose()
     */
    public function fits(array $rows): bool
    {
        $components = $this->compose($rows);
        $nested = array_sum(array_map(static fn (array $component): int => \count($component['components'] ?? []), $components));

        return \count($components) + $nested <= self::MAX_COMPONENTS && self::textLength($components) <= self::MAX_TEXT_LENGTH;
    }

    /**
     * @param list<string|Entry> $rows wiersze stałe (nagłówki sekcji, „…i N innych”) i wpisy, w kolejności w wiadomości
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
     * Wiersze stałe zostają takie, jak przy wysyłce, bo aplikacja nie zapisuje, z czego powstały.
     *
     * @param array<array<string, mixed>> $sent komponenty wiadomości odesłane przez Discorda
     *
     * @return list<array<string, mixed>>
     */
    public function refresh(array $sent): array
    {
        // Wiersze przycisków powstają od nowa razem z pozycjami.
        $texts = array_values(array_filter($sent, static fn (array $component): bool => self::TEXT === $component['type']));
        $entryIds = array_map(static fn (array $text): int => $text['id'] - self::ENTRY_ID_OFFSET, $texts);
        $entries = $this->entries->findWithDeleted(array_values(array_filter($entryIds, static fn (int $id): bool => $id > 0)));

        // Dopiski o stanie i dłuższe notatki mogą nie zmieścić się w limicie, a każda pozycja ma zostać widoczna.
        $maxLabelLength = EntryLine::MAX_LABEL_LENGTH;
        do {
            $components = [];
            foreach ($texts as $i => $text) {
                array_push($components, ...match (true) {
                    $entryIds[$i] <= 0 => [self::text($text['id'], $text['content'])],
                    isset($entries[$entryIds[$i]]) => $this->item($entries[$entryIds[$i]], $maxLabelLength),
                    default => [self::text($text['id'], '• Usunięty')],
                });
            }
            $maxLabelLength -= self::LABEL_SHORTENING_STEP;
        } while ($maxLabelLength > 0 && self::textLength($components) > self::MAX_TEXT_LENGTH);

        return $components;
    }

    /**
     * @return array<string, mixed> okienko Discorda (modal) z samym tekstem, bez pól
     */
    public function question(PlanButton $button, Entry $plan): array
    {
        return [
            'custom_id' => $button->customId(),
            'title' => $button->action->question(),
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

        return $entry->isOpenPlan() ? [$text, self::buttons($id)] : [$text];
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
    private static function buttons(int $entryId): array
    {
        return ['type' => self::ACTION_ROW, 'components' => array_map(static fn (PlanAction $action): array => [
            'type' => self::BUTTON,
            'style' => PlanAction::Done === $action ? self::GREEN : self::GRAY,
            'label' => $action->label(),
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
