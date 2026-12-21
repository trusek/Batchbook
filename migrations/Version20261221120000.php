<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Wpis ma samą datę (#73). Kolumna zostaje DATETIME z północą, bo occurred_at zapisywano jako czas ścienny
 * Europe/Warsaw, więc data z tekstu kolumny to już data w strefie aplikacji.
 */
final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Wpis bez godziny: occurred_at ucięte do północy';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE entry SET occurred_at = date(occurred_at) || ' 00:00:00'");
    }

    public function down(Schema $schema): void
    {
        // Godzina przepadła; po cofnięciu wpisy zostają o północy, co stary kod też obsługuje.
    }
}
