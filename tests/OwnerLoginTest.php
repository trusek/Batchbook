<?php

namespace App\Tests;

use App\Kernel;
use App\Owner\OwnerAuthenticator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Owner login (#68, ADR 0003): a Guest only reads, changes require logging in (here with the password, with the
 * Security Key: SecurityKeyLoginTest).
 *
 * Every test starts as the logged-in Owner (AppWebTestCase), so it prepares data with the ordinary forms
 * and then switches to a Guest through logOut().
 */
final class OwnerLoginTest extends AppWebTestCase
{
    public function testGuestReadsDashboardBatchAndJournalWithoutAnyWayToChangeThem(): void
    {
        $this->addBatch('Chokeberry wine', description: 'Chokeberries with sugar');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-14');

        $dashboard = $this->logOut();

        self::assertSame('Dashboard', trim($dashboard->filter('main h1')->text()));
        self::assertCount(1, $this->sidebarItem($dashboard, 'Chokeberry wine'));
        $this->assertNoWayToChange($dashboard);

        $batch = $this->openBatch('Chokeberry wine');

        self::assertResponseIsSuccessful();
        self::assertSame('Chokeberries with sugar', trim($batch->filter('[data-batch-description]')->text()));
        self::assertSame([['14.03.2026', 'started']], $this->journal($batch));
        $this->assertNoWayToChange($batch);
        self::assertCount(0, $batch->filter('main form'), 'The Guest has no new entry form.');
    }

    public function testGuestOpeningBatchEditLogsInAndReturnsThere(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatchEdit('Chokeberry wine');
        $editPath = $this->client->getRequest()->getRequestUri();
        $this->logOut();

        $this->client->request('GET', $editPath);

        self::assertResponseRedirects('/login?return_to='.$editPath, 303);
        $login = $this->client->followRedirect();
        self::assertSame('Login', trim($login->filter('main h1')->text()));

        $this->client->submitForm('Log in', ['login[password]' => self::OWNER_PASSWORD]);

        self::assertResponseRedirects($editPath, 303);
        $edit = $this->client->followRedirect();
        self::assertSame('Chokeberry wine', $edit->filter('#batch_name')->attr('value'));
    }

    public function testGuestOpeningEntryEditLogsInAndReturnsThere(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started');
        $this->openEntryEdit('started');
        $editPath = $this->client->getRequest()->getRequestUri();
        $this->logOut();

        $this->client->request('GET', $editPath);
        $this->client->followRedirect();
        $this->client->submitForm('Log in', ['login[password]' => self::OWNER_PASSWORD]);
        self::assertResponseRedirects($editPath, 303);
        $edit = $this->client->followRedirect();

        self::assertSame('started', trim($edit->filter('#entry_edit_note')->text()));
    }

    public function testLoginLinkInSidebarReturnsToTheOpenedPage(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->logOut();
        $batch = $this->openBatch('Chokeberry wine');
        $batchPath = $this->client->getRequest()->getRequestUri();

        $this->client->click($batch->filter('aside')->selectLink('Log in')->link());
        $this->client->submitForm('Log in', ['login[password]' => self::OWNER_PASSWORD]);

        self::assertResponseRedirects($batchPath, 303);
    }

    public function testReturnAddressOutsideTheAppLeadsToDashboard(): void
    {
        $this->logOut();

        // The browser strips tabs and newlines from an address, so to it "/\t/evil.example" is "//evil.example".
        foreach (['https://evil.example/', '//evil.example/', '/\\evil.example/', "/\t/evil.example/", "/\n/evil.example/", "/\r/evil.example/", "/ok\n"] as $target) {
            $this->logIn(from: '/login?return_to='.rawurlencode($target));

            self::assertResponseRedirects('/', 303, rawurlencode($target));
            $this->logOut();
        }
    }

