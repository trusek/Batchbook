<?php

namespace App\Reminder;

use App\Discord\DiscordChannel;
use App\Entity\Entry;
use App\Repository\EntryRepository;
use App\Time\Calendar;

/**
 * Przypomnienie (GLOSSARY): treść porannej wiadomości z Planami zaległymi i Planami, do których dnia zostały
 * DAYS_AHEAD dni kalendarzowe. Liczona od nowa przy każdym wywołaniu, bez zapisu, co już wysłano.
 */
final class Reminder
{
    private const OVERDUE = 'Zaległe';

    /** Wyprzedzenia w dniach kalendarzowych => nagłówek sekcji, w kolejności w wiadomości (po „Zaległe”). */
    private const DAYS_AHEAD = [3 => 'Za 3 dni', 1 => 'Jutro'];

    private const MAX_NOTE_LENGTH = 200;

    private const WEEKDAYS = [1 => 'pn', 2 => 'wt', 3 => 'śr', 4 => 'cz', 5 => 'pt', 6 => 'sb', 7 => 'nd'];

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly DiscordChannel $discord,
    ) {
    }

    /**
     * @param \DateTimeImmutable $today dzień w Polsce (z Calendar)
     */
    public function compose(\DateTimeImmutable $today): ?string
    {
        $plans = $this->entries->findPlansBefore($today->modify(sprintf('+%d days', max(array_keys(self::DAYS_AHEAD)) + 1)));

        /** @var array<string, list<string>> $sections nagłówek => pozycje */
        $sections = [];
        foreach ($plans as $plan) {
            $occurredAt = $plan->getOccurredAt();
            if (null === $occurredAt) {
                continue;
            }
            $daysAhead = Calendar::daysBetween($today, $occurredAt);
            $heading = $daysAhead < 0 ? self::OVERDUE : (self::DAYS_AHEAD[$daysAhead] ?? null);
            if (null !== $heading) {
                $sections[$heading][] = $this->item($plan);
            }
        }

        if ([] === $sections) {
            return null;
        }

        return $this->fit($today, $sections);
    }

    private function item(Entry $entry): string
    {
        $batch = $entry->getBatch();
        $note = (string) preg_replace('/\s+/u', ' ', trim((string) $entry->getNote()));
        if (mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            $note = rtrim(mb_substr($note, 0, self::MAX_NOTE_LENGTH - 1)).'…';
        }

        $item = sprintf('• %s: %s', $batch->getName(), $note);
        $link = null === $batch->getId() ? null : $this->discord->link('batch_show', ['id' => $batch->getId()]);
        if (null !== $link) {
            $item .= ' → '.$link;
        }

        return $item;
    }

    /**
     * Gdy wiadomość przekracza limit Discorda, ucina pozycje od końca sekcji, zaczynając od najdalszego wyprzedzenia:
     * pominięta pozycja „Za 3 dni” wróci jako „Jutro”, pominięta „Jutro” jako „Zaległe”, a „Zaległe” wracają
     * codziennie aż do zmiany statusu. Sekcja z pominiętymi pozycjami kończy się „…i N innych”, a nagłówek zostaje,
     * nawet gdy nie zmieści się żadna.
     *
     * @param array<string, list<string>> $sections nagłówek => pozycje
     */
    private function fit(\DateTimeImmutable $today, array $sections): string
    {
        /** @var array<string, int> $kept nagłówek => ile pierwszych pozycji zostawić */
        $kept = array_map(count(...), $sections);
        $dropOrder = [...array_values(self::DAYS_AHEAD), self::OVERDUE];

        $message = $this->render($today, $sections, $kept);
        foreach ($dropOrder as $heading) {
            while (mb_strlen($message) > DiscordChannel::MAX_LENGTH && ($kept[$heading] ?? 0) > 0) {
                --$kept[$heading];
                $message = $this->render($today, $sections, $kept);
            }
        }

        return $message;
    }

    /**
     * @param array<string, list<string>> $sections nagłówek => pozycje
     * @param array<string, int>          $kept     nagłówek => ile pierwszych pozycji zostawić
     */
    private function render(\DateTimeImmutable $today, array $sections, array $kept): string
    {
        $titles = [self::OVERDUE => sprintf('**%s**', self::OVERDUE)];
        foreach (self::DAYS_AHEAD as $daysAhead => $heading) {
            $day = $today->modify(sprintf('+%d days', $daysAhead));
            $titles[$heading] = sprintf('**%s** (%s %s)', $heading, self::WEEKDAYS[(int) $day->format('N')], $day->format('d.m'));
        }

        $lines = [];
        foreach ($titles as $heading => $title) {
            $items = $sections[$heading] ?? [];
            if ([] === $items) {
                continue;
            }
            $lines[] = $title;
            array_push($lines, ...\array_slice($items, 0, $kept[$heading]));
            $omitted = \count($items) - $kept[$heading];
            if ($omitted > 0) {
                $lines[] = sprintf('…i %d innych', $omitted);
            }
        }

        return implode("\n", $lines);
    }
}
