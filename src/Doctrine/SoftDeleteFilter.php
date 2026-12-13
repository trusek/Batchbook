<?php

namespace App\Doctrine;

use App\Entity\Batch;
use App\Entity\Entry;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Miękkie usuwanie: każde zapytanie Doctrine'a (DQL, findBy, count, ładowanie relacji) pomija
 * usunięte nastawy, usunięte wpisy i wpisy usuniętych nastawów. Włączony domyślnie
 * (config/packages/doctrine.yaml), więc repozytoria nie dopisują warunków `deletedAt IS NULL`.
 *
 * Wpis usuniętego nastawu nie ma własnego znacznika, dlatego warunek wpisu sprawdza też jego nastaw.
 */
final class SoftDeleteFilter extends SQLFilter
{
    private const BATCH_TABLE = 'batch';

    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return match ($targetEntity->getName()) {
            Batch::class => sprintf('%s.deleted_at IS NULL', $targetTableAlias),
            Entry::class => sprintf(
                '%1$s.deleted_at IS NULL AND %1$s.%2$s IN (SELECT id FROM %3$s WHERE deleted_at IS NULL)',
                $targetTableAlias,
                $targetEntity->getSingleAssociationJoinColumnName('batch'),
                self::BATCH_TABLE,
            ),
            default => '',
        };
    }
}
