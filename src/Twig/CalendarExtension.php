<?php

namespace App\Twig;

use App\Entity\Entry;
use App\Time\Calendar;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigTest;

final class CalendarExtension extends AbstractExtension
{
    public function __construct(private readonly Calendar $calendar)
    {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('relative_day', $this->calendar->describeDay(...)),
            new TwigFilter('batch_day', $this->calendar->describeBatchDay(...)),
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
