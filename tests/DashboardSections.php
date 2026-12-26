<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Reads the dashboard sections ("Upcoming plans", "Recent activity") by their heading.
 *
 * @phpstan-require-extends AppWebTestCase
 */
trait DashboardSections
{
    /**
     * A missing section is a test error, so that it does not look like an empty list.
     */
    private function feedEntries(Crawler $dashboard, string $heading): Crawler
    {
        $section = $dashboard->filter('main section')->reduce(
            static fn (Crawler $s): bool => trim($s->filter('h2')->text()) === $heading,
        );
        self::assertCount(1, $section, sprintf('No section "%s" on the dashboard.', $heading));

        return $section->filter('[data-feed-entry]');
    }

    /**
     * @return list<string>
     */
    private function feedNotes(Crawler $dashboard, string $heading): array
    {
        return $this->feedEntries($dashboard, $heading)->each(static fn (Crawler $e): string => self::feedNote($e));
    }

    private static function feedNote(Crawler $entry): string
    {
        return trim($entry->filter('[data-feed-note]')->text());
    }

    /**
     * @return list<array{string, bool}> note, whether highlighted as overdue
     */
    private function upcomingPlans(Crawler $dashboard): array
    {
        return $this->feedEntries($dashboard, 'Upcoming plans')->each(static fn (Crawler $e): array => [
            self::feedNote($e),
            null !== $e->attr('data-overdue'),
        ]);
    }
}
