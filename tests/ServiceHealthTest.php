<?php

namespace App\Tests;

use App\Tests\Fake\DiscordBotApi;
use App\Tests\Fake\DiscordWebhook;
use App\Tests\Fake\GitHubApi;
use App\Tests\Fake\SoftwareSecurityKey;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Stan usług (#42): polecenie app:health:check sprawdza kopie zapasowe bazy, zgłaszanie uwag (token GitHuba),
 * Discorda (bot, odbiór kliknięć i webhook, #112) i hash hasła Właściciela (#68), zapisuje wynik i wysyła wiadomość na Discorda tylko wtedy, gdy coś nie działa.
 * GitHub i Discord są udawane (Fake\GitHubApi, Fake\DiscordBotApi, Fake\DiscordWebhook), stan kopii to plik pisany przez skrypt kopii.
 *
 * Domyślna chwila testów: niedziela 15.03.2026 12:00 (Europe/Warsaw).
 */
final class ServiceHealthTest extends AppWebTestCase
{
    public function testAllServicesWorkingSendsNothingAndSucceeds(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'zapisano app-20260315-030000.db');

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: wszystkie usługi działają.', $result['output']);
        self::assertSame([], $this->webhookMessages());
    }

    public function testFailingServicesGoToOneDiscordMessageWithWhatToFixAndLink(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'error', 'brak znacznika /mnt/backup/batchbook/.batchbook-backup (pendrive niezamontowany?)');
        GitHubApi::respondWith(new MockResponse('{"message": "Bad credentials"}', ['http_code' => 401]));

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: nie działa: Kopie zapasowe bazy, Zgłaszanie uwag (GitHub). Wysłano wiadomość.', $result['output']);
        self::assertSame(
            "**Stan usług: nie działa 2 z 4**\n"
            ."• Kopie zapasowe bazy: Ostatnia kopia (15.03.2026 04:00) nieudana: brak znacznika /mnt/backup/batchbook/.batchbook-backup (pendrive niezamontowany?)\n"
            ."• Zgłaszanie uwag (GitHub): GitHub odrzucił token: jest nieprawidłowy albo wygasł. Wygeneruj nowy token i podmień GITHUB_TOKEN w .env (instrukcja w README).\n"
            .'Szczegóły: http://batchbook.test/stan-uslug',
            $this->onlyDiscordMessage(),
        );
    }

    public function testTokenCheckReadsRepositoryWithTokenAndCreatesNoIssue(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');

        $this->checkHealth();

        $requests = $this->gitHubRequests();
        self::assertCount(1, $requests);
        self::assertSame('GET', $requests[0]['method']);
        self::assertSame('https://api.github.com/repos/trusek/Batchbook', $requests[0]['url']);
        self::assertContains('Authorization: Bearer test-token', $requests[0]['options']['headers'] ?? []);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function backupProblems(): iterable
    {
        yield 'skrypt nie zapisał stanu' => [null, 'Brak informacji o kopiach'];
        yield 'przebieg sprzed ponad 26 godzin (jedna pominięta kopia)' => ["result=ok\nat=2026-03-14T08:59:00+0000\nmessage=bez zmian\n", 'Ostatnia kopia była 14.03.2026 09:59, ponad dobę temu: cron kopii nie działa.'];
        yield 'nieudany przebieg' => ["result=error\nat=2026-03-15T03:00:00+0000\nmessage=docker cp: brak miejsca\n", 'Ostatnia kopia (15.03.2026 04:00) nieudana: docker cp: brak miejsca'];
        yield 'nieczytelny plik' => ['coś innego', 'Plik stanu kopii jest nieczytelny.'];
    }

    #[DataProvider('backupProblems')]
    public function testBackupProblemIsReported(?string $statusFile, string $expected): void
    {
        if (null !== $statusFile) {
            $this->writeBackupStatus($statusFile);
        }

        $this->checkHealth();

        self::assertStringContainsString('• Kopie zapasowe bazy: '.$expected, $this->onlyDiscordMessage());
    }

    public function testBackupFrom26HoursAgoStillWorks(): void
    {
        $this->backupRan('2026-03-14T09:00:00+0000', 'ok', 'zapisano app-20260314-090000.db');

        $this->checkHealth();

        self::assertSame([], $this->webhookMessages());
    }

    public function testMissingGitHubTokenIsReportedWithoutAskingGitHub(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withoutGitHubToken();

        $this->checkHealth();

        self::assertStringContainsString('• Zgłaszanie uwag (GitHub): Zgłaszanie nie jest skonfigurowane: brak GITHUB_TOKEN w .env', $this->onlyDiscordMessage());
        self::assertSame([], $this->gitHubRequests());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ownerPasswordProblems(): iterable
    {
        yield 'pusty hash' => ['', 'Brak OWNER_PASSWORD_HASH w .env: nikt się nie zaloguje, aplikacja działa tylko do odczytu.'];
        yield 'hash bez znaków $ (wpisany bez apostrofów)' => ['2y10abc', 'OWNER_PASSWORD_HASH w .env nie jest hashem hasła: nikt się nie zaloguje.'];
    }

    #[DataProvider('ownerPasswordProblems')]
    public function testLoginWithoutPasswordHashIsReported(string $hash, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withOwnerPasswordHash($hash);

        $this->checkHealth();

        self::assertStringContainsString('• Logowanie: '.$expected, $this->onlyDiscordMessage());
    }

    /**
     * @return iterable<string, array{string|null, bool, string}>
     */
    public static function workingLogins(): iterable
    {
        yield 'samo hasło' => [null, false, 'Hasło Właściciela jest ustawione.'];
        yield 'sam Klucz' => ['', true, 'Klucz Właściciela jest ustawiony, bez hasła.'];
        yield 'hasło i Klucz' => [null, true, 'Hasło i Klucz Właściciela są ustawione.'];
    }

    #[DataProvider('workingLogins')]
    public function testLoginWorksWithAnyMethodAndNamesThem(?string $hash, bool $withKey, string $expected): void
    {
        $this->withAppUrl('https://dziennik.example');
        $this->withSecurityKey($withKey ? (new SoftwareSecurityKey())->configuration('dziennik.example') : '');
        if (null !== $hash) {
            $this->withOwnerPasswordHash($hash);
        }

        $this->checkHealth();

        self::assertSame(['Logowanie', 'działa', $expected], $this->loginRow());
    }

    /**
     * @return iterable<string, array{string|null, string, string, list<string>}>
     */
    public static function brokenLogins(): iterable
    {
        $key = (new SoftwareSecurityKey())->configuration('dziennik.example');
        yield 'uszkodzone hasło, Klucz działa' => ['2y10abc', $key, 'https://dziennik.example', ['OWNER_PASSWORD_HASH w .env nie jest hashem hasła: zalogujesz się tylko Kluczem.']];
        yield 'ucięty Klucz, hasło działa' => [null, substr($key, 0, -8), 'https://dziennik.example', ['OWNER_SECURITY_KEY w .env jest uszkodzony', 'bin/read-security-key.ps1']];
        yield 'Klucz bez hasła dla innej domeny' => ['', $key, 'https://inny.example', ['Klucz odczytano dla domeny dziennik.example, a APP_URL wskazuje inny.example', 'nikt się nie zaloguje']];
        yield 'Klucz domeny przy pustym APP_URL' => [null, $key, '', ['Klucz odczytano dla domeny dziennik.example, a przy pustym APP_URL działa tylko localhost']];
        yield 'APP_URL bez HTTPS' => [null, $key, 'http://dziennik.example', ['Klucz nie działa z APP_URL http://dziennik.example']];
        yield 'uszkodzone oba' => ['2y10abc', 'abc', 'https://dziennik.example', ['OWNER_PASSWORD_HASH w .env nie jest hashem hasła: nikt się nie zaloguje.', 'OWNER_SECURITY_KEY w .env jest uszkodzony']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('brokenLogins')]
    public function testBrokenLoginMethodIsReportedEvenWhenOtherWorks(?string $hash, string $key, string $appUrl, array $expected): void
    {
        $this->withAppUrl($appUrl);
        $this->withSecurityKey($key);
        if (null !== $hash) {
            $this->withOwnerPasswordHash($hash);
        }

        $this->checkHealth();

        [, $state, $detail] = $this->loginRow();
        self::assertSame('nie działa', $state);
        foreach ($expected as $text) {
            self::assertStringContainsString($text, $detail);
        }
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function gitHubFailures(): iterable
    {
        yield '403 brak uprawnień' => [new MockResponse('', ['http_code' => 403]), 'Token nie ma uprawnień'];
        yield '404 repozytorium niewidoczne dla tokena' => [new MockResponse('', ['http_code' => 404]), 'Token nie ma uprawnień'];
        yield '403 wyczerpany limit zapytań' => [new MockResponse('', ['http_code' => 403, 'response_headers' => ['x-ratelimit-remaining' => '0']]), 'GitHub nie odpowiada'];
        yield '500 błąd GitHuba' => [new MockResponse('', ['http_code' => 500]), 'GitHub nie odpowiada'];
        yield 'przekroczony czas' => [new MockResponse('', ['error' => 'Idle timeout reached']), 'GitHub nie odpowiada'];
    }

    #[DataProvider('gitHubFailures')]
    public function testGitHubFailureIsReported(MockResponse $response, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        GitHubApi::respondWith($response);

        $this->checkHealth();

        self::assertStringContainsString('• Zgłaszanie uwag (GitHub): '.$expected, $this->onlyDiscordMessage());
    }

    public function testTokenExpiringWithin14DaysIsReportedAndLaterExpiryIsNot(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        GitHubApi::respondWith($this->repositoryWithTokenExpiring('2026-03-28 10:00:00 UTC'));

        $this->checkHealth();

        self::assertStringContainsString('• Zgłaszanie uwag (GitHub): Token wygasa 28.03.2026.', $this->onlyDiscordMessage());

        DiscordWebhook::reset();
        GitHubApi::respondWith($this->repositoryWithTokenExpiring('2026-03-29 11:01:00 UTC'));

        $this->checkHealth();

        self::assertSame([], $this->webhookMessages());
    }

    public function testUnknownDiscordWebhookIsReportedAndCommandFails(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        DiscordWebhook::respondWith(new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404]));

        $result = $this->checkHealth();

        self::assertNotSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: nie działa: Discord (przypomnienia). Nie wysłano wiadomości.', $result['errorOutput']);
        self::assertStringNotContainsString('test-token', $result['errorOutput'].$result['output'], 'URL webhooka to sekret.');
    }

    public function testEmptyWebhookUrlSendsNothingAndSucceeds(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withoutDiscordWebhook();

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: nie działa: Discord (przypomnienia). Wiadomość wyłączona.', $result['output']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testRejectedBotTokenIsReportedDespiteWorkingWebhook(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondWith(new MockResponse('{"message": "401: Unauthorized", "code": 0}', ['http_code' => 401]));

        $this->checkHealth();

        self::assertStringContainsString('• Discord (przypomnienia): Bot: Discord odrzucił token', $this->onlyDiscordMessage());
        self::assertStringContainsString('DISCORD_BOT_TOKEN w app.env', $this->onlyDiscordMessage());
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function inaccessibleChannels(): iterable
    {
        yield 'bot nie widzi kanału' => [new MockResponse('{"message": "Missing Access", "code": 50001}', ['http_code' => 403])];
        yield 'nie ma takiego kanału' => [new MockResponse('{"message": "Unknown Channel", "code": 10003}', ['http_code' => 404])];
        yield 'ID kanału nie jest liczbą' => [new MockResponse('{"message": "Invalid Form Body", "code": 50035}', ['http_code' => 400])];
    }

    #[DataProvider('inaccessibleChannels')]
    public function testBotWithoutAccessToChannelIsReportedWithoutSendingTestMessage(MockResponse $response): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::CHANNEL_URL, $response);

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString('• Discord (przypomnienia): Bot: nie ma dostępu do kanału', $result['output']);
        self::assertStringContainsString('DISCORD_CHANNEL_ID w app.env', $result['output']);
        self::assertSame([], [...$this->botMessages(), ...$this->webhookMessages()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongClickAddresses(): iterable
    {
        yield 'brak pola' => ['{"id": "100"}', 'Discord nie ma adresu odbioru kliknięć'];
        yield 'puste pole' => ['{"id": "100", "interactions_endpoint_url": null}', 'Discord nie ma adresu odbioru kliknięć'];
        yield 'inny adres' => ['{"id": "100", "interactions_endpoint_url": "https://stary.example/discord/klikniecia"}', 'Discord ma inny adres odbioru kliknięć (https://stary.example/discord/klikniecia)'];
    }

    #[DataProvider('wrongClickAddresses')]
    public function testWrongClickAddressIsReportedWithExpectedOne(string $application, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, new MockResponse($application));

        $this->checkHealth();

        self::assertStringContainsString('• Discord (przypomnienia): Odbiór kliknięć: '.$expected, $this->botMessages()[0] ?? '');
        self::assertStringContainsString('wpisz http://batchbook.test/discord/klikniecia', $this->botMessages()[0] ?? '');
    }

    /**
     * @return iterable<string, array{MockResponse, string, bool}>
     */
    public static function applicationFailures(): iterable
    {
        yield 'błąd Discorda' => [new MockResponse('', ['http_code' => 500]), 'Bot: Discord odpowiedział HTTP 500.', true];
        yield 'limit zapytań' => [new MockResponse('', ['http_code' => 429]), 'Bot: Discord odpowiedział HTTP 429.', true];
        yield 'odrzucony token' => [new MockResponse('', ['http_code' => 401]), 'Bot: Discord odrzucił token', false];
        yield 'przekroczony czas' => [new MockResponse('', ['error' => 'Idle timeout reached']), 'Bot: Discord nie odpowiada', false];
    }

    #[DataProvider('applicationFailures')]
    public function testChannelIsCheckedUnlessItWouldFailForSameReason(MockResponse $application, string $expected, bool $channelChecked): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, $application);
        DiscordBotApi::respondTo('GET', DiscordBotApi::CHANNEL_URL, new MockResponse('', ['http_code' => 403]));

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString($expected, $result['output']);
        self::assertStringNotContainsString('Odbiór kliknięć', $result['output'], 'Bez odpowiedzi o aplikacji adres kliknięć jest nieznany.');
        self::assertSame($channelChecked, str_contains($result['output'], 'Bot: nie ma dostępu do kanału'), $result['output']);
    }

    /**
     * @return iterable<string, array{string, MockResponse|null}>
     */
    public static function botStatesWithoutAppUrl(): iterable
    {
        yield 'bot działa' => [self::BOT_TOKEN, null];
        yield 'odrzucony token' => [self::BOT_TOKEN, new MockResponse('', ['http_code' => 401])];
        yield 'przekroczony czas' => [self::BOT_TOKEN, new MockResponse('', ['error' => 'Idle timeout reached'])];
        yield 'brak tokena' => ['', null];
    }

    #[DataProvider('botStatesWithoutAppUrl')]
    public function testEmptyAppUrlIsReportedOnceWhateverTheBotState(string $token, ?MockResponse $application): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot($token);
        $this->withDiscordClicks();
        $this->withoutAppUrl();
        if (null !== $application) {
            DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, $application);
        }

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertSame(1, substr_count($result['output'], 'Odbiór kliknięć: pusty APP_URL w app.env'), $result['output']);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function incompleteBotConfigurations(): iterable
    {
        $key = str_repeat('ab', 32);
        yield 'token bez ID kanału' => [self::BOT_TOKEN, '', $key, self::DISCORD_OWNER_ID, 'pusty DISCORD_CHANNEL_ID w app.env'];
        yield 'token bez ID Właściciela' => [self::BOT_TOKEN, self::BOT_CHANNEL_ID, $key, '', 'pusty DISCORD_OWNER_ID w app.env'];
        yield 'token bez klucza publicznego' => [self::BOT_TOKEN, self::BOT_CHANNEL_ID, '', self::DISCORD_OWNER_ID, 'pusty DISCORD_PUBLIC_KEY w app.env'];
        yield 'sam token' => [self::BOT_TOKEN, '', '', '', 'pusty DISCORD_CHANNEL_ID, DISCORD_PUBLIC_KEY, DISCORD_OWNER_ID w app.env'];
        yield 'odbiór kliknięć bez bota' => ['', '', $key, self::DISCORD_OWNER_ID, 'pusty DISCORD_BOT_TOKEN, DISCORD_CHANNEL_ID w app.env'];
    }

    #[DataProvider('incompleteBotConfigurations')]
    public function testIncompleteBotConfigurationNamesMissingVariables(string $token, string $channelId, string $publicKey, string $ownerId, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot($token, $channelId);
        $this->withDiscordClicks($publicKey, $ownerId);

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString('• Discord (przypomnienia): Bot: niekompletna konfiguracja, '.$expected, $result['output']);
    }

    public function testMistypedPublicKeyIsReported(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot();
        $this->withDiscordClicks(publicKey: 'abc');

        $this->checkHealth();

        self::assertStringContainsString('• Discord (przypomnienia): Odbiór kliknięć: DISCORD_PUBLIC_KEY w app.env na serwerze jest błędny', $this->botMessages()[0] ?? '');
    }

    public function testBotWithoutWebhookWorksButNoRouteAtAllDoesNot(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withoutDiscordWebhook();

        $withoutBot = $this->checkHealth(['--dry-run' => true]);
        $this->withDiscordBot();
        $this->withDiscordClicks();
        $withBot = $this->checkHealth();

        self::assertStringContainsString('• Discord (przypomnienia): Przypomnienia wyłączone', $withoutBot['output']);
        self::assertStringContainsString('2026-03-15: wszystkie usługi działają.', $withBot['output']);
        $discord = $this->healthRows($this->client->request('GET', '/stan-uslug'))[2];
        self::assertSame(['Discord (przypomnienia)', 'działa', 'Bot działa. Odbiór kliknięć działa.'], $discord);
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function webhookFailures(): iterable
    {
        yield 'usunięty webhook' => [new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404]), 'Discord nie zna webhooka (HTTP 404)'];
        yield 'błąd Discorda' => [new MockResponse('', ['http_code' => 500]), 'Discord odpowiedział HTTP 500.'];
        yield 'przekroczony czas' => [new MockResponse('', ['error' => 'Idle timeout reached']), 'Discord nie odpowiada'];
    }

    #[DataProvider('webhookFailures')]
    public function testBrokenWebhookIsReportedDespiteWorkingBot(MockResponse $response, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordWebhook::respondWith($response);

        $this->checkHealth();

        self::assertStringContainsString('• Discord (przypomnienia): Webhook: '.$expected, $this->botMessages()[0] ?? '');
    }

    public function testEveryBrokenRouteIsListed(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, new MockResponse('{"id": "100"}'));
        DiscordBotApi::respondTo('GET', DiscordBotApi::CHANNEL_URL, new MockResponse('', ['http_code' => 403]));
        DiscordWebhook::respondWith(new MockResponse('', ['http_code' => 404]));

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertMatchesRegularExpression('/^• Discord .*Bot: nie ma dostępu.* Odbiór kliknięć: Discord nie ma adresu.* Webhook: Discord nie zna webhooka/mu', $result['output']);
    }

    public function testConfiguredBotSendsMessageAndWebhookGetsNone(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('Wysłano wiadomość.', $result['output']);
        self::assertContains(['POST', DiscordBotApi::MESSAGES_URL], $this->botRequests());
        self::assertCount(1, $this->botMessages());
        self::assertStringStartsWith("**Stan usług: nie działa 1 z 4**\n• Kopie zapasowe bazy: Brak informacji o kopiach", $this->botMessages()[0]);
        self::assertSame([], $this->webhookMessages());
    }

    public function testAfterBotFailureSameMessageGoesThroughWebhook(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('POST', DiscordBotApi::MESSAGES_URL, new MockResponse('{"message": "Missing Permissions", "code": 50013}', ['http_code' => 403]));

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringStartsWith('**Stan usług: nie działa 1 z 4**', $this->onlyDiscordMessage());
        self::assertSame([$this->onlyDiscordMessage()], $this->botMessages());
    }

    public function testDisabledMessageNamesMissingSettingsOfBothRoutes(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->withoutDiscordWebhook();

        $result = $this->checkHealth();

        self::assertStringContainsString(
            'Wiadomość wyłączona. Bot nieskonfigurowany (pusty DISCORD_BOT_TOKEN i DISCORD_CHANNEL_ID). Pusty DISCORD_WEBHOOK_URL.',
            $result['output'],
        );
    }

    public function testWebhookProblemsPointToServerFileWithAppVariables(): void
    {
        DiscordWebhook::respondWith(new MockResponse('', ['http_code' => 404]));
        $unknown = $this->checkHealth(['--dry-run' => true]);
        $this->withoutDiscordWebhook();
        $missing = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString('podmień DISCORD_WEBHOOK_URL w app.env na serwerze', $unknown['output']);
        self::assertStringContainsString('pusty DISCORD_WEBHOOK_URL w app.env na serwerze', $missing['output']);
    }

    public function testDryRunPrintsMessageAndSendsNothing(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();
        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertSame([], $this->botMessages());
        self::assertSame(0, $result['exitCode']);
        self::assertStringStartsWith("**Stan usług: nie działa 1 z 4**\n• Kopie zapasowe bazy: Brak informacji o kopiach", $result['output']);
        self::assertSame([], $this->webhookMessages());
    }

    public function testBeforeFirstCheckDotIsUnknownAndLeadsToStatusPage(): void
    {
        $page = $this->client->request('GET', '/');

        self::assertSame(['unknown', 'Stan usług: nieznany (brak aktualnego sprawdzenia)'], $this->healthDot($page));

        $page = $this->client->click($page->filter('a[data-health-dot]')->link());

        self::assertResponseIsSuccessful();
        self::assertSame('Stan usług', trim($page->filter('h1')->text()));
        self::assertStringContainsString('Jeszcze nie sprawdzano.', $page->filter('main')->text());
        self::assertSame([], $this->healthRows($page));
    }

    public function testAllWorkingGivesGreenDotAndPageListsEveryServiceAsWorking(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'zapisano app-20260315-030000.db');
        $this->setNow('2026-03-15 08:05');
        $this->checkHealth();
        $this->setNow('2026-03-15 12:00');

        $page = $this->client->request('GET', '/stan-uslug');

        self::assertSame(['ok', 'Stan usług: wszystkie usługi działają'], $this->healthDot($page));
        self::assertSame([
            ['Kopie zapasowe bazy', 'działa', 'Ostatnia kopia 15.03.2026 04:00: zapisano app-20260315-030000.db'],
            ['Zgłaszanie uwag (GitHub)', 'działa', 'Token działa.'],
            ['Discord (przypomnienia)', 'działa', 'Webhook działa.'],
            ['Logowanie', 'działa', 'Hasło Właściciela jest ustawione.'],
        ], $this->healthRows($page));
        self::assertSame('15.03.2026 08:05', $page->filter('[data-health-checked-at]')->attr('title'));
    }

    public function testSomeFailingGivesOrangeDotAndPageSaysWhatToFix(): void
    {
        GitHubApi::respondWith(new MockResponse('', ['http_code' => 401]));
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->checkHealth();

        $page = $this->client->request('GET', '/stan-uslug');

        self::assertSame(['partial', 'Stan usług: część usług nie działa'], $this->healthDot($page));
        $rows = $this->healthRows($page);
        self::assertSame(['Zgłaszanie uwag (GitHub)', 'nie działa'], \array_slice($rows[1], 0, 2));
        self::assertStringStartsWith('GitHub odrzucił token', $rows[1][2]);
        self::assertSame('działa', $rows[0][1]);
    }

    public function testAllFailingGivesRedDot(): void
    {
        $this->withoutGitHubToken();
        $this->withoutDiscordWebhook();
        $this->withOwnerPasswordHash('');
        $this->checkHealth();
        $this->restoreOwnerPasswordHash();

        $page = $this->client->request('GET', '/');

        self::assertSame(['down', 'Stan usług: żadna usługa nie działa'], $this->healthDot($page));
    }

    public function testCheckOlderThan48HoursMakesDotUnknown(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->checkHealth();

        $this->setNow('2026-03-17 11:59');
        self::assertSame('ok', $this->healthDot($this->client->request('GET', '/'))[0]);

        $this->setNow('2026-03-17 12:01');
        $page = $this->client->request('GET', '/stan-uslug');
        self::assertSame('unknown', $this->healthDot($page)[0]);
        self::assertStringContainsString('Ostatnie sprawdzenie jest starsze niż 48 godzin', $page->filter('main')->text());
    }

    public function testCheckNowButtonChecksAgainWithoutDiscordMessage(): void
    {
        $this->checkHealth();
        DiscordWebhook::reset();
        $this->backupRan('2026-03-15T11:30:00+0000', 'ok', 'zapisano app-20260315-113000.db');
        $this->setNow('2026-03-15 12:40');

        $this->client->request('GET', '/stan-uslug');
        $this->client->submitForm('Sprawdź teraz');

        self::assertResponseRedirects('/stan-uslug', 303);
        $page = $this->client->followRedirect();
        self::assertSame('ok', $this->healthDot($page)[0]);
        self::assertSame('15.03.2026 12:40', $page->filter('[data-health-checked-at]')->attr('title'));
        self::assertSame([], $this->webhookMessages());
    }

    public function testCheckNowRejectsInvalidCsrfToken(): void
    {
        $this->client->request('GET', '/stan-uslug');
        $this->client->submitForm('Sprawdź teraz', ['_csrf_token' => 'zly']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->gitHubRequests());
    }

    public function testDashboardNamesFailingServicesAndLeadsToStatusPage(): void
    {
        $this->withoutGitHubToken();
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->checkHealth();

        $page = $this->client->request('GET', '/');

        self::assertSame('Nie działa: Zgłaszanie uwag (GitHub).', $this->healthNotice($page));
        $page = $this->client->click($page->selectLink('Zobacz, co poprawić')->link());
        self::assertSame('Stan usług', trim($page->filter('h1')->text()));
    }

    public function testDashboardSaysWhenServicesWereNotCheckedRecently(): void
    {
        $page = $this->client->request('GET', '/');

        self::assertSame('Stan usług: nieznany (brak aktualnego sprawdzenia).', $this->healthNotice($page));
        self::assertCount(1, $page->selectLink('Sprawdź stan usług'));
    }

    public function testDashboardHasNoNoticeWhenAllServicesWork(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'bez zmian');
        $this->checkHealth();

        $page = $this->client->request('GET', '/');

        self::assertCount(0, $page->filter('[data-health-notice]'));
    }

    public function testOwnerSeesDeployedVersionOnHealthPage(): void
    {
        $this->withVersion('1.4');

        $page = $this->client->request('GET', '/stan-uslug');

        self::assertSame('Wersja: 1.4', $page->filter('main [data-version]')->text());
        $this->logOut();
        $this->client->request('GET', '/stan-uslug');
        self::assertResponseRedirects('/logowanie?powrot=/stan-uslug', 303);
    }

    public function testHealthPageShowsDevOutsideDeployment(): void
    {
        $page = $this->client->request('GET', '/stan-uslug');

        self::assertSame('Wersja: dev', $page->filter('main [data-version]')->text());
    }

    /**
     * Zmiana hasła albo Klucza wylogowuje, a z niedziałającymi oboma nie da się zalogować, więc stronę
     * otwieramy z powrotem z działającym hasłem.
     *
     * @return list<string>
     */
    private function loginRow(): array
    {
        $this->restoreOwnerPasswordHash();
        $this->client->request('GET', '/logowanie');
        if (!$this->client->getResponse()->isRedirect()) {
            $this->logIn();
        }
        $rows = $this->healthRows($this->client->request('GET', '/stan-uslug'));

        return $rows[3];
    }

    /**
     * Komunikat o stanie usług na pulpicie, bez linku do szczegółów.
     */
    private function healthNotice(Crawler $page): string
    {
        $notice = $page->filter('main [data-health-notice] [data-health-notice-text]');
        self::assertCount(1, $notice, 'Brak komunikatu o stanie usług na pulpicie.');

        return trim($notice->text());
    }

    /**
     * @return array{string, string}
     */
    private function healthDot(Crawler $page): array
    {
        $dot = $page->filter('aside a[data-health-dot]');
        self::assertCount(1, $dot, 'Brak kropki stanu usług w pasku bocznym.');

        return [(string) $dot->attr('data-health-dot'), (string) $dot->attr('aria-label')];
    }

    /**
     * @return list<array{string, string, string}> nazwa, stan słowem, opis
     */
    private function healthRows(Crawler $page): array
    {
        return $page->filter('[data-health-service]')->each(static fn (Crawler $row): array => [
            trim($row->filter('[data-health-name]')->text()),
            trim($row->filter('[data-health-state]')->text()),
            trim($row->filter('[data-health-detail]')->text()),
        ]);
    }

    /**
     * @param array<string, string|bool> $options
     *
     * @return array{exitCode: int, output: string, errorOutput: string}
     */
    private function checkHealth(array $options = []): array
    {
        return $this->console(['command' => 'app:health:check'] + $options);
    }

    /**
     * @return list<array{string, string}> metoda, URL
     */
    private function botRequests(): array
    {
        return array_map(static fn (array $request): array => [$request['method'], $request['url']], DiscordBotApi::requests());
    }

    private function onlyDiscordMessage(): string
    {
        $messages = $this->webhookMessages();
        self::assertCount(1, $messages, 'Oczekiwano dokładnie jednej wiadomości na Discordzie.');

        return $messages[0];
    }

    private function repositoryWithTokenExpiring(string $expiresAt): MockResponse
    {
        return new MockResponse('{"full_name": "trusek/Batchbook"}', [
            'http_code' => 200,
            'response_headers' => ['github-authentication-token-expiration' => $expiresAt],
        ]);
    }
}
