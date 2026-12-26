<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Kernel;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Clock\Clock;

/**
 * Entry status (#92). Existing entries get it from the date, the way the app has told a plan from the journal so far,
 * so nothing visible changes after the deployment. Deleted ones too, so that the column does not have to allow NULL.
 * "Today" comes from the app's clock, so that a test can freeze it.
 */
final class Version20261221130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Entry status: done up to and including today, planned later';
    }

    public function up(Schema $schema): void
    {
        $tomorrow = Clock::get()->now()->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->modify('tomorrow');

        $this->addSql("ALTER TABLE entry ADD COLUMN status VARCHAR(255) DEFAULT 'done' NOT NULL");
        $this->addSql("UPDATE entry SET status = 'planned' WHERE occurred_at >= :tomorrow", ['tomorrow' => $tomorrow->format('Y-m-d H:i:s')]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE entry DROP COLUMN status');
    }
}
