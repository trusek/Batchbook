<?php

namespace App\Tests;

/**
 * Nastaw od razu z wpisami albo Planami.
 *
 * @phpstan-require-extends AppWebTestCase
 */
trait BatchesWithEntries
{
    /**
     * Zegar cofnięty na czas dodawania, bo z datą do dziś włącznie powstałby od razu zrobiony wpis, a nie Plan.
     *
     * @param array<string, string>|list<array{string, string}> $plans jak w addBatchWithEntries, daty od 02.03.2026
     *
     * @return string ścieżka strony nastawu, np. /nastawy/7
     */
    private function addPlans(string $batch, array $plans): string
    {
        $this->setNow('2026-03-01 12:00');
        $path = $this->addBatchWithEntries($batch, $plans);
        $this->setNow(self::DEFAULT_NOW);

        return $path;
    }

    /**
     * @param array<string, string>|list<array{string, string}> $entries data wpisu (rrrr-mm-dd) => notatka
     *                                                                     albo lista par [data, notatka]
     *
     * @return string ścieżka strony nastawu, np. /nastawy/7
     */
    private function addBatchWithEntries(string $name, array $entries): string
    {
        $this->addBatch($name);
        $this->openBatch($name);
        $path = $this->client->getRequest()->getPathInfo();

        foreach ($entries as $occurredAt => $note) {
            [$occurredAt, $note] = \is_array($note) ? $note : [(string) $occurredAt, $note];
            $this->addEntry($note, $occurredAt);
            self::assertResponseIsSuccessful();
        }

        return $path;
    }
}
