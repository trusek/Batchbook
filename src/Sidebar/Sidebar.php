<?php

namespace App\Sidebar;

use App\Entity\Batch;
use App\Entity\Entry;
use App\Repository\BatchRepository;
use App\Repository\EntryRepository;
use Psr\Clock\ClockInterface;

/**
 * Dane paska bocznego. Trzy zapytania niezależnie od liczby nastawów (daty liczone zbiorczo, bez N+1).
 */
final class Sidebar
{
    public function __construct(
        private readonly BatchRepository $batches,
        private readonly EntryRepository $entries,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<SidebarBatch>
     */
    public function batches(): array
    {
        $now = $this->clock->now();
        $lastEntryDates = $this->entries->findLastEntryDates();
        $nextPlanDates = $this->entries->findNextPlanDates();

        return array_map(
            static function (Batch $batch) use ($lastEntryDates, $nextPlanDates, $now): SidebarBatch {
                $nextPlanAt = $nextPlanDates[$batch->getId()] ?? null;

                return new SidebarBatch(
                    $batch,
                    $lastEntryDates[$batch->getId()] ?? null,
                    $nextPlanAt,
                    null !== $nextPlanAt && Entry::isOverdue($nextPlanAt, $now),
                );
            },
            $this->batches->findForList(),
        );
    }
}
