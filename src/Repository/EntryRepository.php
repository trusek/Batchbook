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
     * Powód jak w BatchRepository::discardChanges().
     */
    public function discardChanges(Entry $entry): void
    {
        $this->getEntityManager()->refresh($entry);
    }

    /**
     * Wpis widoczny w aplikacji: nieusunięty i należący do nieusuniętego nastawu (warunek dodaje SoftDeleteFilter).
     * Nie find(): ten zwraca wpis z mapy tożsamości z pominięciem filtra.
     */
    public function findVisible(int $id): ?Entry
    {
        return $this->findOneBy(['id' => $id]);
    }

    /**
     * Także wpisy usunięte i wpisy usuniętych nastawów: wysłana wiadomość ma pokazać, że wpis usunięto.
     *
     * @param list<int> $ids
     *
     * @return array<int, Entry> id wpisu => wpis z załadowanym nastawem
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
     * Plan zaległy ani anulowany wpis nie udaje ostatniej czynności nastawu.
     *
     * @return array<int, \DateTimeImmutable> id nastawu => data ostatniego zrobionego wpisu
     */
    public function findLastEntryDates(): array
    {
        return $this->findDatePerBatch('MAX', $this->whereStatus(EntryStatus::Done, $this->createQueryBuilder('e')));
    }

    /**
     * Najwcześniejszy Plan, także zaległy.
     *
     * @return array<int, \DateTimeImmutable> id nastawu => data najbliższego planu
     */
    public function findNextPlanDates(): array
    {
        return $this->findDatePerBatch('MIN', $this->whereStatus(EntryStatus::Planned, $this->createQueryBuilder('e')));
    }

    /**
     * Rosnąco po dacie, więc plany zaległe są na początku.
     *
     * @return list<Entry> plany z załadowanym nastawem
     */
    public function findUpcoming(int $limit): array
    {
        return $this->inJournalOrder($this->whereStatus(EntryStatus::Planned, $this->withBatch()), 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Entry> zrobione wpisy z załadowanym nastawem
     */
    public function findRecent(int $limit): array
    {
        return $this->inJournalOrder($this->whereStatus(EntryStatus::Done, $this->withBatch()), 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Bez dolnej granicy, bo Plan zaległy wisi, dopóki ktoś nie zmieni jego statusu.
     *
     * @return list<Entry> plany z załadowanym nastawem, rosnąco po dacie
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
     * Przy równym czasie wpisu decyduje kolejność dodania, a przy równym czasie dodania id,
     * żeby kolejność była stała.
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
     * @return array<int, \DateTimeImmutable> id nastawu => data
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
     * Dziennik nastawu: nieusunięte wpisy od najpóźniejszego czasu wpisu;
     * przy równym czasie wyżej wpis dodany później.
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
