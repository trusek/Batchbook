<?php

namespace App\Reminder;

use App\Discord\Clicks;
use App\Discord\DiscordChannel;
use App\Discord\Message;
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

    private const WEEKDAYS = [1 => 'pn', 2 => 'wt', 3 => 'śr', 4 => 'cz', 5 => 'pt', 6 => 'sb', 7 => 'nd'];

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly EntryLine $line,
        private readonly ReminderLayout $layout,
        private readonly Clicks $clicks,
    ) {
    }

    /**
     * @param \DateTimeImmutable $today dzień w Polsce (z Calendar)
     */
    public function compose(\DateTimeImmutable $today): ?Message
    {
        $sections = $this->sections($today);
        if ([] === $sections) {
            return null;
        }
        $titles = $this->titles($today);

        return new Message(
            $this->text($this->fittingRows($titles, $sections, fn (array $rows): bool => mb_strlen($this->text($rows)) <= DiscordChannel::MAX_LENGTH)),
            // Przyciski, których kliknięcia nie da się odebrać, tylko by myliły.
            $this->clicks->areConfigured()
                ? $this->layout->compose($this->fittingRows($titles, $sections, $this->layout->fits(...)))
                : null,
        );
    }

    /**
     * @return array<string, list<Entry>> klucz sekcji => jej Plany
     */
    private function sections(\DateTimeImmutable $today): array
    {
        $sections = [];
        foreach ($this->entries->findPlansBefore($this->dayAfterFarthestSection($today)) as $plan) {
            $occurredAt = $plan->getOccurredAt();
            if (null === $occurredAt) {
                continue;
            }
            $section = $this->sectionFor(Calendar::daysBetween($today, $occurredAt));
            if (null !== $section) {
                $sections[$section][] = $plan;
            }
        }

        return $sections;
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

    /**
     * Gdy wiadomość przekracza limit Discorda, ucina pozycje od końca sekcji, zaczynając od najdalszego wyprzedzenia:
     * pominięta pozycja „Za 3 dni” wróci jako „Jutro”, pominięta „Jutro” jako „Zaległe”, a „Zaległe” wracają
     * codziennie aż do zmiany statusu. Sekcja z pominiętymi pozycjami kończy się „…i N innych”, a nagłówek zostaje,
     * nawet gdy nie zmieści się żadna.
     *
     * @param array<string, string>              $titles   klucz sekcji => wiersz nagłówka, w kolejności w wiadomości
     * @param array<string, list<Entry>>         $sections klucz sekcji => jej Plany
     * @param callable(list<string|Entry>): bool $fits
     *
     * @return list<string|Entry> jak rows()
     */
    private function fittingRows(array $titles, array $sections, callable $fits): array
    {
        /** @var array<string, int> $kept klucz sekcji => ile pierwszych pozycji zostawić */
        $kept = array_map(count(...), $sections);

        $rows = $this->rows($titles, $sections, $kept);
        foreach ($this->dropOrder() as $section) {
            while (($kept[$section] ?? 0) > 0 && !$fits($rows)) {
                --$kept[$section];
                $rows = $this->rows($titles, $sections, $kept);
            }
        }

        return $rows;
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
     * @param list<string|Entry> $rows
     */
    private function text(array $rows): string
    {
        return implode("\n", array_map(
            fn (string|Entry $row): string => \is_string($row) ? $row : $this->line->render($row),
            $rows,
        ));
    }

    /**
     * @param array<string, string>      $titles   klucz sekcji => wiersz nagłówka, w kolejności w wiadomości
     * @param array<string, list<Entry>> $sections klucz sekcji => jej Plany
     * @param array<string, int>         $kept     klucz sekcji => ile pierwszych pozycji zostawić
     *
     * @return list<string|Entry> nagłówki i dopiski „…i N innych” oraz Plany, w kolejności w wiadomości
     */
    private function rows(array $titles, array $sections, array $kept): array
    {
        $rows = [];
        foreach ($titles as $section => $title) {
            $plans = $sections[$section] ?? [];
            if ([] === $plans) {
                continue;
            }
            $rows[] = $title;
            array_push($rows, ...\array_slice($plans, 0, $kept[$section]));
            $omitted = \count($plans) - $kept[$section];
            if ($omitted > 0) {
                $rows[] = sprintf('…i %d innych', $omitted);
            }
        }

        return $rows;
    }
}
