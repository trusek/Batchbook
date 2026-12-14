<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261119202505 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabela nastawów (batch)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE batch (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, type VARCHAR(20) NOT NULL, start_date DATE DEFAULT NULL, description CLOB DEFAULT NULL, created_at DATETIME NOT NULL, deleted_at DATETIME DEFAULT NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE batch');
    }
}
