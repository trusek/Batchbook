<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Kernel;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Clock\Clock;

/**
 * Status wpisu (#92). Istniejące wpisy dostają go z daty, tak jak dotąd aplikacja odróżniała plan od dziennika,
 * więc po wdrożeniu nic się nie zmienia w tym, co widać. Także usunięte, żeby kolumna nie musiała dopuszczać NULL.
 * „Dziś” z zegara aplikacji, żeby test mógł go zamrozić.
 */
final class Version20261221130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Status wpisu: zrobiony do dziś włącznie, później zaplanowany';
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
