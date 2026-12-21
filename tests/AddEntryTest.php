<?php

namespace App\Tests;

final class AddEntryTest extends AppWebTestCase
{
    public function testEntryWithTodaysDateAppearsInJournal(): void
    {
        $this->addBatch('Wino z aronii', 'wine', '2026-03-15');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('dodano 3 g pożywki');

        self::assertSame([
            ['15.03.2026', 'dodano 3 g pożywki'],
        ], $this->journal($crawler));
    }

    public function testFormAsksOnlyForDateDefaultingToTodayWithFocusOnNote(): void
    {
        $this->setNow('2026-03-18 09:41:37');
        $this->addBatch('Wino z aronii');

        $crawler = $this->openBatch('Wino z aronii');

        self::assertSame('2026-03-18', $crawler->filter('[name="entry[occurredAt]"]')->attr('value'));
        self::assertSame('date', $crawler->filter('[name="entry[occurredAt]"]')->attr('type'));
        self::assertCount(0, $crawler->filter('form[name="entry"] input[type="time"], form[name="entry"] input[type="datetime-local"]'));
        self::assertNotNull($crawler->filter('textarea[name="entry[note]"]')->attr('autofocus'));
    }

    /**
     * Na telefonie notatka z jednym wierszem nie mieści dłuższego wpisu (#74).
     */
    public function testNoteFieldShowsAtLeastFourRows(): void
    {
        $this->addBatch('Wino z aronii');

        $crawler = $this->openBatch('Wino z aronii');

        self::assertGreaterThanOrEqual(4, (int) $crawler->filter('textarea[name="entry[note]"]')->attr('rows'));
    }

    public function testEntrySavedWithDateOnlyLandsInJournalWithThatDate(): void
    {
        $this->addBatch('Wino z aronii', 'wine', '2026-03-01');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('dodano cukier', '2026-03-08');

        self::assertSame([['08.03.2026', 'dodano cukier']], $this->journal($crawler));
        self::assertSame('2026-03-08', $crawler->filter('[data-entry-occurred-at]')->attr('datetime'));
    }

    public function testBackdatedEntryLandsInChronologicalPlace(): void
    {
        $this->addBatch('Wino z aronii', 'wine', '2026-03-01');
        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawiono', '2026-03-01');
        $this->addEntry('zlano znad osadu');

        $crawler = $this->addEntry('dodano cukier', '2026-03-08');

        self::assertSame([
            ['15.03.2026', 'zlano znad osadu'],
            ['08.03.2026', 'dodano cukier'],
            ['01.03.2026', 'nastawiono'],
        ], $this->journal($crawler));
    }

    public function testEntriesOfTheSameDayShowLaterAddedFirst(): void
    {
        $this->addBatch('Piwo pszeniczne', 'beer');
        $this->openBatch('Piwo pszeniczne');
        $this->addEntry('pierwszy', '2026-03-10');
        $this->setNow('2026-03-15 12:05');
        $this->addEntry('drugi', '2026-03-10');

        $crawler = $this->addEntry('trzeci', '2026-03-10');

        self::assertSame(['trzeci', 'drugi', 'pierwszy'], array_column($this->journal($crawler), 1));
    }

    public function testBatchWithoutStartDateAcceptsEntries(): void
    {
        $this->addBatch('Piwo bez daty', 'beer', '');
        $this->openBatch('Piwo bez daty');

        $crawler = $this->addEntry('zadano drożdże', '2026-03-14');

        self::assertSame([['14.03.2026', 'zadano drożdże']], $this->journal($crawler));
    }

    public function testBlankNoteIsRejectedWithErrorAtField(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry("  \n ");

        self::assertResponseStatusCodeSame(422);
        $noteRow = $crawler->filter('#entry_note')->ancestors()->first();
        self::assertStringContainsString('Wpisz notatkę.', $noteRow->text());
        self::assertSame([], $this->journal($this->openBatch('Wino z aronii')));
    }

    public function testMissingDateIsRejected(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('bez daty', '');

        self::assertResponseStatusCodeSame(422);
        $dateRow = $crawler->filter('#entry_occurredAt')->ancestors()->first();
        self::assertStringContainsString('Podaj datę wpisu.', $dateRow->text());
    }

    public function testNoteKeepsLineBreaks(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry("zlano do balonu\nBlg 6");

        self::assertMatchesRegularExpression('#zlano do balonu<br\s*/?>\s*Blg 6#', $crawler->filter('[data-entry-note]')->html());
    }
}
