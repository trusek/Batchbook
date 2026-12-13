<?php

namespace App\Entity;

use App\Health\CheckResult;
use App\Health\Service;
use App\Repository\ServiceStatusRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ostatni wynik sprawdzenia jednej usługi (GLOSSARY: „Stan usług”). Jeden wiersz na usługę,
 * nadpisywany przy każdym sprawdzeniu, bez historii.
 */
#[ORM\Entity(repositoryClass: ServiceStatusRepository::class)]
class ServiceStatus
{
    #[ORM\Id]
    #[ORM\Column(length: 20, enumType: Service::class)]
    private Service $service;

    #[ORM\Column]
    private bool $working;

    #[ORM\Column(type: Types::TEXT)]
    private string $detail;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $checkedAt;

    public function __construct(Service $service, CheckResult $result, \DateTimeImmutable $checkedAt)
    {
        $this->service = $service;
        $this->working = $result->working;
        $this->detail = $result->detail;
        $this->checkedAt = $checkedAt;
    }

    public function update(CheckResult $result, \DateTimeImmutable $checkedAt): void
    {
        $this->working = $result->working;
        $this->detail = $result->detail;
        $this->checkedAt = $checkedAt;
    }

    /**
     * @param list<ServiceStatus> $statuses
     *
     * @return list<ServiceStatus> usługi, które nie działają, w tej samej kolejności
     */
    public static function failing(array $statuses): array
    {
        return array_values(array_filter($statuses, static fn (self $s): bool => !$s->isWorking()));
    }

    public function getService(): Service
    {
        return $this->service;
    }

    public function isWorking(): bool
    {
        return $this->working;
    }

    public function getDetail(): string
    {
        return $this->detail;
    }

    public function getCheckedAt(): \DateTimeImmutable
    {
        return $this->checkedAt;
    }
}
