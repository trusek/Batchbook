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
            new TwigTest('future', $this->isFuture(...)),
        ];
    }

    public function isFuture(Entry $entry): bool
    {
        $occurredAt = $entry->getOccurredAt();

        return null !== $occurredAt && $this->calendar->isFuture($occurredAt);
    }
}
