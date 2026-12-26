<?php

namespace App\Reminder;

use App\Discord\DiscordChannel;
use App\Entity\Entry;
use Symfony\Contracts\Translation\TranslatorInterface;

final class EntryLine
{
    private const MAX_NOTE_LENGTH = 200;

    /** The batch name (up to 255 characters), a colon with a space and the note. */
    public const MAX_LABEL_LENGTH = 255 + 2 + self::MAX_NOTE_LENGTH;

    public function __construct(
        private readonly DiscordChannel $discord,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function render(Entry $entry, int $maxLabelLength = self::MAX_LABEL_LENGTH): string
    {
        $batch = $entry->getBatch();
        $note = (string) preg_replace('/\s+/u', ' ', trim((string) $entry->getNote()));
        $label = self::shorten(sprintf('%s: %s', $batch->getName(), self::shorten($note, self::MAX_NOTE_LENGTH)), $maxLabelLength);

        $state = $this->closedState($entry);
        // A tilde from the note would end the strikethrough too early, and a trailing backslash would keep
        // it from ending. Only after shortening, so that it does not split a character from its backslash.
        $line = '• '.(null === $state ? $label : sprintf('~~%s~~ %s', strtr($label, ['\\' => '\\\\', '~' => '\~']), $state));
        $link = null === $batch->getId() || $entry->isDeleted() ? null : $this->discord->link('batch_show', ['id' => $batch->getId()]);

        return null === $link ? $line : $line.' → '.$link;
    }

    public static function shorten(string $text, int $maxLength): string
    {
        return mb_strlen($text) > $maxLength ? rtrim(mb_substr($text, 0, $maxLength - 1)).'…' : $text;
    }

    /**
     * @return string|null null = the entry is still a Plan
     */
    private function closedState(Entry $entry): ?string
    {
        return match (true) {
            $entry->isOpenPlan() => null,
            $entry->isDeleted() => $this->translator->trans('Deleted'),
            $entry->isCancelled() => '❌ '.$this->translator->trans('Cancelled'),
            default => '✅ '.$this->translator->trans('Done %date%', ['%date%' => $entry->getOccurredAt()?->format('d.m')]),
        };
    }
}
