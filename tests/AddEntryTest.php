<?php

namespace App\Tests;

final class AddEntryTest extends AppWebTestCase
{
    public function testEntryWithTodaysDateAppearsInJournal(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-15');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry('added 3 g of nutrient');

        self::assertSame([
            ['15.03.2026', 'added 3 g of nutrient'],
        ], $this->journal($crawler));
    }

    public function testFormAsksOnlyForDateDefaultingToTodayWithFocusOnNote(): void
    {
        $this->setNow('2026-03-18 09:41:37');
        $this->addBatch('Chokeberry wine');

        $crawler = $this->openBatch('Chokeberry wine');

        self::assertSame('2026-03-18', $crawler->filter('[name="entry[occurredAt]"]')->attr('value'));
        self::assertSame('date', $crawler->filter('[name="entry[occurredAt]"]')->attr('type'));
        self::assertCount(0, $crawler->filter('form[name="entry"] input[type="time"], form[name="entry"] input[type="datetime-local"]'));
        self::assertNotNull($crawler->filter('textarea[name="entry[note]"]')->attr('autofocus'));
    }

    /**
     * On a phone, a note with one row does not fit a longer entry (#74).
     */
    public function testNoteFieldShowsAtLeastFourRows(): void
    {
        $this->addBatch('Chokeberry wine');

        $crawler = $this->openBatch('Chokeberry wine');

        self::assertGreaterThanOrEqual(4, (int) $crawler->filter('textarea[name="entry[note]"]')->attr('rows'));
    }

    public function testEntrySavedWithDateOnlyLandsInJournalWithThatDate(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry('added sugar', '2026-03-08');

        self::assertSame([['08.03.2026', 'added sugar']], $this->journal($crawler));
        self::assertSame('2026-03-08', $crawler->filter('[data-entry-occurred-at]')->attr('datetime'));
    }

    public function testBackdatedEntryLandsInChronologicalPlace(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->addEntry('racked off the lees');

        $crawler = $this->addEntry('added sugar', '2026-03-08');

        self::assertSame([
            ['15.03.2026', 'racked off the lees'],
            ['08.03.2026', 'added sugar'],
            ['01.03.2026', 'started'],
        ], $this->journal($crawler));
    }

    public function testEntriesOfTheSameDayShowLaterAddedFirst(): void
    {
        $this->addBatch('Wheat beer', 'beer');
        $this->openBatch('Wheat beer');
        $this->addEntry('first', '2026-03-10');
        $this->setNow('2026-03-15 12:05');
        $this->addEntry('second', '2026-03-10');

        $crawler = $this->addEntry('third', '2026-03-10');

        self::assertSame(['third', 'second', 'first'], array_column($this->journal($crawler), 1));
    }

    public function testBatchWithoutStartDateAcceptsEntries(): void
    {
        $this->addBatch('Beer without a date', 'beer', '');
        $this->openBatch('Beer without a date');

        $crawler = $this->addEntry('pitched yeast', '2026-03-14');

        self::assertSame([['14.03.2026', 'pitched yeast']], $this->journal($crawler));
    }

    public function testBlankNoteIsRejectedWithErrorAtField(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry("  \n ");

        self::assertResponseStatusCodeSame(422);
        $noteRow = $crawler->filter('#entry_note')->ancestors()->first();
        self::assertStringContainsString('Enter a note.', $noteRow->text());
        self::assertSame([], $this->journal($this->openBatch('Chokeberry wine')));
    }

    public function testMissingDateIsRejected(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry('without a date', '');

        self::assertResponseStatusCodeSame(422);
        $dateRow = $crawler->filter('#entry_occurredAt')->ancestors()->first();
        self::assertStringContainsString('Enter the entry date.', $dateRow->text());
    }

    public function testNoteKeepsLineBreaks(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry("racked into a demijohn\nBlg 6");

        self::assertMatchesRegularExpression('#racked into a demijohn<br\s*/?>\s*Blg 6#', $crawler->filter('[data-entry-note]')->html());
    }
}
