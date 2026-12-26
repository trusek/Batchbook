<?php

namespace App\Doctrine;

use App\Entity\Batch;
use App\Entity\Entry;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Soft delete: every Doctrine query (DQL, findBy, count, loading relations) skips deleted batches, deleted entries
 * and entries of deleted batches. Enabled by default (config/packages/doctrine.yaml), so repositories do not add
 * `deletedAt IS NULL` conditions.
 *
 * An entry of a deleted batch has no marker of its own, so the entry condition also checks its batch.
 */
final class SoftDeleteFilter extends SQLFilter
{
    /** The filter has no access to the metadata of Batch, so the name must match its mapping. */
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
