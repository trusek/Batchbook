<?php

namespace App\Health;

use App\Entity\ServiceStatus;

/**
 * Ostatnio zapisany stan usług do pokazania (kropka w pasku bocznym, strona stanu usług).
 */
final readonly class HealthSummary
{
    /** Wynik starszy niż tyle godzin jest nieaktualny: codzienne sprawdzenie (cron) nie działa. */
    public const MAX_AGE_HOURS = 48;

    /**
     * @param list<ServiceStatus> $statuses
     */
    public function __construct(
        public array $statuses,
        private \DateTimeImmutable $now,
    ) {
    }

    public function isStale(): bool
    {
        $checkedAt = $this->checkedAt();

        return null !== $checkedAt && $this->now->getTimestamp() - $checkedAt->getTimestamp() > self::MAX_AGE_HOURS * 3600;
    }

    public function level(): HealthLevel
    {
        if (null === $this->checkedAt() || $this->isStale()) {
            return HealthLevel::Unknown;
        }

        $failing = \count($this->failing());

        return match (true) {
            0 === $failing => HealthLevel::AllWorking,
            $failing === \count(Service::cases()) => HealthLevel::AllFailing,
            default => HealthLevel::SomeFailing,
        };
    }

    /**
     * Czas najstarszego zapisanego wyniku; null, gdy niczego jeszcze nie sprawdzano.
     */
    public function checkedAt(): ?\DateTimeImmutable
    {
        $times = array_map(static fn (ServiceStatus $s): \DateTimeImmutable => $s->getCheckedAt(), $this->statuses);

        return [] === $times ? null : min($times);
    }

    /**
     * @return list<ServiceStatus>
     */
    public function failing(): array
    {
        return ServiceStatus::failing($this->statuses);
    }
}
