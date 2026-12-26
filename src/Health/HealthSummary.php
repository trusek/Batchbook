<?php

namespace App\Health;

use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class HealthSummary
{
    /** A result older than this many hours is out of date: the daily check (cron) does not work. */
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
     * @return list<ServiceStatus> services that do not work, in the order of Service::cases()
     */
    public function failing(): array
    {
        return array_values(array_filter($this->statuses, static fn (ServiceStatus $s): bool => !$s->working));
    }

    /**
     * In English, for the command output.
     */
    public function failingLabels(): string
    {
        return implode(', ', array_map(static fn (ServiceStatus $s): string => $s->service->label()->getMessage(), $this->failing()));
    }

    public function message(?string $detailsUrl, TranslatorInterface $translator): ?string
    {
        $failing = $this->failing();
        if ([] === $failing) {
            return null;
        }

        $lines = [sprintf('**%s**', $translator->trans('Service health: %failing% of %all% not working', ['%failing%' => \count($failing), '%all%' => \count($this->statuses)]))];
        foreach ($failing as $status) {
            $lines[] = sprintf('• %s: %s', $status->service->label()->trans($translator), $status->describe($translator));
        }
        if (null !== $detailsUrl) {
            $lines[] = $translator->trans('Details: %url%', ['%url%' => $detailsUrl]);
        }

        return implode("\n", $lines);
    }

    /**
     * The dashboard shows a Service Health notice unless all services are known to work.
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