    /**
     * Forms with valid CSRF tokens fetched as the Owner and submitted after logging out: this is what a POST looks like
     * from a Guest who peeked at the form or submits it from a tab opened before logging out.
     */
    public function testGuestPostsChangeNothingAndSendNothing(): void
    {
        $this->addBatch('Chokeberry wine');
        $batch = $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-14');
        $forms = [
            'new batch' => $this->client->request('GET', '/batches/new')->selectButton('Save')->form(['batch[name]' => 'Foreign batch']),
            'new entry' => $batch->selectButton('Add')->form(['entry[note]' => 'foreign entry']),
            'feedback report' => $batch->selectButton('Send report')->form(['feedback[title]' => 'Spam']),
        ];
        $edit = $this->openBatchEdit('Chokeberry wine');
        $forms['batch edit'] = $edit->selectButton('Save')->form(['batch[name]' => 'Changed']);
        $forms['batch deletion'] = $edit->selectButton('Delete batch')->form();
        $this->openBatch('Chokeberry wine');
        $entryEdit = $this->openEntryEdit('started');
        $forms['entry edit'] = $entryEdit->selectButton('Save')->form(['entry_edit[note]' => 'changed']);
        $forms['entry deletion'] = $entryEdit->selectButton('Delete entry')->form();
        $forms['service health check'] = $this->client->request('GET', '/health')->selectButton('Check now')->form();
        $this->logOut();

        foreach ($forms as $name => $form) {
            $this->client->submit($form);

            self::assertResponseRedirects('/login', 303, $name);
        }

        $this->logIn();
        $page = $this->openBatch('Chokeberry wine');
        self::assertSame(['Chokeberry wine'], array_keys($this->sidebar($page)));
        self::assertSame([['14.03.2026', 'started']], $this->journal($page));
        self::assertSame([], $this->gitHubRequests(), 'Neither a report nor a token check.');
        self::assertStringContainsString('Not checked yet.', $this->client->request('GET', '/health')->filter('main')->text());
    }

    public function testWrongPasswordDoesNotLogIn(): void
    {
        $this->logOut();

        $page = $this->logIn('haslo-wlasciciela ');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Incorrect password.', $page->filter('main')->text());
        self::assertStringNotContainsString('haslo-wlasciciela', $page->html(), 'The typed password does not come back in the form.');
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Log in'));
    }

