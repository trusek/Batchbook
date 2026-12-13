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
    /** Tabela nastawów; filtr nie ma dostępu do metadanych Batch, więc nazwa musi zgadzać się z jego mapowaniem. */
    private const BATCH_TABLE = 'batch';

    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return match ($targetEntity->getName()) {
            Batch::class => sprintf('%s.deleted_at IS NULL', $targetTableAlias),
            Entry::class => sprintf(
                '%1$s.deleted_at IS NULL AND EXISTS (SELECT 1 FROM %3$s soft_delete_batch'
                .' WHERE soft_delete_batch.id = %1$s.%2$s AND soft_delete_batch.deleted_at IS NULL)',
                $targetTableAlias,
                $targetEntity->getSingleAssociationJoinColumnName('batch'),
                self::BATCH_TABLE,
            ),
            default => '',
        };
    }
}
