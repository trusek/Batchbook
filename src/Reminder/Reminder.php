<?php

namespace App\Reminder;

use App\Entity\Entry;
use App\Repository\EntryRepository;
use App\Time\RelativeDays;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Przypomnienie (GLOSSARY): treść porannej wiadomości z wpisami przyszłymi, do których dnia zostały
 * DAYS_AHEAD dni kalendarzowe. Liczona od nowa przy każdym wywołaniu, bez zapisu, co już wysłano.
 *
 * Pozycja: „• nastaw: GG:MM, notatka → link”. Link powstaje z APP_URL i trasy batch_show;
 * pusty APP_URL pomija „→ link”. Treść mieści się w limicie wiadomości Discorda.
 */
final class Reminder
{
    /** Wyprzedzenia w dniach kalendarzowych => nagłówek grupy, w kolejności w wiadomości. */
    private const DAYS_AHEAD = [3 => 'Za 3 dni', 1 => 'Jutro'];

    /** Limit znaków wiadomości Discorda. */
    private const MAX_LENGTH = 2000;

    /** Najdłuższa notatka w pozycji, razem z wielokropkiem. */
    private const MAX_NOTE_LENGTH = 200;

    private const WEEKDAYS = [1 => 'pn', 2 => 'wt', 3 => 'śr', 4 => 'cz', 5 => 'pt', 6 => 'sb', 7 => 'nd'];

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(env: 'APP_URL')]
        private readonly string $appUrl,
    ) {
    }

    /**
     * Treść przypomnienia na dzień $today albo null, gdy nie ma o czym przypominać.
     */
    public function compose(\DateTimeImmutable $today): ?string
    {
        $today = $today->setTime(0, 0);
        $days = array_keys(self::DAYS_AHEAD);
        $candidates = $this->entries->findOccurringBetween(
            $today->modify(sprintf('+%d days', min($days))),
            $today->modify(sprintf('+%d days', max($days) + 1)),
        );

        /** @var array<int, list<string>> $groups wyprzedzenie => pozycje */
        $groups = [];
        foreach ($candidates as $entry) {
            $occurredAt = $entry->getOccurredAt();
            if (null === $occurredAt) {
                continue;
            }
            $daysAhead = RelativeDays::daysBetween($today, $occurredAt);
            if (isset(self::DAYS_AHEAD[$daysAhead])) {
                $groups[$daysAhead][] = $this->item($entry, $occurredAt);
            }
        }

        if ([] === $groups) {
            return null;
        }

        return $this->fit($today, $groups);
    }

    private function item(Entry $entry, \DateTimeImmutable $occurredAt): string
    {
        $batch = $entry->getBatch();
        $note = (string) preg_replace('/\s+/u', ' ', trim((string) $entry->getNote()));
        if (mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            $note = rtrim(mb_substr($note, 0, self::MAX_NOTE_LENGTH - 1)).'…';
        }

        $item = sprintf('• %s: %s, %s', $batch->getName(), $occurredAt->format('H:i'), $note);
        $appUrl = rtrim(trim($this->appUrl), '/');
        if ('' !== $appUrl && null !== $batch->getId()) {
            $item .= ' → '.$appUrl.$this->urls->generate('batch_show', ['id' => $batch->getId()]);
        }

        return $item;
    }

    /**
     * Składa wiadomość z grup. Gdy przekracza MAX_LENGTH, ucina pozycje od końca grupy, zaczynając od
     * najdalszego wyprzedzenia: pominięta pozycja „Za 3 dni” wróci jako „Jutro”, pominięta „Jutro” już nie.
     * Grupa z pominiętymi pozycjami kończy się „…i N innych”, a nagłówek zostaje, nawet gdy nie zmieści się żadna.
     *
     * @param array<int, list<string>> $groups wyprzedzenie => pozycje
     */
    private function fit(\DateTimeImmutable $today, array $groups): string
    {
        /** @var array<int, int> $kept wyprzedzenie => ile pierwszych pozycji zostawić */
        $kept = array_map(count(...), $groups);
        $dropOrder = array_keys($groups);
        rsort($dropOrder);

        $message = $this->render($today, $groups, $kept);
        foreach ($dropOrder as $daysAhead) {
            while (mb_strlen($message) > self::MAX_LENGTH && $kept[$daysAhead] > 0) {
                --$kept[$daysAhead];
                $message = $this->render($today, $groups, $kept);
            }
        }

        return $message;
    }

    /**
     * @param array<int, list<string>> $groups wyprzedzenie => pozycje
     * @param array<int, int>          $kept   wyprzedzenie => ile pierwszych pozycji zostawić
     */
    private function render(\DateTimeImmutable $today, array $groups, array $kept): string
    {
        $lines = [];
        foreach (self::DAYS_AHEAD as $daysAhead => $heading) {
            $items = $groups[$daysAhead] ?? [];
            if ([] === $items) {
                continue;
            }
            $day = $today->modify(sprintf('+%d days', $daysAhead));
            $lines[] = sprintf('**%s** (%s %s)', $heading, self::WEEKDAYS[(int) $day->format('N')], $day->format('d.m'));
            array_push($lines, ...\array_slice($items, 0, $kept[$daysAhead]));
            $omitted = \count($items) - $kept[$daysAhead];
            if ($omitted > 0) {
                $lines[] = sprintf('…i %d innych', $omitted);
            }
        }

        return implode("\n", $lines);
    }
}
