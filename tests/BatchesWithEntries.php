<?php

namespace App\Tests;

/**
 * A batch created together with its entries or Plans.
 *
 * @phpstan-require-extends AppWebTestCase
 */
trait BatchesWithEntries
{
    /**
     * The clock is moved back while adding, because a date up to and including today would create a done entry, not a Plan.
     *
     * @param array<string, string>|list<array{string, string}> $plans as in addBatchWithEntries, dates from 02.03.2026
     *
     * @return string path of the batch page, e.g. /batches/7
     */
    private function addPlans(string $batch, array $plans): string
    {
        $this->setNow('2026-03-01 12:00');
        $path = $this->addBatchWithEntries($batch, $plans);
        $this->setNow(self::DEFAULT_NOW);

        return $path;
    }

    /**
     * @param array<string, string>|list<array{string, string}> $entries entry date (yyyy-mm-dd) => note
     *                                                                     or a list of [date, note] pairs
     *
     * @return string path of the batch page, e.g. /batches/7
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
