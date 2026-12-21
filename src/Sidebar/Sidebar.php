<?php

namespace App\Sidebar;

use App\Entity\Batch;
use App\Repository\BatchRepository;
use App\Repository\EntryRepository;

/**
 * Dane paska bocznego. Trzy zapytania niezależnie od liczby nastawów (daty liczone zbiorczo, bez N+1).
 */
final class Sidebar
{
    public function __construct(
        private readonly BatchRepository $batches,
        private readonly EntryRepository $entries,
    ) {
    }

    /**
     * @return list<SidebarBatch>
     */
    public function batches(): array
    {
        $lastEntryDates = $this->entries->findLastEntryDates();
        $nextPlanDates = $this->entries->findNextPlanDates();

        return array_map(
            static fn (Batch $batch): SidebarBatch => new SidebarBatch(
                $batch,
                $lastEntryDates[$batch->getId()] ?? null,
                $nextPlanDates[$batch->getId()] ?? null,
            ),
            $this->batches->findForList(),
        );
    }
}
