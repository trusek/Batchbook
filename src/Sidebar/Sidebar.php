<?php

namespace App\Sidebar;

use App\Entity\Batch;
use App\Repository\BatchRepository;
use App\Repository\EntryRepository;
use App\Time\Calendar;

/**
 * Data for the sidebar. Three queries whatever the number of batches (dates are computed in bulk, no N+1).
 */
final class Sidebar
{
    public function __construct(
        private readonly BatchRepository $batches,
        private readonly EntryRepository $entries,
        private readonly Calendar $calendar,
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
            function (Batch $batch) use ($lastEntryDates, $nextPlanDates): SidebarBatch {
                $nextPlanAt = $nextPlanDates[$batch->getId()] ?? null;

                return new SidebarBatch(
                    $batch,
                    $lastEntryDates[$batch->getId()] ?? null,
                    $nextPlanAt,
                    null !== $nextPlanAt && $this->calendar->isOverdue($nextPlanAt),
                );
            },
            $this->batches->findForList(),
        );
    }
}
