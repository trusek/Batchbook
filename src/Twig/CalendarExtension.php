<?php

namespace App\Twig;

use App\Entity\Entry;
use App\Time\Calendar;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigTest;

final class CalendarExtension extends AbstractExtension
{
    public function __construct(
        private readonly Calendar $calendar,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('relative_day', fn (\DateTimeInterface $date): string => $this->calendar->describeDay($date)->trans($this->translator)),
            new TwigFilter('batch_day', fn (\DateTimeInterface $date): string => $this->calendar->describeBatchDay($date)->trans($this->translator)),
        ];
    }

    public function getTests(): array
    {
        return [
            new TwigTest('overdue_plan', $this->isOverduePlan(...)),
        ];
    }

    public function isOverduePlan(Entry $entry): bool
    {
        return $entry->isOverduePlan($this->calendar);
    }
}
