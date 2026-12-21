<?php

namespace App\Twig;

use App\Entity\Entry;
use App\Time\Calendar;
use Twig\Extension\AbstractExtension;
use Twig\TwigTest;

final class EntryExtension extends AbstractExtension
{
    public function __construct(private readonly Calendar $calendar)
    {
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
