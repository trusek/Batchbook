<?php

namespace App\Health;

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

    public function checkedAt(): ?\DateTimeImmutable
    {
        $times = array_map(static fn (ServiceStatus $s): \DateTimeImmutable => $s->checkedAt, $this->statuses);

        return [] === $times ? null : min($times);
    }

    /**
     * @return list<ServiceStatus> usługi, które nie działają, w kolejności Service::cases()
     */
    public function failing(): array
    {
        return array_values(array_filter($this->statuses, static fn (ServiceStatus $s): bool => !$s->working));
    }

    public function failingLabels(): string
    {
        return implode(', ', array_map(static fn (ServiceStatus $s): string => $s->service->label(), $this->failing()));
    }

    public function message(?string $detailsUrl): ?string
    {
        $failing = $this->failing();
        if ([] === $failing) {
            return null;
        }

        $lines = [sprintf('**Stan usług: nie działa %d z %d**', \count($failing), \count($this->statuses))];
        foreach ($failing as $status) {
            $lines[] = sprintf('• %s: %s', $status->service->label(), $status->detail);
        }
        if (null !== $detailsUrl) {
            $lines[] = 'Szczegóły: '.$detailsUrl;
        }

        return implode("\n", $lines);
    }

    /**
     * Pulpit pokazuje komunikat o stanie usług, gdy nie wszystkie wiadomo, że działają.
     */
    public function needsNotice(): bool
    {
        return HealthLevel::AllWorking !== $this->level();
    }

    /**
     * @return list<ServiceStatus>
     */
    public function knownFailing(): array
    {
        return $this->isStale() ? [] : $this->failing();
    }
}
