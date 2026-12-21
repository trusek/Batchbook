<?php

namespace App\Tests;

/**
 * Wpisy sprzed statusu (#92) dostają go z daty: do dziś włącznie (dzień w Polsce w chwili migracji) zrobione,
 * później zaplanowane, żeby po wdrożeniu plany i dziennik wyglądały tak samo jak przed nim.
 *
 * Wyjątek od testów tylko przez HTTP: wpisu bez statusu nie da się dodać przez aplikację, więc stan przed i po
 * ustawia i odczytuje SQL (dbal:run-sql), a migrację cofa i powtarza polecenie migracji.
 */
final class EntryStatusMigrationTest extends AppWebTestCase
{
    private const MIGRATION = 'DoctrineMigrations\Version20261221130000';

    public function testEntriesUpToTodayAreDoneAndLaterArePlannedIncludingDeletedOnes(): void
    {
        // W Polsce już 16 marca, w UTC jeszcze 15: migracja licząca dzień w UTC uznałaby dzisiejszy wpis za plan.
        $this->setNow('2026-03-16 00:30');
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('wczoraj', '2026-03-15');
        $this->addEntry('dziś', '2026-03-16');
        $this->addEntry('jutro', '2026-03-17');
        $this->addEntry('usunięty plan', '2026-03-18');
        $this->deleteEntry('usunięty plan');
        $this->migrate('--down');

        $this->migrate('--up');

        self::assertSame(
            ['dziś=done', 'jutro=planned', 'usunięty plan=planned', 'wczoraj=done'],
            $this->sqlColumn("SELECT note || '=' || status AS v FROM entry ORDER BY note"),
        );
    }

    private function migrate(string $direction): void
    {
        $result = $this->console(['command' => 'doctrine:migrations:execute', 'versions' => [self::MIGRATION], $direction => true, '--no-interaction' => true]);
        self::assertSame(0, $result['exitCode'], $result['output'].$result['errorOutput']);
    }

    /**
     * @return list<string>
     */
    private function sqlColumn(string $sql): array
    {
        $result = $this->console(['command' => 'dbal:run-sql', 'sql' => $sql]);
        self::assertSame(0, $result['exitCode'], $result['errorOutput']);
        preg_match_all('/^\s*(\S.*?=\w+)\s*$/mu', $result['output'], $matches);

        return $matches[1];
    }
}
