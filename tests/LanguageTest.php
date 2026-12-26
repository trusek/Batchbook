<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The interface is in English; each visitor can switch to Polish, and APP_LOCALE sets the default and the language of Discord.
 */
final class LanguageTest extends AppWebTestCase
{
    public function testGuestSwitchesToPolishAndBackStayingOnTheSamePage(): void
    {
        $this->addBatch('Merlot');
        $this->logOut();
        $page = $this->openBatch('Merlot');
        self::assertSame('en', $page->filter('html')->attr('lang'));

        $page = $this->chooseLanguage('Polski');

        self::assertSame('pl', $page->filter('html')->attr('lang'));
        self::assertSame('Merlot', trim($page->filter('main h1')->text()));
        self::assertStringContainsString('Brak wpisów.', $page->filter('main')->text());
        self::assertSame('Dziennik nastawów', $page->filter('.brand')->text());
        self::assertCount(1, $page->selectLink('Zaloguj'));

        self::assertSame('en', $this->chooseLanguage('English')->filter('html')->attr('lang'));
    }

    public function testChosenLanguageIsRememberedForAYear(): void
    {
        $this->client->request('GET', '/');
        $this->chooseLanguage('Polski');

        $this->setNow('2027-03-14 12:00');

        self::assertSame('pl', $this->client->request('GET', '/')->filter('html')->attr('lang'));
    }

    public function testFormsAndTheirErrorsAreInPolish(): void
    {
        $this->client->request('GET', '/batches/new');
        $page = $this->chooseLanguage('Polski');
        self::assertSame('Nazwa', trim($page->filter('label[for="batch_name"]')->text()));
        self::assertSame(['Wino', 'Piwo'], $page->filter('#batch_type option')->each(static fn (Crawler $option): string => $option->text()));

        $page = $this->client->submitForm('Zapisz', ['batch[name]' => ' ']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Podaj nazwę nastawu.', $page->filter('main')->text());
    }

    /**
     * Its address accepts only POST, so returning to it would end in an error.
     */
    public function testSwitchingOnARejectedFormLeadsToTheDashboard(): void
    {
        $this->addBatch('Merlot');
        $this->openBatch('Merlot');
        $this->addEntry(' ');
        self::assertResponseStatusCodeSame(422);

        $this->client->submitForm('Polski');

        self::assertResponseRedirects('/', 303);
    }

    #[DataProvider('polishPlurals')]
    public function testEntryCountUsesPolishPluralForms(int $count, string $expected): void
    {
        $this->addBatch('Merlot');
        $this->openBatch('Merlot');
        for ($i = 0; $i < $count; ++$i) {
            $this->addEntry('note '.$i);
        }

        self::assertStringEndsWith('· '.$expected, trim($this->chooseLanguage('Polski')->filter('.batch-meta')->text()));
    }

    /**
     * @return iterable<array{int, string}>
     */
    public static function polishPlurals(): iterable
    {
        yield [1, '1 wpis'];
        yield [3, '3 wpisy'];
        yield [5, '5 wpisów'];
        yield [12, '12 wpisów'];
    }

    public function testAppLocaleIsTheDefaultLanguageUntilAVisitorChooses(): void
    {
        $this->withAppLocale('pl');

        self::assertSame('pl', $this->client->request('GET', '/')->filter('html')->attr('lang'));
        self::assertSame('en', $this->chooseLanguage('English')->filter('html')->attr('lang'));
    }

    public function testUnknownLanguagesFallBackToEnglish(): void
    {
        $this->withAppLocale('de');

        self::assertSame('en', $this->client->request('GET', '/')->filter('html')->attr('lang'));
        $this->client->request('POST', '/language/de');
        self::assertResponseStatusCodeSame(404);
    }

    public function testReminderIsInTheLanguageOfAppLocaleButCommandOutputIsInEnglish(): void
    {
        $this->addBatch('Merlot');
        $this->openBatch('Merlot');
        $this->addEntry('zlać', '2026-03-16');
        $this->withAppLocale('pl');

        $result = $this->console(['command' => 'app:reminders:send', '--date' => '2026-03-15']);

        self::assertStringContainsString('reminder sent', $result['output']);
        self::assertStringStartsWith("**Jutro** (pn 16.03)\n", $this->webhookMessages()[0]);
    }

    public function testServiceHealthCheckedInOneLanguageIsReadInAnother(): void
    {
        $this->backupRan('2026-03-01T03:00:00+0100', 'ok', 'saved app-20260301-030000.db');
        $this->console(['command' => 'app:health:check', '--dry-run' => true]);

        $english = $this->client->request('GET', '/health')->filter('[data-health-detail]')->first()->text();
        $polish = $this->chooseLanguage('Polski')->filter('[data-health-detail]')->first()->text();

        self::assertStringStartsWith('The last backup was on 01.03.2026 03:00, more than a day ago', $english);
        self::assertStringStartsWith('Ostatnia kopia była 01.03.2026 03:00, ponad dobę temu', $polish);
    }

    #[DataProvider('polishAddresses')]
    public function testOldPolishAddressesRedirectPermanently(string $old, string $new): void
    {
        $this->client->request('GET', $old);

        self::assertResponseRedirects($new, 301);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function polishAddresses(): iterable
    {
        yield ['/nastawy/nowy', '/batches/new'];
        yield ['/nastawy/12', '/batches/12'];
        yield ['/nastawy/12/edycja', '/batches/12/edit'];
        yield ['/wpisy/7/edycja', '/entries/7/edit'];
        yield ['/stan-uslug', '/health'];
        yield ['/logowanie', '/login'];
    }
}
