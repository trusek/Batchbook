<?php

namespace App\Reminder;

use App\Discord\DiscordChannel;
use App\Entity\Entry;
use App\Repository\EntryRepository;
use App\Time\Calendar;

/**
 * Przypomnienie (GLOSSARY): treść porannej wiadomości z Planami zaległymi i Planami, do których dnia zostało
 * tyle dni kalendarzowych, ile daysAhead którejś z SECTIONS. Liczona od nowa przy każdym wywołaniu, bez zapisu, co już wysłano.
 */
final class Reminder
{
    /**
     * Sekcje w kolejności w wiadomości. daysAhead: wyprzedzenie w dniach kalendarzowych, null dla Planów zaległych.
     */
    private const SECTIONS = [
        'overdue' => ['heading' => 'Zaległe', 'daysAhead' => null],
        'inThreeDays' => ['heading' => 'Za 3 dni', 'daysAhead' => 3],
        'tomorrow' => ['heading' => 'Jutro', 'daysAhead' => 1],
    ];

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
        $plans = $this->entries->findPlansBefore($this->dayAfterFarthestSection($today));

        /** @var array<string, list<string>> $sections klucz sekcji => pozycje */
        $sections = [];
        foreach ($plans as $plan) {
            $occurredAt = $plan->getOccurredAt();
            if (null === $occurredAt) {
                continue;
            }
            $section = $this->sectionFor(Calendar::daysBetween($today, $occurredAt));
            if (null !== $section) {
                $sections[$section][] = $this->item($plan);
            }
        }

        if ([] === $sections) {
            return null;
        }

        return $this->fit($this->titles($today), $sections);
    }

    private function dayAfterFarthestSection(\DateTimeImmutable $today): \DateTimeImmutable
    {
        $farthest = max(array_map(static fn (array $section): int => $section['daysAhead'] ?? 0, self::SECTIONS));

        return $today->modify(sprintf('+%d days', $farthest + 1));
    }

    private function sectionFor(int $daysAhead): ?string
    {
        foreach (self::SECTIONS as $key => $section) {
            if (null === $section['daysAhead'] ? $daysAhead < 0 : $daysAhead === $section['daysAhead']) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array<string, string> klucz sekcji => wiersz nagłówka, w kolejności w wiadomości
     */
    private function titles(\DateTimeImmutable $today): array
    {
        $titles = [];
        foreach (self::SECTIONS as $key => ['heading' => $heading, 'daysAhead' => $daysAhead]) {
            if (null === $daysAhead) {
                $titles[$key] = sprintf('**%s**', $heading);
                continue;
            }
            $day = $today->modify(sprintf('+%d days', $daysAhead));
            $titles[$key] = sprintf('**%s** (%s %s)', $heading, self::WEEKDAYS[(int) $day->format('N')], $day->format('d.m'));
        }

        return $titles;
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
     * @param array<string, string>       $titles   klucz sekcji => wiersz nagłówka, w kolejności w wiadomości
     * @param array<string, list<string>> $sections klucz sekcji => pozycje
     */
    private function fit(array $titles, array $sections): string
    {
        /** @var array<string, int> $kept klucz sekcji => ile pierwszych pozycji zostawić */
        $kept = array_map(count(...), $sections);

        $message = $this->render($titles, $sections, $kept);
        foreach ($this->dropOrder() as $section) {
            while (mb_strlen($message) > DiscordChannel::MAX_LENGTH && ($kept[$section] ?? 0) > 0) {
                --$kept[$section];
                $message = $this->render($titles, $sections, $kept);
            }
        }

        return $message;
    }

    /**
     * @return list<string> klucze sekcji
     */
    private function dropOrder(): array
    {
        $daysAhead = array_map(static fn (array $section): int => $section['daysAhead'] ?? -1, self::SECTIONS);
        arsort($daysAhead);

        return array_keys($daysAhead);
    }

    /**
     * @param array<string, string>       $titles   klucz sekcji => wiersz nagłówka, w kolejności w wiadomości
     * @param array<string, list<string>> $sections klucz sekcji => pozycje
     * @param array<string, int>          $kept     klucz sekcji => ile pierwszych pozycji zostawić
     */
    private function render(array $titles, array $sections, array $kept): string
    {
        $lines = [];
        foreach ($titles as $section => $title) {
            $items = $sections[$section] ?? [];
            if ([] === $items) {
                continue;
            }
            $lines[] = $title;
            array_push($lines, ...\array_slice($items, 0, $kept[$section]));
            $omitted = \count($items) - $kept[$section];
            if ($omitted > 0) {
                $lines[] = sprintf('…i %d innych', $omitted);
            }
        }

        return implode("\n", $lines);
    }
}
