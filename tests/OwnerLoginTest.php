<?php

namespace App\Tests;

use App\Kernel;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Logowanie Właściciela (#68, ADR 0003): Gość tylko czyta, zmiany wymagają zalogowania samym hasłem.
 *
 * Każdy test zaczyna jako zalogowany Właściciel (AppWebTestCase), więc dane przygotowuje zwykłymi formularzami,
 * a potem przechodzi na Gościa przez logOut().
 */
final class OwnerLoginTest extends AppWebTestCase
{
    public function testGuestReadsDashboardBatchAndJournalWithoutAnyWayToChangeThem(): void
    {
        $this->addBatch('Wino z aronii', description: 'Aronia z cukrem');
        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawiono', '2026-03-14T10:00');

        $dashboard = $this->logOut();

        self::assertSame('Pulpit', trim($dashboard->filter('main h1')->text()));
        self::assertCount(1, $this->sidebarItem($dashboard, 'Wino z aronii'));
        $this->assertNoWayToChange($dashboard);

        $batch = $this->openBatch('Wino z aronii');

        self::assertResponseIsSuccessful();
        self::assertSame('Aronia z cukrem', trim($batch->filter('[data-batch-description]')->text()));
        self::assertSame([['14.03.2026 10:00', 'nastawiono']], $this->journal($batch));
        $this->assertNoWayToChange($batch);
        self::assertCount(0, $batch->filter('main form'), 'Gość nie ma formularza nowego wpisu.');
    }

    public function testGuestOpeningBatchEditLogsInAndReturnsThere(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatchEdit('Wino z aronii');
        $editPath = $this->client->getRequest()->getRequestUri();
        $this->logOut();

        $this->client->request('GET', $editPath);

        self::assertResponseRedirects('/logowanie?powrot='.$editPath, 303);
        $login = $this->client->followRedirect();
        self::assertSame('Logowanie', trim($login->filter('main h1')->text()));

        $this->client->submitForm('Zaloguj', ['login[password]' => self::OWNER_PASSWORD]);

        self::assertResponseRedirects($editPath, 303);
        $edit = $this->client->followRedirect();
        self::assertSame('Wino z aronii', $edit->filter('#batch_name')->attr('value'));
    }

    public function testGuestOpeningEntryEditLogsInAndReturnsThere(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawiono');
        $this->openEntryEdit('nastawiono');
        $editPath = $this->client->getRequest()->getRequestUri();
        $this->logOut();

        $this->client->request('GET', $editPath);
        $this->client->followRedirect();
        $this->client->submitForm('Zaloguj', ['login[password]' => self::OWNER_PASSWORD]);
        self::assertResponseRedirects($editPath, 303);
        $edit = $this->client->followRedirect();

        self::assertSame('nastawiono', trim($edit->filter('#entry_edit_note')->text()));
    }

    public function testLoginLinkInSidebarReturnsToTheOpenedPage(): void
    {
        $this->addBatch('Wino z aronii');
        $this->logOut();
        $batch = $this->openBatch('Wino z aronii');
        $batchPath = $this->client->getRequest()->getRequestUri();

        $this->client->click($batch->filter('aside')->selectLink('Zaloguj')->link());
        $this->client->submitForm('Zaloguj', ['login[password]' => self::OWNER_PASSWORD]);

        self::assertResponseRedirects($batchPath, 303);
    }

    public function testReturnAddressOutsideTheAppLeadsToDashboard(): void
    {
        $this->logOut();

        // Przeglądarka usuwa z adresu tabulator i znaki nowej linii, więc „/\t/zly.example” to dla niej „//zly.example”.
        foreach (['https://zly.example/', '//zly.example/', '/\\zly.example/', "/\t/zly.example/", "/\n/zly.example/", "/\r/zly.example/", "/ok\n"] as $target) {
            $this->logIn(from: '/logowanie?powrot='.rawurlencode($target));

            self::assertResponseRedirects('/', 303, rawurlencode($target));
            $this->logOut();
        }
    }

    /**
     * Formularze z ważnymi tokenami CSRF pobrane jako Właściciel, a wysłane po wylogowaniu: tak wygląda POST Gościa,
     * który podejrzał formularz albo wysyła go z karty otwartej przed wylogowaniem.
     */
    public function testGuestPostsChangeNothingAndSendNothing(): void
    {
        $this->addBatch('Wino z aronii');
        $batch = $this->openBatch('Wino z aronii');
        $this->addEntry('nastawiono', '2026-03-14T10:00');
        $forms = [
            'nowy nastaw' => $this->client->request('GET', '/nastawy/nowy')->selectButton('Zapisz')->form(['batch[name]' => 'Obcy nastaw']),
            'nowy wpis' => $batch->selectButton('Dodaj')->form(['entry[note]' => 'obcy wpis']),
            'zgłoszenie uwagi' => $batch->selectButton('Wyślij zgłoszenie')->form(['feedback[title]' => 'Spam']),
        ];
        $edit = $this->openBatchEdit('Wino z aronii');
        $forms['edycja nastawu'] = $edit->selectButton('Zapisz')->form(['batch[name]' => 'Zmienione']);
        $forms['usunięcie nastawu'] = $edit->selectButton('Usuń nastaw')->form();
        $this->openBatch('Wino z aronii');
        $entryEdit = $this->openEntryEdit('nastawiono');
        $forms['edycja wpisu'] = $entryEdit->selectButton('Zapisz')->form(['entry_edit[note]' => 'zmieniony']);
        $forms['usunięcie wpisu'] = $entryEdit->selectButton('Usuń wpis')->form();
        $forms['sprawdzenie stanu usług'] = $this->client->request('GET', '/stan-uslug')->selectButton('Sprawdź teraz')->form();
        $this->logOut();

        foreach ($forms as $name => $form) {
            $this->client->submit($form);

            self::assertResponseRedirects('/logowanie', 303, $name);
        }

        $this->logIn();
        $page = $this->openBatch('Wino z aronii');
        self::assertSame(['Wino z aronii'], array_keys($this->sidebar($page)));
        self::assertSame([['14.03.2026 10:00', 'nastawiono']], $this->journal($page));
        self::assertSame([], $this->gitHubRequests(), 'Ani zgłoszenia, ani sprawdzenia tokena.');
        self::assertStringContainsString('Jeszcze nie sprawdzano.', $this->client->request('GET', '/stan-uslug')->filter('main')->text());
    }

    public function testWrongPasswordDoesNotLogIn(): void
    {
        $this->logOut();

        $page = $this->logIn('haslo-wlasciciela ');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Nieprawidłowe hasło.', $page->filter('main')->text());
        self::assertStringNotContainsString('haslo-wlasciciela', $page->html(), 'Wpisane hasło nie wraca w formularzu.');
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Zaloguj'));
    }

    public function testLoginIsBlockedAfterFiveFailuresUntilWindowEnds(): void
    {
        $this->logOut();

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->logIn('niepoprawne-haslo');
            self::assertResponseStatusCodeSame($attempt < 4 ? 422 : 429);
        }

        $page = $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('Retry-After', '900');
        self::assertSame('Za dużo nieudanych prób logowania. Spróbuj ponownie po 12:15.', trim($page->filter('[data-login-blocked]')->text()));
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Zaloguj'));

        $this->setNow('2026-03-15 12:15:00');
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testFailedAttemptsAndBlocksAreLoggedWithoutPassword(): void
    {
        $this->logOut();
        $password = 'haslo-nie-do-logowania';

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->logIn($password);
            self::assertResponseStatusCodeSame($attempt < 4 ? 422 : 429);
        }
        $this->logIn($password);

        self::assertResponseStatusCodeSame(429);
        $entries = array_values(array_filter($this->logEntries(), static fn (array $entry): bool => 'login' === $entry['channel']));
        self::assertCount(7, $entries);
        self::assertCount(5, array_filter($entries, static fn (array $entry): bool => 'Login failed.' === $entry['message']));
        self::assertCount(1, array_filter($entries, static fn (array $entry): bool => 'Login blocked.' === $entry['message']));
        self::assertCount(1, array_filter($entries, static fn (array $entry): bool => 'Login rejected while blocked.' === $entry['message']));
        self::assertStringNotContainsString($password, $this->logContents());
    }

    public function testSuccessfulLoginAfterFourFailuresResetsCounter(): void
    {
        $this->logOut();
        for ($attempt = 0; $attempt < 4; ++$attempt) {
            $this->logIn('niepoprawne-haslo');
            self::assertResponseStatusCodeSame(422);
        }

        $this->logIn(self::OWNER_PASSWORD);
        self::assertResponseRedirects('/', 303);
        $this->logOut();

        for ($attempt = 0; $attempt < 4; ++$attempt) {
            $this->logIn('niepoprawne-haslo');
            self::assertResponseStatusCodeSame(422);
        }
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testWithEmptyHashNoPasswordLogsIn(): void
    {
        $this->logOut();
        $this->withOwnerPasswordHash('');

        foreach ([self::OWNER_PASSWORD, ''] as $password) {
            $page = $this->logIn($password);

            self::assertResponseStatusCodeSame(422);
            self::assertStringContainsString('Logowanie nie jest skonfigurowane', $page->filter('main')->text());
            self::assertCount(0, $page->filter('[aria-invalid="true"]'), 'Brak hasha opisuje jeden komunikat, bez drugiego przy polu.');
        }
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Zaloguj'));
    }

    public function testOwnerSeesEverythingAndLogOutGivesGuestView(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $page = $this->addEntry('nastawiono');

        self::assertSame([['15.03.2026 12:00', 'nastawiono']], $this->journal($page));
        $this->assertOwnerControls($page);
        self::assertCount(1, $page->filter('main h1')->selectLink('Edytuj nastaw'));
        self::assertCount(1, $this->entryWithNote($page, 'nastawiono')->selectLink('Edytuj wpis'));

        $page = $this->logOut();

        $this->assertNoWayToChange($page);
        $this->assertNoWayToChange($this->openBatch('Wino z aronii'));

        $this->logIn();
        $this->assertOwnerControls($this->openBatch('Wino z aronii'));
    }

    /**
     * Zalogowanie w setUp() o 15.03.2026 12:00; każda wizyta liczy 90 dni od nowa.
     */
    public function testOwnerIsRemembered90DaysFromLastVisit(): void
    {
        $this->client->request('GET', '/');
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame('wlasciciel', $cookie->getName());
        self::assertSame('2026-06-13 12:00', $this->localTime($cookie->getExpiresTime()));
        self::assertTrue($cookie->isHttpOnly());

        $this->setNow('2026-06-13 11:59');
        $this->assertOwnerControls($this->client->request('GET', '/'));

        $this->setNow('2026-09-11 11:58');
        $this->assertOwnerControls($this->client->request('GET', '/'));

        $this->setNow('2026-12-10 11:59');
        $this->assertNoWayToChange($this->client->request('GET', '/'));
    }

    public function testNewPasswordHashLogsOutEveryDevice(): void
    {
        $this->withOwnerPasswordHash(password_hash('nowe-haslo', \PASSWORD_BCRYPT, ['cost' => 4]));

        $this->assertNoWayToChange($this->client->request('GET', '/'));

        $this->logIn();
        self::assertResponseStatusCodeSame(422);
        $this->logIn('nowe-haslo');
        $this->assertOwnerControls($this->client->followRedirect());
    }

    public function testPagesAreNotIndexed(): void
    {
        $this->addBatch('Wino z aronii');
        $this->logOut();

        foreach (['/', '/nastawy/1', '/logowanie', '/nastawy/999'] as $url) {
            $page = $this->client->request('GET', $url);

            self::assertSame('noindex, nofollow', $page->filter('head meta[name="robots"]')->attr('content'), $url);
        }

        $this->client->request('GET', '/robots.txt');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertSame("User-agent: *\nDisallow: /\n", $this->client->getResponse()->getContent());
    }

    private function localTime(int $timestamp): string
    {
        return (new \DateTimeImmutable('@'.$timestamp))->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('Y-m-d H:i');
    }

    /**
     * Pasek boczny Właściciela.
     */
    private function assertOwnerControls(Crawler $page): void
    {
        $sidebar = $page->filter('aside');
        self::assertCount(1, $sidebar->selectLink('+ Nowy nastaw'));
        self::assertCount(1, $sidebar->selectButton('Zgłoś uwagę'));
        self::assertCount(1, $sidebar->selectButton('Wyloguj'));
        self::assertCount(1, $sidebar->filter('[data-health-dot]'));
        self::assertCount(0, $sidebar->selectLink('Zaloguj'));
    }

    /**
     * Ani przycisków zapisu, ani „Zgłoś uwagę”, ani niczego ze Stanu usług.
     */
    private function assertNoWayToChange(Crawler $page): void
    {
        foreach (['+ Nowy nastaw', 'Dodaj nastaw', 'Edytuj nastaw', 'Usuń nastaw', 'Edytuj wpis', 'Usuń wpis', 'Zobacz, co poprawić', 'Sprawdź stan usług'] as $link) {
            self::assertCount(0, $page->selectLink($link), sprintf('Gość widzi „%s”.', $link));
        }
        foreach (['Zgłoś uwagę', 'Dodaj', 'Wyloguj'] as $button) {
            self::assertCount(0, $page->selectButton($button), sprintf('Gość widzi przycisk „%s”.', $button));
        }
        self::assertCount(0, $page->filter('[data-feedback-dialog]'));
        self::assertCount(0, $page->filter('[data-health-dot], [data-health-notice]'));
        self::assertCount(0, $page->filter('a[href="/stan-uslug"]'));
        self::assertCount(1, $page->filter('aside')->selectLink('Zaloguj'));
    }
}
