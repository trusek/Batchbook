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
 * Service Health (#42): the app:health:check command checks the database backups, feedback (the GitHub token),
 * Discord (bot, click handling and webhook, #112) and the Owner's password hash (#68), saves the result and sends a Discord message only when something does not work.
 * GitHub and Discord are fake (Fake\GitHubApi, Fake\DiscordBotApi, Fake\DiscordWebhook), the backup status is a file written by the backup script.
 *
 * The default test time: Sunday 15.03.2026 12:00 (Europe/Warsaw).
 */
final class ServiceHealthTest extends AppWebTestCase
{
    public function testAllServicesWorkingSendsNothingAndSucceeds(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'saved app-20260315-030000.db');

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: all services work.', $result['output']);
        self::assertSame([], $this->webhookMessages());
    }

    public function testFailingServicesGoToOneDiscordMessageWithWhatToFixAndLink(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'error', 'no marker /mnt/backup/batchbook/.batchbook-backup (USB drive not mounted?)');
        GitHubApi::respondWith(new MockResponse('{"message": "Bad credentials"}', ['http_code' => 401]));

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: not working: Database backups, Feedback (GitHub). Message sent.', $result['output']);
        self::assertSame(
            "**Service health: 2 of 4 not working**\n"
            ."• Database backups: The last backup (15.03.2026 04:00) failed: no marker /mnt/backup/batchbook/.batchbook-backup (USB drive not mounted?)\n"
            ."• Feedback (GitHub): GitHub rejected the token: it is invalid or has expired. Generate a new token and replace GITHUB_TOKEN in .env (instructions in README).\n"
            .'Details: http://batchbook.test/health',
            $this->onlyDiscordMessage(),
        );
    }

    public function testTokenCheckReadsRepositoryWithTokenAndCreatesNoIssue(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');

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
        yield 'script has not written its status' => [null, 'No information about backups'];
        yield 'run more than 26 hours ago (one skipped backup)' => ["result=ok\nat=2026-03-14T08:59:00+0000\nmessage=no changes (latest copy app-20260313-030000.db)\n", 'The last backup was on 14.03.2026 09:59, more than a day ago: the backup cron does not work.'];
        yield 'failed run' => ["result=error\nat=2026-03-15T03:00:00+0000\nmessage=docker cp: no space left\n", 'The last backup (15.03.2026 04:00) failed: docker cp: no space left'];
        yield 'unreadable file' => ['something else', 'The backup status file is unreadable.'];
    }

    #[DataProvider('backupProblems')]
    public function testBackupProblemIsReported(?string $statusFile, string $expected): void
    {
        if (null !== $statusFile) {
            $this->writeBackupStatus($statusFile);
        }

        $this->checkHealth();

        self::assertStringContainsString('• Database backups: '.$expected, $this->onlyDiscordMessage());
    }

    public function testBackupFrom26HoursAgoStillWorks(): void
    {
        $this->backupRan('2026-03-14T09:00:00+0000', 'ok', 'saved app-20260314-090000.db');

        $this->checkHealth();

        self::assertSame([], $this->webhookMessages());
    }

    public function testMissingGitHubTokenIsReportedWithoutAskingGitHub(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withoutGitHubToken();

        $this->checkHealth();

        self::assertStringContainsString('• Feedback (GitHub): Feedback is not configured: GITHUB_TOKEN is missing in .env', $this->onlyDiscordMessage());
        self::assertSame([], $this->gitHubRequests());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ownerPasswordProblems(): iterable
    {
        yield 'empty hash' => ['', 'OWNER_PASSWORD_HASH is missing in .env: nobody can log in and the application is read-only.'];
        yield 'hash without $ signs (entered without single quotes)' => ['2y10abc', 'OWNER_PASSWORD_HASH in .env is not a password hash: nobody can log in.'];
    }

    #[DataProvider('ownerPasswordProblems')]
    public function testLoginWithoutPasswordHashIsReported(string $hash, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withOwnerPasswordHash($hash);

        $this->checkHealth();

        self::assertStringContainsString('• Login: '.$expected, $this->onlyDiscordMessage());
    }

    /**
     * @return iterable<string, array{string|null, bool, string}>
     */
    public static function workingLogins(): iterable
    {
        yield 'password only' => [null, false, 'The Owner\'s password is set.'];
        yield 'Security Key only' => ['', true, 'The Owner\'s Security Key is set, without a password.'];
        yield 'password and Security Key' => [null, true, 'The Owner\'s password and Security Key are set.'];
    }

    #[DataProvider('workingLogins')]
    public function testLoginWorksWithAnyMethodAndNamesThem(?string $hash, bool $withKey, string $expected): void
    {
        $this->withAppUrl('https://journal.example');
        $this->withSecurityKey($withKey ? (new SoftwareSecurityKey())->configuration('journal.example') : '');
        if (null !== $hash) {
            $this->withOwnerPasswordHash($hash);
        }

        $this->checkHealth();

        self::assertSame(['Login', 'works', $expected], $this->loginRow());
    }

    /**
     * @return iterable<string, array{string|null, string, string, list<string>}>
     */
    public static function brokenLogins(): iterable
    {
        $key = (new SoftwareSecurityKey())->configuration('journal.example');
        yield 'malformed password hash, Security Key works' => ['2y10abc', $key, 'https://journal.example', ['OWNER_PASSWORD_HASH in .env is not a password hash: you can log in only with the Security Key.']];
        yield 'truncated Security Key, password works' => [null, substr($key, 0, -8), 'https://journal.example', ['OWNER_SECURITY_KEY in .env is malformed', 'bin/read-security-key.ps1']];
        yield 'Security Key without a password for a different domain' => ['', $key, 'https://other.example', ['The Security Key was read for the domain journal.example, but APP_URL points to other.example', 'nobody can log in']];
        yield 'Security Key for a domain with an empty APP_URL' => [null, $key, '', ['The Security Key was read for the domain journal.example, but with an empty APP_URL only localhost works']];
        yield 'APP_URL without HTTPS' => [null, $key, 'http://journal.example', ['The Security Key does not work with APP_URL http://journal.example']];
        yield 'both malformed' => ['2y10abc', 'abc', 'https://journal.example', ['OWNER_PASSWORD_HASH in .env is not a password hash: nobody can log in.', 'OWNER_SECURITY_KEY in .env is malformed']];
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
        self::assertSame('does not work', $state);
        foreach ($expected as $text) {
            self::assertStringContainsString($text, $detail);
        }
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function gitHubFailures(): iterable
    {
        yield '403 no permission' => [new MockResponse('', ['http_code' => 403]), 'The token has no permission'];
        yield '404 repository not visible to the token' => [new MockResponse('', ['http_code' => 404]), 'The token has no permission'];
        yield '403 rate limit exhausted' => [new MockResponse('', ['http_code' => 403, 'response_headers' => ['x-ratelimit-remaining' => '0']]), 'GitHub is not responding'];
        yield '500 GitHub error' => [new MockResponse('', ['http_code' => 500]), 'GitHub is not responding'];
        yield 'timeout' => [new MockResponse('', ['error' => 'Idle timeout reached']), 'GitHub is not responding'];
    }

    #[DataProvider('gitHubFailures')]
    public function testGitHubFailureIsReported(MockResponse $response, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        GitHubApi::respondWith($response);

        $this->checkHealth();

        self::assertStringContainsString('• Feedback (GitHub): '.$expected, $this->onlyDiscordMessage());
    }

    public function testTokenExpiringWithin14DaysIsReportedAndLaterExpiryIsNot(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        GitHubApi::respondWith($this->repositoryWithTokenExpiring('2026-03-28 10:00:00 UTC'));

        $this->checkHealth();

        self::assertStringContainsString('• Feedback (GitHub): The token expires on 28.03.2026.', $this->onlyDiscordMessage());

        DiscordWebhook::reset();
        GitHubApi::respondWith($this->repositoryWithTokenExpiring('2026-03-29 11:01:00 UTC'));

        $this->checkHealth();

        self::assertSame([], $this->webhookMessages());
    }

    public function testUnknownDiscordWebhookIsReportedAndCommandFails(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        DiscordWebhook::respondWith(new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404]));

        $result = $this->checkHealth();

        self::assertNotSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: not working: Discord (reminders). Message not sent.', $result['errorOutput']);
        self::assertStringNotContainsString('test-token', $result['errorOutput'].$result['output'], 'The webhook URL is a secret.');
    }

    public function testEmptyWebhookUrlSendsNothingAndSucceeds(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withoutDiscordWebhook();

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('2026-03-15: not working: Discord (reminders). Message disabled.', $result['output']);
        self::assertSame([], $this->webhookRequests());
    }

    public function testRejectedBotTokenIsReportedDespiteWorkingWebhook(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondWith(new MockResponse('{"message": "401: Unauthorized", "code": 0}', ['http_code' => 401]));

        $this->checkHealth();

        self::assertStringContainsString('• Discord (reminders): Bot: Discord rejected the token', $this->onlyDiscordMessage());
        self::assertStringContainsString('DISCORD_BOT_TOKEN in app.env', $this->onlyDiscordMessage());
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function inaccessibleChannels(): iterable
    {
        yield 'bot does not see the channel' => [new MockResponse('{"message": "Missing Access", "code": 50001}', ['http_code' => 403])];
        yield 'no such channel' => [new MockResponse('{"message": "Unknown Channel", "code": 10003}', ['http_code' => 404])];
        yield 'channel ID is not a number' => [new MockResponse('{"message": "Invalid Form Body", "code": 50035}', ['http_code' => 400])];
    }

    #[DataProvider('inaccessibleChannels')]
    public function testBotWithoutAccessToChannelIsReportedWithoutSendingTestMessage(MockResponse $response): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::CHANNEL_URL, $response);

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString('• Discord (reminders): Bot: no access to the channel', $result['output']);
        self::assertStringContainsString('DISCORD_CHANNEL_ID in app.env', $result['output']);
        self::assertSame([], [...$this->botMessages(), ...$this->webhookMessages()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongClickAddresses(): iterable
    {
        yield 'missing field' => ['{"id": "100"}', 'Discord has no click address'];
        yield 'empty field' => ['{"id": "100", "interactions_endpoint_url": null}', 'Discord has no click address'];
        yield 'different address' => ['{"id": "100", "interactions_endpoint_url": "https://old.example/discord/clicks"}', 'Discord has a different click address (https://old.example/discord/clicks)'];
    }

    #[DataProvider('wrongClickAddresses')]
    public function testWrongClickAddressIsReportedWithExpectedOne(string $application, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, new MockResponse($application));

        $this->checkHealth();

        self::assertStringContainsString('• Discord (reminders): Click handling: '.$expected, $this->botMessages()[0] ?? '');
        self::assertStringContainsString('enter http://batchbook.test/discord/clicks', $this->botMessages()[0] ?? '');
    }

    /**
     * The address from before the interface was translated keeps working, so it needs no change in Discord.
     */
    public function testOldClickAddressRegisteredInDiscordStillWorks(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, new MockResponse('{"id": "100", "interactions_endpoint_url": "http://batchbook.test/discord/klikniecia"}'));

        $result = $this->checkHealth();

        self::assertStringContainsString('2026-03-15: all services work.', $result['output']);
        self::assertSame([], [...$this->botMessages(), ...$this->webhookMessages()]);
        $discord = $this->healthRows($this->client->request('GET', '/health'))[2];
        self::assertSame(['Discord (reminders)', 'works', 'The bot works. Click handling works. The webhook works.'], $discord);
    }

    /**
     * @return iterable<string, array{MockResponse, string, bool}>
     */
    public static function applicationFailures(): iterable
    {
        yield 'Discord error' => [new MockResponse('', ['http_code' => 500]), 'Bot: Discord responded with HTTP 500.', true];
        yield 'rate limit' => [new MockResponse('', ['http_code' => 429]), 'Bot: Discord responded with HTTP 429.', true];
        yield 'rejected token' => [new MockResponse('', ['http_code' => 401]), 'Bot: Discord rejected the token', false];
        yield 'timeout' => [new MockResponse('', ['error' => 'Idle timeout reached']), 'Bot: Discord is not responding', false];
    }

    #[DataProvider('applicationFailures')]
    public function testChannelIsCheckedUnlessItWouldFailForSameReason(MockResponse $application, string $expected, bool $channelChecked): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, $application);
        DiscordBotApi::respondTo('GET', DiscordBotApi::CHANNEL_URL, new MockResponse('', ['http_code' => 403]));

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString($expected, $result['output']);
        self::assertStringNotContainsString('Click handling', $result['output'], 'Without a response about the application the click address is unknown.');
        self::assertSame($channelChecked, str_contains($result['output'], 'Bot: no access to the channel'), $result['output']);
    }

    /**
     * @return iterable<string, array{string, MockResponse|null}>
     */
    public static function botStatesWithoutAppUrl(): iterable
    {
        yield 'bot works' => [self::BOT_TOKEN, null];
        yield 'rejected token' => [self::BOT_TOKEN, new MockResponse('', ['http_code' => 401])];
        yield 'timeout' => [self::BOT_TOKEN, new MockResponse('', ['error' => 'Idle timeout reached'])];
        yield 'no token' => ['', null];
    }

    #[DataProvider('botStatesWithoutAppUrl')]
    public function testEmptyAppUrlIsReportedOnceWhateverTheBotState(string $token, ?MockResponse $application): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot($token);
        $this->withDiscordClicks();
        $this->withoutAppUrl();
        if (null !== $application) {
            DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, $application);
        }

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertSame(1, substr_count($result['output'], 'Click handling: APP_URL is empty in app.env'), $result['output']);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function incompleteBotConfigurations(): iterable
    {
        $key = str_repeat('ab', 32);
        yield 'token without a channel ID' => [self::BOT_TOKEN, '', $key, self::DISCORD_OWNER_ID, 'DISCORD_CHANNEL_ID (README'];
        yield 'token without an Owner ID' => [self::BOT_TOKEN, self::BOT_CHANNEL_ID, $key, '', 'DISCORD_OWNER_ID (README'];
        yield 'token without a public key' => [self::BOT_TOKEN, self::BOT_CHANNEL_ID, '', self::DISCORD_OWNER_ID, 'DISCORD_PUBLIC_KEY (README'];
        yield 'token only' => [self::BOT_TOKEN, '', '', '', 'DISCORD_CHANNEL_ID, DISCORD_PUBLIC_KEY, DISCORD_OWNER_ID (README'];
        yield 'click handling without a bot' => ['', '', $key, self::DISCORD_OWNER_ID, 'DISCORD_BOT_TOKEN, DISCORD_CHANNEL_ID (README'];
    }

    #[DataProvider('incompleteBotConfigurations')]
    public function testIncompleteBotConfigurationNamesMissingVariables(string $token, string $channelId, string $publicKey, string $ownerId, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot($token, $channelId);
        $this->withDiscordClicks($publicKey, $ownerId);

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString('• Discord (reminders): Bot: incomplete configuration, empty in app.env on the server: '.$expected, $result['output']);
    }

    public function testMistypedPublicKeyIsReported(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot();
        $this->withDiscordClicks(publicKey: 'abc');

        $this->checkHealth();

        self::assertStringContainsString('• Discord (reminders): Click handling: DISCORD_PUBLIC_KEY in app.env on the server is invalid', $this->botMessages()[0] ?? '');
    }

    public function testBotWithoutWebhookWorksButNoRouteAtAllDoesNot(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withoutDiscordWebhook();

        $withoutBot = $this->checkHealth(['--dry-run' => true]);
        $this->withDiscordBot();
        $this->withDiscordClicks();
        $withBot = $this->checkHealth();

        self::assertStringContainsString('• Discord (reminders): Reminders are disabled', $withoutBot['output']);
        self::assertStringContainsString('2026-03-15: all services work.', $withBot['output']);
        $discord = $this->healthRows($this->client->request('GET', '/health'))[2];
        self::assertSame(['Discord (reminders)', 'works', 'The bot works. Click handling works.'], $discord);
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function webhookFailures(): iterable
    {
        yield 'deleted webhook' => [new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404]), 'Discord does not know the webhook (HTTP 404)'];
        yield 'Discord error' => [new MockResponse('', ['http_code' => 500]), 'Discord responded with HTTP 500.'];
        yield 'timeout' => [new MockResponse('', ['error' => 'Idle timeout reached']), 'Discord is not responding'];
    }

    #[DataProvider('webhookFailures')]
    public function testBrokenWebhookIsReportedDespiteWorkingBot(MockResponse $response, string $expected): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordWebhook::respondWith($response);

        $this->checkHealth();

        self::assertStringContainsString('• Discord (reminders): Webhook: '.$expected, $this->botMessages()[0] ?? '');
    }

    public function testEveryBrokenRouteIsListed(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('GET', DiscordBotApi::APPLICATION_URL, new MockResponse('{"id": "100"}'));
        DiscordBotApi::respondTo('GET', DiscordBotApi::CHANNEL_URL, new MockResponse('', ['http_code' => 403]));
        DiscordWebhook::respondWith(new MockResponse('', ['http_code' => 404]));

        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertMatchesRegularExpression('/^• Discord .*Bot: no access.* Click handling: Discord has no click address.* Webhook: Discord does not know the webhook/mu', $result['output']);
    }

    public function testConfiguredBotSendsMessageAndWebhookGetsNone(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('Message sent.', $result['output']);
        self::assertContains(['POST', DiscordBotApi::MESSAGES_URL], $this->botRequests());
        self::assertCount(1, $this->botMessages());
        self::assertStringStartsWith("**Service health: 1 of 4 not working**\n• Database backups: No information about backups", $this->botMessages()[0]);
        self::assertSame([], $this->webhookMessages());
    }

    public function testAfterBotFailureSameMessageGoesThroughWebhook(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();
        DiscordBotApi::respondTo('POST', DiscordBotApi::MESSAGES_URL, new MockResponse('{"message": "Missing Permissions", "code": 50013}', ['http_code' => 403]));

        $result = $this->checkHealth();

        self::assertSame(0, $result['exitCode']);
        self::assertStringStartsWith('**Service health: 1 of 4 not working**', $this->onlyDiscordMessage());
        self::assertSame([$this->onlyDiscordMessage()], $this->botMessages());
    }

    public function testDisabledMessageNamesMissingSettingsOfBothRoutes(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->withoutDiscordWebhook();

        $result = $this->checkHealth();

        self::assertStringContainsString(
            'Message disabled. Bot not configured (empty: DISCORD_BOT_TOKEN, DISCORD_CHANNEL_ID). DISCORD_WEBHOOK_URL is empty.',
            $result['output'],
        );
    }

    public function testWebhookProblemsPointToServerFileWithAppVariables(): void
    {
        DiscordWebhook::respondWith(new MockResponse('', ['http_code' => 404]));
        $unknown = $this->checkHealth(['--dry-run' => true]);
        $this->withoutDiscordWebhook();
        $missing = $this->checkHealth(['--dry-run' => true]);

        self::assertStringContainsString('replace DISCORD_WEBHOOK_URL in app.env on the server', $unknown['output']);
        self::assertStringContainsString('DISCORD_WEBHOOK_URL is empty in app.env on the server', $missing['output']);
    }

    public function testDryRunPrintsMessageAndSendsNothing(): void
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();
        $result = $this->checkHealth(['--dry-run' => true]);

        self::assertSame([], $this->botMessages());
        self::assertSame(0, $result['exitCode']);
        self::assertStringStartsWith("**Service health: 1 of 4 not working**\n• Database backups: No information about backups", $result['output']);
        self::assertSame([], $this->webhookMessages());
    }

    public function testBeforeFirstCheckDotIsUnknownAndLeadsToStatusPage(): void
    {
        $page = $this->client->request('GET', '/');

        self::assertSame(['unknown', 'Service health: unknown (no recent check)'], $this->healthDot($page));

        $page = $this->client->click($page->filter('a[data-health-dot]')->link());

        self::assertResponseIsSuccessful();
        self::assertSame('Service health', trim($page->filter('h1')->text()));
        self::assertStringContainsString('Not checked yet.', $page->filter('main')->text());
        self::assertSame([], $this->healthRows($page));
    }

    public function testAllWorkingGivesGreenDotAndPageListsEveryServiceAsWorking(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'saved app-20260315-030000.db');
        $this->setNow('2026-03-15 08:05');
        $this->checkHealth();
        $this->setNow('2026-03-15 12:00');

        $page = $this->client->request('GET', '/health');

        self::assertSame(['ok', 'Service health: all services work'], $this->healthDot($page));
        self::assertSame([
            ['Database backups', 'works', 'Last backup 15.03.2026 04:00: saved app-20260315-030000.db'],
            ['Feedback (GitHub)', 'works', 'The token works.'],
            ['Discord (reminders)', 'works', 'The webhook works.'],
            ['Login', 'works', 'The Owner\'s password is set.'],
        ], $this->healthRows($page));
        self::assertSame('15.03.2026 08:05', $page->filter('[data-health-checked-at]')->attr('title'));
    }

    public function testSomeFailingGivesOrangeDotAndPageSaysWhatToFix(): void
    {
        GitHubApi::respondWith(new MockResponse('', ['http_code' => 401]));
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->checkHealth();

        $page = $this->client->request('GET', '/health');

        self::assertSame(['partial', 'Service health: some services do not work'], $this->healthDot($page));
        $rows = $this->healthRows($page);
        self::assertSame(['Feedback (GitHub)', 'does not work'], \array_slice($rows[1], 0, 2));
        self::assertStringStartsWith('GitHub rejected the token', $rows[1][2]);
        self::assertSame('works', $rows[0][1]);
    }

    public function testAllFailingGivesRedDot(): void
    {
        $this->withoutGitHubToken();
        $this->withoutDiscordWebhook();
        $this->withOwnerPasswordHash('');
        $this->checkHealth();
        $this->restoreOwnerPasswordHash();

        $page = $this->client->request('GET', '/');

        self::assertSame(['down', 'Service health: no service works'], $this->healthDot($page));
    }

    public function testCheckOlderThan48HoursMakesDotUnknown(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->checkHealth();

        $this->setNow('2026-03-17 11:59');
        self::assertSame('ok', $this->healthDot($this->client->request('GET', '/'))[0]);

        $this->setNow('2026-03-17 12:01');
        $page = $this->client->request('GET', '/health');
        self::assertSame('unknown', $this->healthDot($page)[0]);
        self::assertStringContainsString('The last check is more than 48 hours old', $page->filter('main')->text());
    }

    public function testCheckNowButtonChecksAgainWithoutDiscordMessage(): void
    {
        $this->checkHealth();
        DiscordWebhook::reset();
        $this->backupRan('2026-03-15T11:30:00+0000', 'ok', 'saved app-20260315-113000.db');
        $this->setNow('2026-03-15 12:40');

        $this->client->request('GET', '/health');
        $this->client->submitForm('Check now');

        self::assertResponseRedirects('/health', 303);
        $page = $this->client->followRedirect();
        self::assertSame('ok', $this->healthDot($page)[0]);
        self::assertSame('15.03.2026 12:40', $page->filter('[data-health-checked-at]')->attr('title'));
        self::assertSame([], $this->webhookMessages());
    }

    public function testCheckNowRejectsInvalidCsrfToken(): void
    {
        $this->client->request('GET', '/health');
        $this->client->submitForm('Check now', ['_csrf_token' => 'invalid']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->gitHubRequests());
    }

    public function testDashboardNamesFailingServicesAndLeadsToStatusPage(): void
    {
        $this->withoutGitHubToken();
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->checkHealth();

        $page = $this->client->request('GET', '/');

        self::assertSame('Not working: Feedback (GitHub).', $this->healthNotice($page));
        $page = $this->client->click($page->selectLink('See what to fix')->link());
        self::assertSame('Service health', trim($page->filter('h1')->text()));
    }

    public function testDashboardSaysWhenServicesWereNotCheckedRecently(): void
    {
        $page = $this->client->request('GET', '/');

        self::assertSame('Service health: unknown (no recent check).', $this->healthNotice($page));
        self::assertCount(1, $page->selectLink('Check service health'));
    }

    public function testDashboardHasNoNoticeWhenAllServicesWork(): void
    {
        $this->backupRan('2026-03-15T03:00:00+0000', 'ok', 'no changes (latest copy app-20260314-030000.db)');
        $this->checkHealth();

        $page = $this->client->request('GET', '/');

        self::assertCount(0, $page->filter('[data-health-notice]'));
    }

    public function testOwnerSeesDeployedVersionOnHealthPage(): void
    {
        $this->withVersion('1.4');

        $page = $this->client->request('GET', '/health');

        self::assertSame('Version: 1.4', $page->filter('main [data-version]')->text());
        $this->logOut();
        $this->client->request('GET', '/health');
        self::assertResponseRedirects('/login?return_to=/health', 303);
    }

    public function testHealthPageShowsDevOutsideDeployment(): void
    {
        $page = $this->client->request('GET', '/health');

        self::assertSame('Version: dev', $page->filter('main [data-version]')->text());
    }

    /**
     * Changing the password or the Security Key logs out, and with both broken it is impossible to log in, so the
     * page is opened after restoring the working password.
     *
     * @return list<string>
     */
    private function loginRow(): array
    {
        $this->restoreOwnerPasswordHash();
        $this->client->request('GET', '/login');
        if (!$this->client->getResponse()->isRedirect()) {
            $this->logIn();
        }
        $rows = $this->healthRows($this->client->request('GET', '/health'));

        return $rows[3];
    }

    /**
     * The Service Health notice on the dashboard, without the link to the details.
     */
    private function healthNotice(Crawler $page): string
    {
        $notice = $page->filter('main [data-health-notice] [data-health-notice-text]');
        self::assertCount(1, $notice, 'No Service Health notice on the dashboard.');

        return trim($notice->text());
    }

    /**
     * @return array{string, string}
     */
    private function healthDot(Crawler $page): array
    {
        $dot = $page->filter('aside a[data-health-dot]');
        self::assertCount(1, $dot, 'No Service Health dot in the sidebar.');

        return [(string) $dot->attr('data-health-dot'), (string) $dot->attr('aria-label')];
    }

    /**
     * @return list<array{string, string, string}> name, state in words, description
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
     * @return list<array{string, string}> method, URL
     */
    private function botRequests(): array
    {
        return array_map(static fn (array $request): array => [$request['method'], $request['url']], DiscordBotApi::requests());
    }

    private function onlyDiscordMessage(): string
    {
        $messages = $this->webhookMessages();
        self::assertCount(1, $messages, 'Expected exactly one Discord message.');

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
