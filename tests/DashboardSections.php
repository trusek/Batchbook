<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Odczyt sekcji pulpitu („Najbliższe plany”, „Ostatnia aktywność”) po ich nagłówku.
 *
 * @phpstan-require-extends AppWebTestCase
 */
trait DashboardSections
{
    /**
     * Brak sekcji to błąd testu, żeby nie wyglądał jak pusta lista.
     */
    private function feedEntries(Crawler $dashboard, string $heading): Crawler
    {
        $section = $dashboard->filter('main section')->reduce(
            static fn (Crawler $s): bool => trim($s->filter('h2')->text()) === $heading,
        );
        self::assertCount(1, $section, sprintf('Brak sekcji „%s” na pulpicie.', $heading));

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
     * @return list<array{string, bool}> notatka, czy wyróżniony jako zaległy
     */
    private function upcomingPlans(Crawler $dashboard): array
    {
        return $this->feedEntries($dashboard, 'Najbliższe plany')->each(static fn (Crawler $e): array => [
            self::feedNote($e),
            null !== $e->attr('data-overdue'),
        ]);
    }
}
