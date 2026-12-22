<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Edycja wpisu z otwartej strony nastawu. Strona po odrzuceniu też ma dziennik, więc każdy pomocnik sam sprawdza wynik:
 * inaczej test, którego dane odrzuciła walidacja, przechodziłby, niczego nie sprawdzając.
 *
 * Pola: entry_edit[occurredAt|status|note], status: planned|done|cancelled.
 *
 * @phpstan-require-extends AppWebTestCase
 */
trait EntryEditing
{
    /**
     * @param array<string, string> $values
     *
     * @return Crawler strona nastawu po zapisie
     */
    private function editEntry(string $note, array $values): Crawler
    {
        $this->openEntryEdit($note);
        $this->client->submitForm('Zapisz', $values);
        self::assertResponseRedirects(null, 303, sprintf('Edycja wpisu „%s” miała się udać.', $note));

        return $this->client->followRedirect();
    }

    /**
     * @param array<string, string> $values
     *
     * @return Crawler strona z błędami formularza
     */
    private function editEntryExpectingRejection(string $note, array $values): Crawler
    {
        $this->openEntryEdit($note);
        $page = $this->client->submitForm('Zapisz', $values);
        self::assertResponseStatusCodeSame(422, sprintf('Edycja wpisu „%s” miała zostać odrzucona.', $note));

        return $page;
    }
}
