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
    public const DAYS_AHEAD = [3 => 'Za 3 dni', 1 => 'Jutro'];

    /** Limit znaków wiadomości Discorda. */
    public const MAX_LENGTH = 2000;

    /** Najdłuższa notatka w pozycji, razem z wielokropkiem. */
    public const MAX_NOTE_LENGTH = 200;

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
     * Składa wiadomość z grup. Gdy przekracza MAX_LENGTH, ucina pozycje od końca i dopisuje „…i N innych”.
     *
     * @param array<int, list<string>> $groups wyprzedzenie => pozycje
     */
    private function fit(\DateTimeImmutable $today, array $groups): string
    {
        $total = array_sum(array_map(count(...), $groups));

        for ($kept = $total; $kept > 0; --$kept) {
            $message = $this->render($today, $groups, $kept);
            if ($kept < $total) {
                $message .= sprintf("\n…i %d innych", $total - $kept);
            }
            if (mb_strlen($message) <= self::MAX_LENGTH) {
                return $message;
            }
        }

        return sprintf('…i %d innych', $total);
    }

    /**
     * @param array<int, list<string>> $groups wyprzedzenie => pozycje
     * @param int                      $kept   ile pierwszych pozycji (w kolejności wiadomości) zostawić
     */
    private function render(\DateTimeImmutable $today, array $groups, int $kept): string
    {
        $lines = [];
        foreach (self::DAYS_AHEAD as $daysAhead => $heading) {
            $items = \array_slice($groups[$daysAhead] ?? [], 0, $kept);
            if ([] === $items) {
                continue;
            }
            $kept -= \count($items);
            $day = $today->modify(sprintf('+%d days', $daysAhead));
            $lines[] = sprintf('**%s** (%s %s)', $heading, self::WEEKDAYS[(int) $day->format('N')], $day->format('d.m'));
            array_push($lines, ...$items);
        }

        return implode("\n", $lines);
    }
}
