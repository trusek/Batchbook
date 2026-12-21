<?php

namespace App\Sidebar;

use App\Entity\Batch;

final readonly class SidebarBatch
{
    public function __construct(
        public Batch $batch,
        public ?\DateTimeImmutable $lastEntryAt,
        public ?\DateTimeImmutable $nextPlanAt,
        public bool $nextPlanOverdue,
    ) {
    }
}
