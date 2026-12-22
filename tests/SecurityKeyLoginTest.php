<?php

namespace App\Tests;

use App\Kernel;
use App\Owner\OwnerAuthenticator;
use App\Tests\Fake\SoftwareSecurityKey;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Logowanie Kluczem (#119) przez te same żądania HTTP, które wysyła assets/controllers/security_key_controller.js.
 * Samo okienko przeglądarki sprawdza Właściciel prawdziwym Kluczem.
 */
final class SecurityKeyLoginTest extends AppWebTestCase
{
    private const APP_URL = 'https://dziennik.example';
    private const DOMAIN = 'dziennik.example';
    /** framework.rate_limiter.owner_login.limit */
    private const LOGIN_LIMIT = 5;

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
        $this->client->request('GET', '/stan-uslug');
        $login = $this->client->followRedirect();
        $url = $this->keyUrl($login);

        $this->send($this->key->answer($this->challenge($url), self::APP_URL), $url);

        self::assertResponseIsSuccessful();
        self::assertSame('/stan-uslug', $this->json()['location'] ?? null);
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
        $url = '/logowanie/klucz?powrot='.rawurlencode('//zly.example/');

        $this->send($this->key->answer($this->challenge($url), self::APP_URL), $url);

        self::assertSame('/', $this->json()['location'] ?? null);
    }

    public function testBrowserIsAskedForConfiguredKeyWithoutPin(): void
    {
        $this->client->request('GET', '/logowanie/klucz');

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
        yield 'inny klucz' => [static fn (SoftwareSecurityKey $key, string $challenge): array => (new SoftwareSecurityKey('obcy-klucz'))->answer($challenge, self::APP_URL)];
        yield 'inny klucz podający identyfikator Klucza' => [static fn (SoftwareSecurityKey $key, string $challenge): array => (new SoftwareSecurityKey())->answer($challenge, self::APP_URL)];
        yield 'inna domena' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'https://zly.example')];
        yield 'inny adres pochodzenia z domeną Klucza' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'https://zly.example', self::DOMAIN)];
        yield 'subdomena' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'https://zly.dziennik.example', self::DOMAIN)];
        yield 'ta sama domena bez HTTPS' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'http://dziennik.example')];
        yield 'inny port' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, self::APP_URL.':8443')];
        yield 'localhost przy ustawionym APP_URL' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, 'http://localhost', self::DOMAIN)];
        yield 'bez dotknięcia' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer($challenge, self::APP_URL, touched: false)];
        yield 'wyzwanie nie od aplikacji' => [static fn (SoftwareSecurityKey $key, string $challenge): array => $key->answer(str_repeat('A', \strlen($challenge)), self::APP_URL)];
        yield 'uszkodzona odpowiedź' => [static fn (SoftwareSecurityKey $key, string $challenge): array => ['authenticatorData' => 'AAAA'] + $key->answer($challenge, self::APP_URL)];
        yield 'pola innego typu' => [static fn (SoftwareSecurityKey $key, string $challenge): array => ['id' => ['x'], 'signature' => 1] + $key->answer($challenge, self::APP_URL)];
        yield 'pusta odpowiedź' => [static fn (SoftwareSecurityKey $key, string $challenge): array => []];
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
        $entries = $this->loginLog();
        self::assertSame(['Nieudane logowanie Kluczem.'], array_column($entries, 'message'));
        self::assertSame('203.0.113.7', $entries[0]['context']['ip'] ?? null);
        self::assertNotSame('', $entries[0]['context']['reason'] ?? '');
    }

    public function testBodyThatIsNotJsonIsRejectedAndLogged(): void
    {
        $this->client->request('POST', '/logowanie/klucz', server: ['CONTENT_TYPE' => 'application/json'], content: '{');

        $this->assertRejected();
        self::assertCount(1, $this->loginLog());
    }

    public function testAnswerWorksOnlyOnce(): void
    {
        $answer = $this->key->answer($this->challenge(), self::APP_URL);
        $this->send($answer);
        self::assertResponseIsSuccessful();
        $this->logOut();

        $this->send($answer);

        $this->assertRejected();
        self::assertCount(1, $this->loginLog());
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
        yield 'pusty' => [''];
        yield 'uszkodzony' => ['2y10abc'];
    }

    #[DataProvider('unusablePasswordHashes')]
    public function testKeyLogsInWithoutUsablePasswordHash(string $hash): void
    {
        $this->withOwnerPasswordHash($hash);

        $login = $this->client->request('GET', '/logowanie');
        self::assertCount(0, $login->filter('[data-login-not-configured]'));
        $rejected = $this->logIn(self::OWNER_PASSWORD);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Hasło nie jest ustawione na serwerze. Zaloguj się Kluczem.', $rejected->filter('main')->text());

        $this->logInWithKey();

        $this->assertLoggedIn();
    }

    public function testNewPasswordLogsOutKeyDeviceButKeyStillLogsIn(): void
    {
        $this->logInWithKey();
        $this->withOwnerPasswordHash(password_hash('nowe-haslo', \PASSWORD_BCRYPT, ['cost' => 4]));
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
        self::assertResponseStatusCodeSame(429, 'Udane logowanie Kluczem nie zeruje limitu hasła.');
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
            'zmiana' => (new SoftwareSecurityKey('nowy-klucz'))->configuration(self::DOMAIN),
            'usunięcie' => '',
            'dodanie' => $this->key->configuration(self::DOMAIN),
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
        foreach (['/', '/logowanie', '/logowanie/klucz'] as $url) {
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

        $this->send($this->key->answer($this->challenge(), 'http://zly.example', 'localhost'));
        $this->assertRejected();
        $this->send($this->key->answer($this->challenge(), 'http://localhost.zly.example', 'localhost'));
        $this->assertRejected();
        $this->send($this->key->answer($this->challenge(), 'http://localhost:8080'));

        self::assertResponseIsSuccessful();
    }

    public function testHostHeaderDoesNotChangeAllowedDomain(): void
    {
        $this->client->setServerParameter('HTTP_HOST', 'zly.example');

        $this->send($this->key->answer($this->challenge(), 'http://zly.example'));

        $this->assertRejected();
    }

    public function testLoginPageOffersKeyUnderPasswordFormAndLinksToWorkingAddress(): void
    {
        $page = $this->client->request('GET', '/logowanie');

        self::assertCount(1, $page->filter('form[name="login"] ~ [data-controller="security-key"]')->selectButton('Zaloguj Kluczem'));
        self::assertSame(self::APP_URL, $page->filter('[data-security-key-target="unavailable"] a')->attr('href'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableKeys(): iterable
    {
        yield 'pusty' => [''];
        yield 'uszkodzony' => ['dziennik.example:abc'];
        yield 'odczytany dla innej domeny' => [(new SoftwareSecurityKey())->configuration('localhost')];
    }

    #[DataProvider('unusableKeys')]
    public function testWithoutUsableKeyThereIsNoButtonAndPasswordStillWorks(string $configuration): void
    {
        $this->withSecurityKey($configuration);

        $page = $this->client->request('GET', '/logowanie');
        self::assertCount(0, $page->selectButton('Zaloguj Kluczem'));
        self::assertCount(0, $page->filter('[data-login-not-configured]'));
        $this->client->request('GET', '/logowanie/klucz');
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

        $page = $this->client->request('GET', '/logowanie');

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

    private function challenge(string $url = '/logowanie/klucz'): string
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
    private function send(array $answer, string $url = '/logowanie/klucz'): void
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
            $this->logIn('niepoprawne-haslo');
        }
    }

    /**
     * Bez ciasteczek usuwanych: po nieudanym logowaniu Symfony kasuje remember-me.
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
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectButton('Wyloguj'));
    }

    private function assertGuest(string $message = ''): void
    {
        self::assertCount(1, $this->client->request('GET', '/')->filter('aside')->selectLink('Zaloguj'), $message);
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>}>
     */
    private function loginLog(): array
    {
        return array_values(array_filter($this->logEntries(), static fn (array $entry): bool => 'login' === $entry['channel']));
    }
}
