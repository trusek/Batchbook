<?php

namespace App\Tests;

/**
 * Wpisy sprzed #73 mają godzinę; migracja zostawia im datę (czas ścienny Europe/Warsaw) i ucina godzinę.
 *
 * Wyjątek od testów tylko przez HTTP: wpisu z godziną nie da się już dodać przez aplikację, a po migracji
 * godzina nie jest nigdzie widoczna, więc stan przed i po ustawia i odczytuje SQL (dbal:run-sql).
 */
final class EntryDateMigrationTest extends AppWebTestCase
{
    private const MIGRATION = 'DoctrineMigrations\Version20261221120000';

    public function testKeepsDateOfExistingEntriesAndDropsTime(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('późny wieczór', '2026-03-14');
        $this->addEntry('rano', '2026-03-10');
        $this->sql("UPDATE entry SET occurred_at = '2026-03-14 23:59:00' WHERE note = 'późny wieczór'");
        $this->sql("UPDATE entry SET occurred_at = '2026-03-10 00:01:00' WHERE note = 'rano'");
        // Baza testowa ma już wszystkie migracje; bez tego execute odmówi zapisu wersji drugi raz.
        $this->sql(sprintf("DELETE FROM doctrine_migration_versions WHERE version = '%s'", self::MIGRATION));

        $result = $this->console(['command' => 'doctrine:migrations:execute', 'versions' => [self::MIGRATION], '--up' => true, '--no-interaction' => true]);

        self::assertSame(0, $result['exitCode'], $result['output'].$result['errorOutput']);
        $stored = $this->sql("SELECT note || '=' || occurred_at AS v FROM entry ORDER BY occurred_at");
        self::assertStringContainsString('rano=2026-03-10 00:00:00', $stored);
        self::assertStringContainsString('późny wieczór=2026-03-14 00:00:00', $stored);
        self::assertSame([['14.03.2026', 'późny wieczór'], ['10.03.2026', 'rano']], $this->journal($this->openBatch('Wino z aronii')));
    }

    private function sql(string $sql): string
    {
        $result = $this->console(['command' => 'dbal:run-sql', 'sql' => $sql]);
        self::assertSame(0, $result['exitCode'], $result['errorOutput']);

        return $result['output'];
    }
}
