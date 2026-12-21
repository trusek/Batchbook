<?php

namespace App\Twig;

use App\Entity\Entry;
use Psr\Clock\ClockInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigTest;

final class EntryExtension extends AbstractExtension
{
    public function __construct(private readonly ClockInterface $clock)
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
        return $entry->isOverduePlanAt($this->clock->now());
    }
}
