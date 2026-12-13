<?php

namespace App\Repository;

use App\Entity\ServiceStatus;
use App\Health\Service;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceStatus>
 */
class ServiceStatusRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceStatus::class);
    }

    public function save(ServiceStatus ...$statuses): void
    {
        foreach ($statuses as $status) {
            $this->getEntityManager()->persist($status);
        }
        $this->getEntityManager()->flush();
    }

    public function findOneByService(Service $service): ?ServiceStatus
    {
        return $this->findOneBy(['service' => $service]);
    }

    /**
     * Zapisane wyniki w kolejności usług z Service::cases(); usługi jeszcze niesprawdzone są pominięte.
     *
     * @return list<ServiceStatus>
     */
    public function findAllInOrder(): array
    {
        $byService = [];
        foreach ($this->findAll() as $status) {
            $byService[$status->getService()->value] = $status;
        }

        $ordered = [];
        foreach (Service::cases() as $service) {
            if (isset($byService[$service->value])) {
                $ordered[] = $byService[$service->value];
            }
        }

        return $ordered;
    }
}
