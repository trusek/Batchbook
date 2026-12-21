<?php

namespace App\Repository;

use App\Entity\Batch;
use App\Entity\Entry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Entry>
 */
class EntryRepository extends ServiceEntityRepository
{
    private const string FUTURE_CONDITION = 'e.occurredAt >= :firstFutureDay';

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
     * Wpis widoczny w aplikacji: nieusunięty i należący do nieusuniętego nastawu (warunek dodaje SoftDeleteFilter).
     * Nie find(): ten zwraca wpis z mapy tożsamości z pominięciem filtra.
     */
    public function findVisible(int $id): ?Entry
    {
        return $this->findOneBy(['id' => $id]);
    }

    /**
     * @return array<int, \DateTimeImmutable> id nastawu => data ostatniego wpisu
     */
    public function findLastEntryDates(\DateTimeImmutable $now): array
    {
        return $this->findDatePerBatch('MAX', $this->wherePast($this->createQueryBuilder('e'), $now));
    }

    /**
     * @return array<int, \DateTimeImmutable> id nastawu => czas najbliższego planu
     */
    public function findNextPlanDates(\DateTimeImmutable $now): array
    {
        return $this->findDatePerBatch('MIN', $this->whereFuture($this->createQueryBuilder('e'), $now));
    }

    /**
     * @return list<Entry> wpisy z załadowanym nastawem
     */
    public function findUpcoming(\DateTimeImmutable $now, int $limit): array
    {
        return $this->inJournalOrder($this->whereFuture($this->withBatch(), $now), 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Entry> wpisy z załadowanym nastawem
     */
    public function findRecent(\DateTimeImmutable $now, int $limit): array
    {
        return $this->inJournalOrder($this->wherePast($this->withBatch(), $now), 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Entry> wpisy z załadowanym nastawem
     */
    public function findOccurringBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->inJournalOrder($this->withBatch(), 'ASC')
            ->andWhere('e.occurredAt >= :from')
            ->andWhere('e.occurredAt < :to')
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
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

    /**
     * Ten sam warunek co Entry::isFutureAt().
     */
    private function whereFuture(QueryBuilder $query, \DateTimeImmutable $now): QueryBuilder
    {
        return $this->whereFutureIs(true, $query, $now);
    }

    private function wherePast(QueryBuilder $query, \DateTimeImmutable $now): QueryBuilder
    {
        return $this->whereFutureIs(false, $query, $now);
    }

    private function whereFutureIs(bool $future, QueryBuilder $query, \DateTimeImmutable $now): QueryBuilder
    {
        return $query
            ->andWhere($future ? self::FUTURE_CONDITION : 'NOT ('.self::FUTURE_CONDITION.')')
            ->setParameter('firstFutureDay', Entry::firstFutureDay($now), Types::DATETIME_IMMUTABLE);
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
