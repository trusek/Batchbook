<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Editing an entry from the open batch page. The page after a rejection has the journal too, so each helper checks the
 * outcome itself: otherwise a test whose data was rejected by validation would pass without checking anything.
 *
 * Fields: entry_edit[occurredAt|status|note], status: planned|done|cancelled.
 *
 * @phpstan-require-extends AppWebTestCase
 */
trait EntryEditing
{
    /**
     * @param array<string, string> $values
     *
     * @return Crawler batch page after saving
     */
    private function editEntry(string $note, array $values): Crawler
    {
        $this->openEntryEdit($note);
        $this->client->submitForm('Save', $values);
        self::assertResponseRedirects(null, 303, sprintf('Editing the entry "%s" should have succeeded.', $note));

        return $this->client->followRedirect();
    }

    /**
     * @param array<string, string> $values
     *
     * @return Crawler page with the form errors
     */
    private function editEntryExpectingRejection(string $note, array $values): Crawler
    {
        $this->openEntryEdit($note);
        $page = $this->client->submitForm('Save', $values);
        self::assertResponseStatusCodeSame(422, sprintf('Editing the entry "%s" should have been rejected.', $note));

        return $page;
    }
}
