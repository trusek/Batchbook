<?php

namespace App\Repository;

use App\Entity\Batch;
use App\Time\Calendar;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Batch>
 */
class BatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Batch::class);
    }

    public function save(Batch $batch): void
    {
        $this->getEntityManager()->persist($batch);
        $this->getEntityManager()->flush();
    }

    /**
     * The form writes its data into the entity before validation, so after a rejection the page would show it
     * as saved.
     */
    public function discardChanges(Batch $batch): void
    {
        $this->getEntityManager()->refresh($batch);
    }

    /**
     * A batch that is not deleted (SoftDeleteFilter adds the condition). Not find(): it returns a batch from
     * the identity map, bypassing the filter.
     */
    public function findVisible(int $id): ?Batch
    {
        return $this->findOneBy(['id' => $id]);
    }

    /**
     * Batches that are not deleted, newest first: by start date (taken as the start of the day in Poland), or
     * by creation date when there is none. With equal sort dates, the batch created later comes first.
     *
     * Sorted in PHP on date objects, because the start date (DATE) and the creation date (DATETIME) have
     * different formats in the database and do not compare directly.
     *
     * @return list<Batch>
     */
    public function findForList(): array
    {
        $batches = $this->findAll();

        usort($batches, static fn (Batch $a, Batch $b): int => [self::sortDate($b), $b->getCreatedAt(), $b->getId()]
            <=> [self::sortDate($a), $a->getCreatedAt(), $a->getId()]);

        return $batches;
    }

    private static function sortDate(Batch $batch): \DateTimeImmutable
    {
        $startDate = $batch->getStartDate();

        return null === $startDate ? $batch->getCreatedAt() : Calendar::dayInPoland($startDate);
    }
}
