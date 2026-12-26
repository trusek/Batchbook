<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * An entry has only a date (#73). The column stays DATETIME with midnight, because occurred_at was saved as
 * Europe/Warsaw wall time, so the date in the column's text is already the date in the app's time zone.
 */
final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Entry without a time: occurred_at truncated to midnight';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE entry SET occurred_at = date(occurred_at) || ' 00:00:00'");
    }

    public function down(Schema $schema): void
    {
        // The time is lost; after rolling back, entries stay at midnight, which the old code handles too.
    }
}
