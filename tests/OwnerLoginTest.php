<?php

namespace App\Tests;

use App\Kernel;
use App\Owner\OwnerAuthenticator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Logowanie Właściciela (#68, ADR 0003): Gość tylko czyta, zmiany wymagają zalogowania (tu hasłem, Kluczem: SecurityKeyLoginTest).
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
        $this->addEntry('nastawiono', '2026-03-14');

        $dashboard = $this->logOut();

        self::assertSame('Pulpit', trim($dashboard->filter('main h1')->text()));
        self::assertCount(1, $this->sidebarItem($dashboard, 'Wino z aronii'));
        $this->assertNoWayToChange($dashboard);

        $batch = $this->openBatch('Wino z aronii');

        self::assertResponseIsSuccessful();
        self::assertSame('Aronia z cukrem', trim($batch->filter('[data-batch-description]')->text()));
        self::assertSame([['14.03.2026', 'nastawiono']], $this->journal($batch));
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
        $this->addEntry('nastawiono', '2026-03-14');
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
        self::assertSame([['14.03.2026', 'nastawiono']], $this->journal($page));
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
        $this->failLogIns(self::LOGIN_LIMIT);

        $page = $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('Retry-After', '900');
        self::assertSame('Za dużo nieudanych prób logowania. Spróbuj ponownie po 12:15.', trim($page->filter('[data-login-blocked]')->text()));
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Zaloguj'));

        $this->setNow('2026-03-15 12:15:01');
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testFailedAttemptsAndBlocksAreLoggedWithoutPassword(): void
    {
        $this->logOut();
        $password = 'haslo-nie-do-logowania';

        $this->failLogIns(self::LOGIN_LIMIT, $password);
        $this->logIn($password);

        self::assertResponseStatusCodeSame(429);
        $entries = $this->loginLogEntries();
        self::assertSame([
            ...array_fill(0, self::LOGIN_LIMIT, 'Nieudane logowanie.'),
            'Logowanie zablokowane.',
            'Odrzucone logowanie w trakcie blokady.',
        ], array_column($entries, 'message'));
        $blocks = array_column(\array_slice($entries, -2), 'context');
        self::assertSame(['2026-03-15T12:15:00+01:00', '2026-03-15T12:15:00+01:00'], array_column($blocks, 'until'), 'Koniec blokady w czasie lokalnym.');
        self::assertStringNotContainsString($password, $this->logContents());
    }

    /**
     * Np. formularz z karty otwartej przed zmianą APP_SECRET: to nie próba hasła, więc nie zbliża blokady.
     */
    public function testSubmitWithInvalidCsrfTokenIsNotAFailedAttempt(): void
    {
        $this->logOut();
        $this->failLogIns(self::LOGIN_LIMIT - 1);

        $this->client->request('GET', '/logowanie');
        $page = $this->client->submitForm('Zaloguj', ['login[password]' => 'niepoprawne-haslo', 'login[_token]' => 'zly-token']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringNotContainsString('Nieprawidłowe hasło.', $page->filter('main')->text());
        self::assertCount(0, $page->filter('[data-login-blocked]'));
        $messages = array_column($this->loginLogEntries(), 'message');
        self::assertSame(array_fill(0, self::LOGIN_LIMIT - 1, 'Nieudane logowanie.'), $messages);

        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testSuccessfulLoginAfterFourFailuresResetsCounter(): void
    {
        $this->logOut();
        $this->failLogIns(self::LOGIN_LIMIT - 1);

        $this->logIn(self::OWNER_PASSWORD);
        self::assertResponseRedirects('/', 303);
        $this->logOut();

        $this->failLogIns(self::LOGIN_LIMIT - 1);
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testBehindFunnelEachClientIpHasItsOwnLimit(): void
    {
        $this->logOut();
        $this->fromFunnelClient('203.0.113.7');
        $this->failLogIns(self::LOGIN_LIMIT);

        $this->fromFunnelClient('198.51.100.20');
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testClientIpHeaderFromOutsideLocalProxyIsIgnored(): void
    {
        $this->logOut();
        for ($attempt = 1; $attempt <= self::LOGIN_LIMIT; ++$attempt) {
            $this->throughHostPort('203.0.113.'.$attempt);
            $this->logIn('niepoprawne-haslo');
        }

        $this->throughHostPort('198.51.100.20');
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseStatusCodeSame(429);
    }

    /**
     * Z sieci domowej wszyscy mogą mieć jedno IP, więc czyjeś nieudane próby nie mogą wylogować Właściciela.
     */
    public function testBlockedIpKeepsRememberedOwnerLoggedIn(): void
    {
        $remembered = $this->client->getCookieJar()->get(OwnerAuthenticator::REMEMBER_ME_COOKIE);
        self::assertNotNull($remembered);
        $this->logOut();
        $this->failLogIns(self::LOGIN_LIMIT);

        $this->client->getCookieJar()->set($remembered);

        $this->assertOwnerControls($this->client->request('GET', '/'));
        $this->assertOwnerControls($this->client->request('GET', '/'));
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

        self::assertSame([['15.03.2026', 'nastawiono']], $this->journal($page));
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
     * Przeglądarka blokuje przekierowanie ze strony HTTPS na http:// (mixed content) i zostaje na stronie Właściciela (#131).
     */
    public function testLogOutThroughFunnelStaysOnHttps(): void
    {
        $this->client->request('GET', '/');
        $this->client->setServerParameter('REMOTE_ADDR', '127.0.0.1');
        $this->client->setServerParameter('HTTP_X_FORWARDED_PROTO', 'https');
        // Klient testowy wysyła Referer z http://, a ochrona CSRF porównuje pochodzenie razem z protokołem.
        $this->client->setServerParameter('HTTP_ORIGIN', 'https://localhost');

        $this->client->submitForm('Wyloguj');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseHeaderSame('Location', 'https://localhost/');
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('plainHttpRequests')]
    public function testLogOutOverPlainHttpStaysOnHttp(array $server): void
    {
        $this->client->request('GET', '/');
        $this->client->setServerParameters($server);

        $this->client->submitForm('Wyloguj');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseHeaderSame('Location', 'http://localhost/');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function plainHttpRequests(): iterable
    {
        yield 'zaufany adres bez nagłówka' => [['REMOTE_ADDR' => '127.0.0.1']];
        yield 'sieć domowa' => [['REMOTE_ADDR' => '192.168.1.50']];
        yield 'nagłówek z niezaufanego adresu' => [['REMOTE_ADDR' => '192.168.1.50', 'HTTP_X_FORWARDED_PROTO' => 'https']];
    }

    /**
     * Zalogowanie w setUp() o 15.03.2026 12:00; każda wizyta liczy 90 dni od nowa. Remember-me liczy dni po 24 godziny,
     * więc po zmianie czasu na letni (29.03) ciasteczko wygasa godzinę później w czasie ściennym.
     */
    public function testOwnerIsRemembered90DaysFromLastVisit(): void
    {
        $this->client->request('GET', '/');
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame(OwnerAuthenticator::REMEMBER_ME_COOKIE, $cookie->getName());
        self::assertSame('2026-06-13 13:00', $this->localTime($cookie->getExpiresTime()));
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

    public function testMissingBatchPageShowsOwnerAndGuestTheirSidebar(): void
    {
        $this->assertOwnerControls($this->client->request('GET', '/nastawy/999'));
        $this->assertBatchNotFoundPage();

        $this->logOut();

        $this->assertNoWayToChange($this->client->request('GET', '/nastawy/999'));
        $this->assertBatchNotFoundPage();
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

    private function failLogIns(int $count, string $password = 'niepoprawne-haslo'): void
    {
        for ($attempt = 1; $attempt <= $count; ++$attempt) {
            $this->logIn($password);
            self::assertResponseStatusCodeSame($attempt < self::LOGIN_LIMIT ? 422 : 429);
        }
    }

    private function fromFunnelClient(string $ip): void
    {
        $this->client->setServerParameter('REMOTE_ADDR', '127.0.0.1');
        $this->client->setServerParameter('HTTP_X_FORWARDED_FOR', $ip);
    }

    /**
     * Z sieci domowej przez port opublikowany na hoście połączenie przychodzi z adresu urządzenia, z dowolnym nagłówkiem.
     */
    private function throughHostPort(string $forwardedFor): void
    {
        $this->client->setServerParameter('REMOTE_ADDR', '192.168.1.50');
        $this->client->setServerParameter('HTTP_X_FORWARDED_FOR', $forwardedFor);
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
