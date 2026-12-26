<?php

namespace App\Repository;

use App\Entity\Batch;
use App\Entity\Entry;
use App\Entity\EntryStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Entry>
 */
class EntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Entry::class);
    }

    public function save(Entry $entry): void
    {
        $this->getEntityManager()->persist($entry);
        $this->getEntityManager()->flush();
    }

    /**
     * For the same reason as BatchRepository::discardChanges().
     */
    public function discardChanges(Entry $entry): void
    {
        $this->getEntityManager()->refresh($entry);
    }

    /**
     * An entry visible in the application: not deleted and belonging to a batch that is not deleted
     * (SoftDeleteFilter adds the condition). Not find(): it returns an entry from the identity map, bypassing
     * the filter.
     */
    public function findVisible(int $id): ?Entry
    {
        return $this->findOneBy(['id' => $id]);
    }

    /**
     * Including deleted entries and entries of deleted batches: a sent message should show that the entry was
     * deleted.
     *
     * @param list<int> $ids
     *
     * @return array<int, Entry> entry id => entry with its batch loaded
     */
    public function findWithDeleted(array $ids): array
    {
        $filters = $this->getEntityManager()->getFilters();
        $filters->disable('soft_delete');
        try {
            /** @var list<Entry> $entries */
            $entries = $this->withBatch()
                ->andWhere('e.id IN (:ids)')
                ->setParameter('ids', $ids)
                ->getQuery()
                ->getResult();
        } finally {
            $filters->enable('soft_delete');
        }

        $byId = [];
        foreach ($entries as $entry) {
            $byId[(int) $entry->getId()] = $entry;
        }

        return $byId;
    }

    /**
     * An overdue Plan or a cancelled entry does not pass for the last activity of a batch.
     *
     * @return array<int, \DateTimeImmutable> batch id => date of the last done entry
     */
    public function findLastEntryDates(): array
    {
        return $this->findDatePerBatch('MAX', $this->whereStatus(EntryStatus::Done, $this->createQueryBuilder('e')));
    }

    /**
     * The earliest Plan, including an overdue one.
     *
     * @return array<int, \DateTimeImmutable> batch id => date of the next plan
     */
    public function findNextPlanDates(): array
    {
        return $this->findDatePerBatch('MIN', $this->whereStatus(EntryStatus::Planned, $this->createQueryBuilder('e')));
    }

    /**
     * Ascending by date, so overdue plans come first.
     *
     * @return list<Entry> plans with their batch loaded
     */
    public function findUpcoming(int $limit): array
    {
        return $this->inJournalOrder($this->whereStatus(EntryStatus::Planned, $this->withBatch()), 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Entry> done entries with their batch loaded
     */
    public function findRecent(int $limit): array
    {
        return $this->inJournalOrder($this->whereStatus(EntryStatus::Done, $this->withBatch()), 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * No lower bound, because an overdue Plan hangs around until someone changes its status.
     *
     * @return list<Entry> plans with their batch loaded, ascending by date
     */
    public function findPlansBefore(\DateTimeImmutable $to): array
    {
        return $this->inJournalOrder($this->whereStatus(EntryStatus::Planned, $this->withBatch()), 'ASC')
            ->andWhere('e.occurredAt < :to')
            ->setParameter('to', $to, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    private function withBatch(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('b')
            ->join('e.batch', 'b');
    }

    private function whereStatus(EntryStatus $status, QueryBuilder $query): QueryBuilder
    {
        return $query
            ->andWhere('e.status = :status')
            ->setParameter('status', $status);
    }

    /**
     * With equal entry dates the order of adding decides, and with equal creation times the id, so that the
     * order is stable.
     *
     * @param 'ASC'|'DESC' $direction
     */
    private function inJournalOrder(QueryBuilder $query, string $direction): QueryBuilder
    {
        return $query
            ->orderBy('e.occurredAt', $direction)
            ->addOrderBy('e.createdAt', $direction)
            ->addOrderBy('e.id', $direction);
    }

    /**
     * @param 'MIN'|'MAX' $aggregate
     *
     * @return array<int, \DateTimeImmutable> batch id => date
     */
    private function findDatePerBatch(string $aggregate, QueryBuilder $entries): array
    {
        $rows = $entries
            ->select('IDENTITY(e.batch) AS batchId', $aggregate.'(e.occurredAt) AS entryDate')
            ->groupBy('e.batch')
            ->getQuery()
            ->getArrayResult();

        $dates = [];
        foreach ($rows as $row) {
            $dates[(int) $row['batchId']] = new \DateTimeImmutable($row['entryDate']);
        }

        return $dates;
    }

    /**
     * The Journal of a batch: entries that are not deleted, latest entry date first; with equal dates, the
     * entry added later comes first.
     *
     * @return list<Entry>
     */
    public function findJournal(Batch $batch): array
    {
        return $this->inJournalOrder($this->createQueryBuilder('e'), 'DESC')
            ->andWhere('e.batch = :batch')
            ->setParameter('batch', $batch)
            ->getQuery()
            ->getResult();
    }
}
