<?php

namespace App\Reminder;

use App\Discord\Clicks;
use App\Discord\DiscordChannel;
use App\Discord\Message;
use App\Entity\Entry;
use App\Repository\EntryRepository;
use App\Time\Calendar;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reminder (GLOSSARY): the text of the morning message with overdue Plans and Plans whose day is as many calendar
 * days away as the daysAhead of one of the SECTIONS. Computed anew on every call, without recording what was
 * already sent.
 */
final class Reminder
{
    /**
     * Sections in message order. daysAhead: the lead time in calendar days, null for overdue Plans.
     */
    private const SECTIONS = [
        'overdue' => ['daysAhead' => null],
        'inThreeDays' => ['daysAhead' => 3],
        'tomorrow' => ['daysAhead' => 1],
    ];

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly EntryLine $line,
        private readonly ReminderLayout $layout,
        private readonly Clicks $clicks,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \DateTimeImmutable $today a day in Poland (from Calendar)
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
            // Buttons whose clicks cannot be received would only mislead.
            $this->clicks->areConfigured()
                ? $this->layout->compose($this->fittingRows($titles, $sections, $this->layout->fits(...)))
                : null,
        );
    }

    /**
     * @return array<string, list<Entry>> section key => its Plans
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
     * @return array<string, string> section key => heading row, in message order
     */
    private function titles(\DateTimeImmutable $today): array
    {
        $titles = [];
        foreach (self::SECTIONS as $key => ['daysAhead' => $daysAhead]) {
            $heading = $this->heading($key);
            if (null === $daysAhead) {
                $titles[$key] = sprintf('**%s**', $heading);
                continue;
            }
            $day = $today->modify(sprintf('+%d days', $daysAhead));
            $titles[$key] = sprintf('**%s** (%s %s)', $heading, $this->weekday($day), $day->format('d.m'));
        }

        return $titles;
    }

    private function heading(string $section): string
    {
        return match ($section) {
            'overdue' => $this->translator->trans('Overdue'),
            'inThreeDays' => $this->translator->trans('In 3 days'),
            'tomorrow' => $this->translator->trans('Tomorrow'),
            default => throw new \LogicException(sprintf('Section "%s" has no heading.', $section)),
        };
    }

    private function weekday(\DateTimeImmutable $day): string
    {
        return match ($day->format('N')) {
            '1' => $this->translator->trans('Mon'),
            '2' => $this->translator->trans('Tue'),
            '3' => $this->translator->trans('Wed'),
            '4' => $this->translator->trans('Thu'),
            '5' => $this->translator->trans('Fri'),
            '6' => $this->translator->trans('Sat'),
            default => $this->translator->trans('Sun'),
        };
    }

    /**
     * When the message exceeds Discord's limit, cuts items from the end of sections, starting with the longest
     * lead time: an item omitted from "In 3 days" comes back under "Tomorrow", one omitted from "Tomorrow"
     * under "Overdue", and "Overdue" items come back every day until their status changes. A section with
     * omitted items ends with "…and N more", and the heading stays even when none of its items fit.
     *
     * @param array<string, string>              $titles   section key => heading row, in message order
     * @param array<string, list<Entry>>         $sections section key => its Plans
     * @param callable(list<string|Entry>): bool $fits
     *
     * @return list<string|Entry> like rows()
     */
    private function fittingRows(array $titles, array $sections, callable $fits): array
    {
        /** @var array<string, int> $kept section key => how many leading items to keep */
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
     * @return list<string> section keys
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
     * @param array<string, string>      $titles   section key => heading row, in message order
     * @param array<string, list<Entry>> $sections section key => its Plans
     * @param array<string, int>         $kept     section key => how many leading items to keep
     *
     * @return list<string|Entry> headings, "…and N more" rows and Plans, in message order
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
                $rows[] = $this->translator->trans('…and %count% more', ['%count%' => $omitted]);
            }
        }

        return $rows;
    }
}
