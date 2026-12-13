<?php

namespace App\Repository;

use App\Entity\Batch;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectRepository;

/**
 * @extends ServiceEntityRepository<Batch>
 */
final class FindingRepository extends ServiceEntityRepository
{
    /**
     * @param ObjectRepository<Batch> $repository
     */
    public function lookups(EntityManagerInterface $em, ObjectRepository $repository, \SplObjectStorage $other): void
    {
        $this->find(1);
        $em->find(Batch::class, 1);
        $repository->find(1);

        $this->findOneBy(['id' => 1]);
        $other->find(1);
    }
}
