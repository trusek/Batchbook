<?php

namespace App\Tests;

use App\Kernel;
use App\Owner\OwnerAuthenticator;
use App\Tests\Fake\SoftwareSecurityKey;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Security Key login (#119) through the same HTTP requests that assets/controllers/security_key_controller.js sends.
 * The browser prompt itself is checked by the Owner with a real Security Key.
 */
final class SecurityKeyLoginTest extends AppWebTestCase
{
    private const APP_URL = 'https://journal.example';
    private const DOMAIN = 'journal.example';

    private SoftwareSecurityKey $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->key = new SoftwareSecurityKey();
        $this->logOut();
        $this->withAppUrl(self::APP_URL);
        $this->withSecurityKey($this->key->configuration(self::DOMAIN));
    }

    public function testKeyLogsInReturnsToOpenedPageAndRemembersOwnerFor90Days(): void
    {
        $this->client->request('GET', '/health');
        $login = $this->client->followRedirect();
        $url = $this->keyUrl($login);

        $this->send($this->key->answer($this->challenge($url), self::APP_URL), $url);

        self::assertResponseIsSuccessful();
        self::assertSame('/health', $this->json()['location'] ?? null);
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame(OwnerAuthenticator::REMEMBER_ME_COOKIE, $cookie->getName());
        self::assertSame('2026-06-13 13:00', (new \DateTimeImmutable('@'.$cookie->getExpiresTime()))->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('Y-m-d H:i'));

        $this->setNow('2026-06-13 11:59');
        $this->assertLoggedIn();
        $this->setNow('2026-09-11 11:58');
        $this->assertLoggedIn();
        $this->setNow('2026-12-10 11:59');
        $this->assertGuest();
    }

    public function testReturnAddressOutsideTheAppLeadsToDashboard(): void
    {
        $url = '/login/security-key?return_to='.rawurlencode('//evil.example/');

        $this->send($this->key->answer($this->challenge($url), self::APP_URL), $url);

        self::assertSame('/', $this->json()['location'] ?? null);
    }

    public function testBrowserIsAskedForConfiguredKeyWithoutPin(): void
    {
        $this->client->request('GET', '/login/security-key');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $options = $this->json();
        self::assertSame(self::DOMAIN, $options['rpId'] ?? null);
        self::assertSame('discouraged', $options['userVerification'] ?? null);
        self::assertSame($this->key->answer('', self::APP_URL)['id'], $options['credentialId'] ?? null);
        self::assertNotSame($options['challenge'] ?? null, $this->challenge());
    }

    /**
     * @return iterable<string, array{\Closure(SoftwareSecurityKey, string): array<string, mixed>}>
     */
    public static function rejectedAnswers(): iterable
    {
        yield 'different key' => [static fn (SoftwareSecurityKey $key, string $challenge): array => (new SoftwareSecurityKey('foreign-key'))->answer($challenge, self::APP_URL)];
        yield 'different key presenting the ID of the Security Key' => [static fn (SoftwareSecurityKey $key, string $challenge): array => (new SoftwareSecurityKey())->answer($challenge, self::APP_URL)];
        yield 'different domain' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'https://evil.example')];
        yield 'different origin with the domain of the Security Key' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'https://evil.example', self::DOMAIN)];
        yield 'subdomain' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'https://evil.journal.example', self::DOMAIN)];
        yield 'same domain without HTTPS' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'http://journal.example')];
        yield 'different port' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, self::APP_URL.':8443')];
        yield 'localhost with APP_URL set' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'http://localhost', self::DOMAIN)];
        yield 'without a touch' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, self::APP_URL, touched: false)];
        yield 'challenge not from the application' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer(str_repeat('A', \strlen($challenge)), self::APP_URL)];
        yield 'malformed answer' => [static fn (SoftwareSecurityKey $key, string $challenge): array => ['authenticatorData' => 'AAAA'] + $key->answer($challenge, self::APP_URL)];
        yield 'fields of a different type' => [static fn (SoftwareSecurityKey $key, string $challenge): array => ['id' => ['x'], 'signature' => 1] + $key->answer($challenge, self::APP_URL)];
        yield 'empty answer' => [static fn (SoftwareSecurityKey $key, string $challenge): array => []];
    }

    /**
     * @param \Closure(SoftwareSecurityKey, string): array<string, mixed> $answer
     */
    #[DataProvider('rejectedAnswers')]
    public function testAnswerIsRejectedAndLoggedWithClientIp(\Closure $answer): void
    {
        $this->client->setServerParameter('REMOTE_ADDR', '127.0.0.1');
        $this->client->setServerParameter('HTTP_X_FORWARDED_FOR', '203.0.113.7');

        $this->send($answer($this->key, $this->challenge()));

        $this->assertRejected();
        $entries = $this->loginLogEntries();
        self::assertSame(['Failed Security Key login.'], array_column($entries, 'message'));
        self::assertSame('203.0.113.7', $entries[0]['context']['ip'] ?? null);
        self::assertNotSame('', $entries[0]['context']['reason'] ?? '');
    }

    public function testBodyThatIsNotJsonIsRejectedAndLogged(): void
    {
        $this->client->request('POST', '/login/security-key', server: ['CONTENT_TYPE' => 'application/json'], content: '{');

        $this->assertRejected();
        self::assertCount(1, $this->loginLogEntries());
    }

    public function testOversizedAnswerIsRejectedAndLoggedBeforeParsing(): void
    {
        $this->send($this->key->answer($this->challenge(), self::APP_URL) + ['padding' => str_repeat('A', 20_000)]);

        $this->assertRejected();
        self::assertCount(1, $this->loginLogEntries());
    }

    public function testAnswerWorksOnlyOnce(): void
    {
        $answer = $this->key->answer($this->challenge(), self::APP_URL);
        $this->send($answer);
        self::assertResponseIsSuccessful();
        $this->logOut();

        $this->send($answer);

        $this->assertRejected();
        self::assertCount(1, $this->loginLogEntries());
    }

    public function testChallengeExpiresAfterTwoMinutes(): void
    {
        $inTime = $this->key->answer($this->challenge(), self::APP_URL);
        $late = $this->key->answer($this->challenge(), self::APP_URL);

        $this->setNow('2026-03-15 12:02:01');
        $this->send($late);
        $this->assertRejected();

        $this->setNow('2026-03-15 12:01:59');
        $this->send($inTime);
        self::assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusablePasswordHashes(): iterable
    {
        yield 'empty' => [''];
        yield 'malformed' => ['2y10abc'];
    }

    #[DataProvider('unusablePasswordHashes')]
    public function testKeyLogsInWithoutUsablePasswordHash(string $hash): void
    {
        $this->withOwnerPasswordHash($hash);

        $login = $this->client->request('GET', '/login');
        self::assertCount(0, $login->filter('[data-login-not-configured]'));
        $rejected = $this->logIn(self::OWNER_PASSWORD);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Password login is disabled. Log in with the Security Key.', $rejected->filter('main')->text());

        $this->logInWithKey();

        $this->assertLoggedIn();
    }

    public function testNewPasswordLogsOutKeyDeviceButKeyStillLogsIn(): void
    {
        $this->logInWithKey();
        $this->withOwnerPasswordHash(password_hash('new-password', \PASSWORD_BCRYPT, ['cost' => 4]));
        $this->assertGuest();

        $this->logInWithKey();

        $this->assertLoggedIn();
    }

    public function testKeyLogsInDuringPasswordBlockWithoutEndingIt(): void
    {
        $this->failPassword(self::LOGIN_LIMIT);
        self::assertResponseStatusCodeSame(429);

        $this->logInWithKey();
        $this->assertLoggedIn();
        $this->logOut();

        $this->logIn(self::OWNER_PASSWORD);
        self::assertResponseStatusCodeSame(429, 'A successful Security Key login does not reset the password limit.');
    }

    public function testFailedKeyAttemptsDoNotBlockPassword(): void
    {
        $this->failPassword(self::LOGIN_LIMIT - 1);
        for ($attempt = 1; $attempt <= self::LOGIN_LIMIT; ++$attempt) {
            $this->send((new SoftwareSecurityKey())->answer($this->challenge(), self::APP_URL));
            $this->assertRejected();
        }

        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testChangingAddingAndRemovingKeyLogsOutEveryDevice(): void
    {
        $this->logInWithKey();
        $changes = [
            'change' => (new SoftwareSecurityKey('new-key'))->configuration(self::DOMAIN),
            'removal' => '',
            'addition' => $this->key->configuration(self::DOMAIN),
        ];

        foreach ($changes as $change => $configuration) {
            $this->assertLoggedIn();
            $this->withSecurityKey($configuration);

            $this->assertGuest($change);

            $this->logIn(self::OWNER_PASSWORD);
        }
        $this->assertLoggedIn();
    }

    public function testGuestGetsNoCookies(): void
    {
        foreach (['/', '/login', '/login/security-key'] as $url) {
            $this->client->request('GET', $url);
            self::assertSame([], $this->receivedCookies(), $url);
        }
        $this->send((new SoftwareSecurityKey())->answer($this->challenge(), self::APP_URL));
        self::assertSame([], $this->receivedCookies());
    }

    public function testWithEmptyAppUrlKeyWorksOnlyOnLocalhostWithAnyPort(): void
    {
        $this->withoutAppUrl();
        $this->withSecurityKey($this->key->configuration('localhost'));

        $this->send($this->key->answer($this->challenge(), 'http://evil.example', 'localhost'));
        $this->assertRejected();
        $this->send($this->key->answer($this->challenge(), 'http://localhost.evil.example', 'localhost'));
        $this->assertRejected();
        $this->send($this->key->answer($this->challenge(), 'http://localhost:8080'));

        self::assertResponseIsSuccessful();
    }

    public function testHostHeaderDoesNotChangeAllowedDomain(): void
    {
        $this->client->setServerParameter('HTTP_HOST', 'evil.example');

        $this->send($this->key->answer($this->challenge(), 'http://evil.example'));

        $this->assertRejected();
    }

    public function testLoginPageOffersKeyUnderPasswordFormAndLinksToWorkingAddress(): void
    {
        $page = $this->client->request('GET', '/login');

        self::assertCount(1, $page->filter('form[name="login"] ~ [data-controller="security-key"]')->selectButton('Log in with Security Key'));
        self::assertSame(self::APP_URL, $page->filter('[data-security-key-target="unavailable"] a')->attr('href'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'malformed' => ['journal.example:abc'];
        yield 'read for a different domain' => [(new SoftwareSecurityKey())->configuration('localhost')];
    }

    #[DataProvider('unusableKeys')]
    public function testWithoutUsableKeyThereIsNoButtonAndPasswordStillWorks(string $configuration): void
    {
        $this->withSecurityKey($configuration);

        $page = $this->client->request('GET', '/login');
        self::assertCount(0, $page->selectButton('Log in with Security Key'));
        self::assertCount(0, $page->filter('[data-login-not-configured]'));
        $this->client->request('GET', '/login/security-key');
        self::assertResponseStatusCodeSame(404);
        $this->send([]);
        self::assertResponseStatusCodeSame(404);

        $this->logIn(self::OWNER_PASSWORD);

        self::assertResponseRedirects('/', 303);
    }

    public function testWithNeitherPasswordNorKeyPageSaysLoginIsNotConfigured(): void
    {
        $this->withOwnerPasswordHash('');
        $this->withSecurityKey('');

        $page = $this->client->request('GET', '/login');

        self::assertCount(1, $page->filter('[data-login-not-configured]'));
    }

    private function logInWithKey(): void
    {
        $this->send($this->key->answer($this->challenge(), self::APP_URL));
        self::assertResponseIsSuccessful();
    }

    private function keyUrl(Crawler $login): string
    {
        return (string) $login->filter('[data-controller="security-key"]')->attr('data-security-key-url-value');
    }

    private function challenge(string $url = '/login/security-key'): string
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $challenge = $this->json()['challenge'] ?? null;
        self::assertIsString($challenge);

        return $challenge;
    }

    /**
     * @param array<string, mixed> $answer
     */
    private function send(array $answer, string $url = '/login/security-key'): void
    {
        $this->client->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($answer, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        $json = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($json);

        return $json;
    }

    private function failPassword(int $count): void
    {
        for ($attempt = 1; $attempt <= $count; ++$attempt) {
            $this->logIn('wrong-password');
        }
    }

    /**
     * Without cookies being cleared: after a failed login Symfony deletes remember-me.
     *
     * @return list<string>
     */
    private function receivedCookies(): array
    {
        $cookies = array_filter($this->client->getResponse()->headers->getCookies(), static fn (Cookie $cookie): bool => !$cookie->isCleared());

        return array_values(array_map(static fn (Cookie $cookie): string => $cookie->getName(), $cookies));
    }

    private function assertRejected(): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receivedCookies());
        $this->assertGuest();
    }

    private function assertLoggedIn(): void
    {
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectButton('Log out'));
    }

    private function assertGuest(string $message = ''): void
    {
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Log in'), $message);
    }
}