    public function testLoginIsBlockedAfterFiveFailuresUntilWindowEnds(): void
    {
        $this->logOut();
        $this->failLogIns(self::LOGIN_LIMIT);

        $page = $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('Retry-After', '900');
        self::assertSame('Too many failed login attempts. Try again after 12:15.', trim($page->filter('[data-login-blocked]')->text()));
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Log in'));

        $this->setNow('2026-03-15 12:15:01');
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testFailedAttemptsAndBlocksAreLoggedWithoutPassword(): void
    {
        $this->logOut();
        $password = 'not-the-login-password';

        $this->failLogIns(self::LOGIN_LIMIT, $password);
        $this->logIn($password);

        self::assertResponseStatusCodeSame(429);
        $entries = $this->loginLogEntries();
        self::assertSame([
            ...array_fill(0, self::LOGIN_LIMIT, 'Failed login.'),
            'Login blocked.',
            'Login rejected during the block.',
        ], array_column($entries, 'message'));
        $blocks = array_column(\array_slice($entries, -2), 'context');
        self::assertSame(['2026-03-15T12:15:00+01:00', '2026-03-15T12:15:00+01:00'], array_column($blocks, 'until'), 'The end of the block in local time.');
        self::assertStringNotContainsString($password, $this->logContents());
    }

    /**
     * E.g. a form from a tab opened before APP_SECRET changed: it is not a password attempt, so it does not bring the block closer.
     */
    public function testSubmitWithInvalidCsrfTokenIsNotAFailedAttempt(): void
    {
        $this->logOut();
        $this->failLogIns(self::LOGIN_LIMIT - 1);

        $this->client->request('GET', '/login');
        $page = $this->client->submitForm('Log in', ['login[password]' => 'wrong-password', 'login[_token]' => 'bad-token']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringNotContainsString('Incorrect password.', $page->filter('main')->text());
        self::assertCount(0, $page->filter('[data-login-blocked]'));
        $messages = array_column($this->loginLogEntries(), 'message');
        self::assertSame(array_fill(0, self::LOGIN_LIMIT - 1, 'Failed login.'), $messages);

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
            $this->logIn('wrong-password');
        }

        $this->throughHostPort('198.51.100.20');
        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseStatusCodeSame(429);
    }

    /**
     * On the home network everyone may share one IP, so someone's failed attempts must not log the Owner out.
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
            self::assertStringContainsString('Login is not configured', $page->filter('main')->text());
            self::assertCount(0, $page->filter('[aria-invalid="true"]'), 'One message describes the missing hash, without a second one at the field.');
        }
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Log in'));
    }

    public function testOwnerSeesEverythingAndLogOutGivesGuestView(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $page = $this->addEntry('started');

        self::assertSame([['15.03.2026', 'started']], $this->journal($page));
        $this->assertOwnerControls($page);
        self::assertCount(1, $page->filter('main h1')->selectLink('Edit batch'));
        self::assertCount(1, $this->entryWithNote($page, 'started')->selectLink('Edit entry'));

        $page = $this->logOut();

        $this->assertNoWayToChange($page);
        $this->assertNoWayToChange($this->openBatch('Chokeberry wine'));

        $this->logIn();
        $this->assertOwnerControls($this->openBatch('Chokeberry wine'));
    }

    /**
     * The browser blocks a redirect from an HTTPS page to http:// (mixed content) and stays on the Owner's page (#131).
     */
    public function testLogOutThroughFunnelStaysOnHttps(): void
    {
        $this->client->request('GET', '/');
        $this->client->setServerParameter('REMOTE_ADDR', '127.0.0.1');
        $this->client->setServerParameter('HTTP_X_FORWARDED_PROTO', 'https');
        // The test client sends a Referer with http://, and the CSRF protection compares the origin including the scheme.
        $this->client->setServerParameter('HTTP_ORIGIN', 'https://localhost');

        $this->client->submitForm('Log out');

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

        $this->client->submitForm('Log out');

        self::assertResponseStatusCodeSame(303);
        self::assertResponseHeaderSame('Location', 'http://localhost/');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function plainHttpRequests(): iterable
    {
        yield 'trusted address without the header' => [['REMOTE_ADDR' => '127.0.0.1']];
        yield 'home network' => [['REMOTE_ADDR' => '192.168.1.50']];
        yield 'header from an untrusted address' => [['REMOTE_ADDR' => '192.168.1.50', 'HTTP_X_FORWARDED_PROTO' => 'https']];
    }

    /**
     * Logged in by setUp() on 15.03.2026 at 12:00; every visit restarts the 90 days. Remember-me counts days of 24 hours,
     * so after the switch to summer time (29.03) the cookie expires an hour later in wall-clock time.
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
        $this->withOwnerPasswordHash(password_hash('new-password', \PASSWORD_BCRYPT, ['cost' => 4]));

        $this->assertNoWayToChange($this->client->request('GET', '/'));

        $this->logIn();
        self::assertResponseStatusCodeSame(422);
        $this->logIn('new-password');
        $this->assertOwnerControls($this->client->followRedirect());
    }

    public function testMissingBatchPageShowsOwnerAndGuestTheirSidebar(): void
    {
        $this->assertOwnerControls($this->client->request('GET', '/batches/999'));
        $this->assertBatchNotFoundPage();

        $this->logOut();

        $this->assertNoWayToChange($this->client->request('GET', '/batches/999'));
        $this->assertBatchNotFoundPage();
    }

    public function testPagesAreNotIndexed(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->logOut();

        foreach (['/', '/batches/1', '/login', '/batches/999'] as $url) {
            $page = $this->client->request('GET', $url);

            self::assertSame('noindex, nofollow', $page->filter('head meta[name="robots"]')->attr('content'), $url);
        }

        $this->client->request('GET', '/robots.txt');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertSame("User-agent: *\nDisallow: /\n", $this->client->getResponse()->getContent());
    }

    private function failLogIns(int $count, string $password = 'wrong-password'): void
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
     * From the home network, through the port published on the host, the connection comes from the device's address, with any header.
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
     * The Owner's sidebar.
     */
    private function assertOwnerControls(Crawler $page): void
    {
        $sidebar = $page->filter('aside');
        self::assertCount(1, $sidebar->selectLink('+ New batch'));
        self::assertCount(1, $sidebar->selectButton('Report feedback'));
        self::assertCount(1, $sidebar->selectButton('Log out'));
        self::assertCount(1, $sidebar->filter('[data-health-dot]'));
        self::assertCount(0, $sidebar->selectLink('Log in'));
    }

    /**
     * No save buttons, no "Report feedback" and nothing from Service Health.
     */
    private function assertNoWayToChange(Crawler $page): void
    {
        foreach (['+ New batch', 'Add a batch', 'Edit batch', 'Delete batch', 'Edit entry', 'Delete entry', 'See what to fix', 'Check service health'] as $link) {
            self::assertCount(0, $page->selectLink($link), sprintf('The Guest sees "%s".', $link));
        }
        foreach (['Report feedback', 'Add', 'Log out'] as $button) {
            self::assertCount(0, $page->selectButton($button), sprintf('The Guest sees the button "%s".', $button));
        }
        self::assertCount(0, $page->filter('[data-feedback-dialog]'));
        self::assertCount(0, $page->filter('[data-health-dot], [data-health-notice]'));
        self::assertCount(0, $page->filter('a[href="/health"]'));
        self::assertCount(1, $page->filter('aside')->selectLink('Log in'));
    }
}
