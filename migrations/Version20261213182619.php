<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213182619 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabela stanu usług (service_status)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE service_status (service VARCHAR(20) NOT NULL, working BOOLEAN NOT NULL, detail CLOB NOT NULL, checked_at DATETIME NOT NULL, PRIMARY KEY (service))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE service_status');
    }
}
