<?php

namespace App\Reminder;

use App\Discord\DiscordChannel;
use App\Entity\Entry;

final class EntryLine
{
    private const MAX_NOTE_LENGTH = 200;

    /** Nazwa nastawu (do 255 znaków), dwukropek ze spacją i notatka. */
    public const MAX_LABEL_LENGTH = 255 + 2 + self::MAX_NOTE_LENGTH;

    public function __construct(private readonly DiscordChannel $discord)
    {
    }

    public function render(Entry $entry, int $maxLabelLength = self::MAX_LABEL_LENGTH): string
    {
        $batch = $entry->getBatch();
        $note = (string) preg_replace('/\s+/u', ' ', trim((string) $entry->getNote()));
        $label = self::shorten(sprintf('%s: %s', $batch->getName(), self::shorten($note, self::MAX_NOTE_LENGTH)), $maxLabelLength);

        $state = self::closedState($entry);
        // Tylda z notatki zakończyłaby przekreślenie za wcześnie, a ukośnik na końcu by go nie zakończył. Dopiero po
        // skróceniu, żeby nie rozcięło ono pary z ukośnikiem.
        $line = '• '.(null === $state ? $label : sprintf('~~%s~~ %s', strtr($label, ['\\' => '\\\\', '~' => '\~']), $state));
        $link = null === $batch->getId() || $entry->isDeleted() ? null : $this->discord->link('batch_show', ['id' => $batch->getId()]);

        return null === $link ? $line : $line.' → '.$link;
    }

    public static function shorten(string $text, int $maxLength): string
    {
        return mb_strlen($text) > $maxLength ? rtrim(mb_substr($text, 0, $maxLength - 1)).'…' : $text;
    }

    /**
     * @return string|null null = wpis nadal jest Planem
     */
    private static function closedState(Entry $entry): ?string
    {
        return match (true) {
            $entry->isOpenPlan() => null,
            $entry->isDeleted() => 'Usunięty',
            $entry->isCancelled() => '❌ Anulowane',
            default => '✅ Zrobione '.$entry->getOccurredAt()?->format('d.m'),
        };
    }
}
