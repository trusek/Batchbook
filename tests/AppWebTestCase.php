<?php

namespace App\Tests;

use App\Kernel;
use App\Tests\Fake\DiscordBotApi;
use App\Tests\Fake\DiscordWebhook;
use App\Tests\Fake\GitHubApi;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The base of functional tests: everything over HTTP, the clock frozen.
 *
 * - The clock (ClockInterface) is frozen at DEFAULT_NOW; change it with $this->setNow('2026-03-18 09:30'). Times are in
 *   the Europe/Warsaw zone. The same clock counts the window of the login attempt limit and the validity of the
 *   remember-me cookie (tests/frozen-clock.php).
 * - The test database is created from migrations once per run (tests/bootstrap.php), and DAMA DoctrineTestBundle rolls
 *   back changes after every test, so every test starts with an empty database.
 * - The batch list is in the sidebar on every page ([data-batch] in the "Batches" navigation).
 * - Feedback reports go to a fake GitHub API (Fake\GitHubApi), never to the real one.
 * - Reminders go to a fake Discord webhook (Fake\DiscordWebhook), and after withDiscordBot() to a fake bot API
 *   (Fake\DiscordBotApi).
 * - Without backupRan() there is no backup status file, as before the first backup.
 * - The Monolog log goes to var/log/test.log, not to the dev or prod log; logEntries() reads the records of the current test.
 * - Every test starts as the logged-in Owner (logIn() in setUp()); logOut() switches to a Guest.
 * - Pages are in English, the default language; chooseLanguage() switches it, as the sidebar button does.
 */
abstract class AppWebTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected const DEFAULT_NOW = '2026-03-15 12:00:00';

    /** The password whose hash is in .env.test (OWNER_PASSWORD_HASH). */
    protected const OWNER_PASSWORD = 'haslo-wlasciciela';

    /** framework.rate_limiter.owner_login.limit */
    protected const LOGIN_LIMIT = 5;

    protected const BOT_TOKEN = 'bot-secret';
    protected const BOT_CHANNEL_ID = '200';
    protected const DISCORD_OWNER_ID = '400';

    protected KernelBrowser $client;

    /** @var array<string, string> environment variables replaced in the test => the value before that */
    private array $savedEnv = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        // The counters of the login attempt limit are in the cache, which the database transaction does not
        // roll back.
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->setNow(self::DEFAULT_NOW);
        GitHubApi::reset();
        DiscordWebhook::reset();
        DiscordBotApi::reset();
        $this->removeStatusFiles();
        $this->logIn();
        self::assertResponseRedirects();
    }

    /**
     * Does not follow the redirect (success: 303 to the return page, wrong password: 422 with the form).
     */
    protected function logIn(string $password = self::OWNER_PASSWORD, string $from = '/login'): Crawler
    {
        $this->client->request('GET', $from);
        if ($this->client->getResponse()->isRedirect()) {
            $this->client->followRedirect();
        }

        return $this->client->submitForm('Log in', ['login[password]' => $password]);
    }

    /**
     * With the "Log out" button in the sidebar; from then on the test acts as a Guest.
     */
    protected function logOut(): Crawler
    {
        $this->client->request('GET', '/');
        $this->client->submitForm('Log out');
        self::assertResponseRedirects('/', 303);

        return $this->client->followRedirect();
    }

    protected function tearDown(): void
    {
        $this->removeStatusFiles();
        foreach ($this->savedEnv as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        parent::tearDown();
    }

    /**
     * The application sees an empty GITHUB_TOKEN (feedback is not configured). Takes effect from the next
     * request.
     */
    protected function withoutGitHubToken(): void
    {
        $this->withEnv('GITHUB_TOKEN', '');
    }

    /**
     * The application sees an empty DISCORD_WEBHOOK_URL (without a bot: reminders disabled). Takes effect from
     * the next command.
     */
    protected function withoutDiscordWebhook(): void
    {
        $this->withEnv('DISCORD_WEBHOOK_URL', '');
    }

    /**
     * The application has a configured bot; an empty value = that variable is missing. Takes effect from the
     * next command.
     */
    protected function withDiscordBot(string $token = self::BOT_TOKEN, string $channelId = self::BOT_CHANNEL_ID): void
    {
        $this->withEnv('DISCORD_BOT_TOKEN', $token);
        $this->withEnv('DISCORD_CHANNEL_ID', $channelId);
    }

    /**
     * The application has click handling configured; an empty value = that variable is missing. Takes effect
     * from the next request.
     *
     * @param string|null $publicKey null = the key of the pair discordKeyPair() signs with
     */
    protected function withDiscordClicks(?string $publicKey = null, string $ownerId = self::DISCORD_OWNER_ID): void
    {
        $this->withEnv('DISCORD_PUBLIC_KEY', $publicKey ?? bin2hex(sodium_crypto_sign_publickey(self::discordKeyPair())));
        $this->withEnv('DISCORD_OWNER_ID', $ownerId);
    }

    /**
     * A key for tests only, in place of the key of the Discord application.
     *
     * @return non-empty-string
     */
    protected static function discordKeyPair(): string
    {
        return sodium_crypto_sign_seed_keypair(str_repeat('t', \SODIUM_CRYPTO_SIGN_SEEDBYTES));
    }

    /**
     * The application sees an empty APP_URL (reminders without links). Takes effect from the next command.
     */
    protected function withoutAppUrl(): void
    {
        $this->withEnv('APP_URL', '');
    }

    /**
     * The application sees the given OWNER_PASSWORD_HASH, empty = login not configured. Takes effect from the
     * next request.
     */
    protected function withOwnerPasswordHash(string $hash): void
    {
        $this->withEnv('OWNER_PASSWORD_HASH', $hash);
    }

    /**
     * The same hash as in .env.test, so the cookie of the logged-in Owner is valid again.
     */
    protected function restoreOwnerPasswordHash(): void
    {
        $name = 'OWNER_PASSWORD_HASH';
        if (isset($this->savedEnv[$name])) {
            $_ENV[$name] = $_SERVER[$name] = $this->savedEnv[$name];
        }
    }

    /**
     * The application runs as from an image of the given Version. Takes effect from the next request.
     */
    protected function withVersion(string $version): void
    {
        $this->withEnv('APP_VERSION', $version);
    }

    protected function withAppUrl(string $url): void
    {
        $this->withEnv('APP_URL', $url);
    }

    /**
     * An empty value disables Security Key login.
     */
    protected function withSecurityKey(string $configuration): void
    {
        $this->withEnv('OWNER_SECURITY_KEY', $configuration);
    }

    protected function withAppLocale(string $locale): void
    {
        $this->withEnv('APP_LOCALE', $locale);
    }

    protected function chooseLanguage(string $nativeName): Crawler
    {
        $this->client->submitForm($nativeName);

        return $this->client->followRedirect();
    }

    private function withEnv(string $name, string $value): void
    {
        $this->savedEnv[$name] ??= (string) ($_ENV[$name] ?? $_SERVER[$name] ?? '');
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    /**
     * Runs a console command in a fresh container (like the client before every request), so it sees data
     * added over HTTP and the current environment variables.
     *
     * @param array<string, string|bool|list<string>> $input e.g. ['command' => 'app:reminders:send', '--date' => '2026-03-15']
     *
     * @return array{exitCode: int, output: string, errorOutput: string}
     */
    protected function console(array $input): array
    {
        $kernel = $this->client->getKernel();
        $kernel->shutdown();
        $kernel->boot();

        $application = new Application($kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $exitCode = $tester->run($input, ['capture_stderr_separately' => true]);

        return [
            'exitCode' => $exitCode,
            'output' => $tester->getDisplay(),
            'errorOutput' => $tester->getErrorOutput(),
        ];
    }

    /**
     * @return list<array{method: string, url: string, options: array<string, mixed>}>
     */
    protected function webhookRequests(): array
    {
        return DiscordWebhook::requests();
    }

    /**
     * @return list<string>
     */
    protected function webhookMessages(): array
    {
        return $this->messagesIn($this->webhookRequests());
    }

    /**
     * @return list<string>
     */
    protected function botMessages(): array
    {
        return $this->messagesIn(DiscordBotApi::requests());
    }

    /**
     * Without checking requests (other than POST).
     *
     * @param list<array{method: string, url: string, options: array<string, mixed>}> $requests
     *
     * @return list<string>
     */
    private function messagesIn(array $requests): array
    {
        $messages = [];
        foreach ($requests as $request) {
            if ('POST' !== $request['method']) {
                continue;
            }
            $body = $request['options']['body'] ?? '';
            self::assertIsString($body);
            $json = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($json);
            self::assertIsString($json['content'] ?? null);
            $messages[] = $json['content'];
        }

        return $messages;
    }

    /**
     * Writes the backup status file the way the backup script (bin/backup-db.sh) does after a run.
     *
     * @param string $at     time of the run in the script's format, e.g. '2026-03-15T03:00:00+0000'
     * @param string $result 'ok' or 'error'
     */
    protected function backupRan(string $at, string $result, string $message): void
    {
        file_put_contents($this->backupStatusFile(), sprintf("result=%s\nat=%s\nmessage=%s\n", $result, $at, $message));
    }

    /**
     * Writes a backup status file with any content (e.g. a damaged one).
     */
    protected function writeBackupStatus(string $content): void
    {
        file_put_contents($this->backupStatusFile(), $content);
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>, extra: array<string, mixed>, level: int, level_name: string, channel: string, datetime: string}>
     */
    protected function logEntries(): array
    {
        if (!is_file($this->logFile())) {
            return [];
        }

        $entries = [];
        foreach (file($this->logFile(), \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $entry = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($entry, 'Every log line is a JSON object.');
            foreach (['message', 'level_name', 'channel', 'datetime'] as $field) {
                self::assertIsString($entry[$field] ?? null, sprintf('Log record without the "%s" field: %s', $field, $line));
            }
            self::assertIsInt($entry['level'] ?? null);
            self::assertIsArray($entry['context'] ?? null);
            self::assertIsArray($entry['extra'] ?? null);
            /** @var array{message: string, context: array<string, mixed>, extra: array<string, mixed>, level: int, level_name: string, channel: string, datetime: string} $entry */
            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>, extra: array<string, mixed>, level: int, level_name: string, channel: string, datetime: string}>
     */
    protected function loginLogEntries(): array
    {
        return array_values(array_filter($this->logEntries(), static fn (array $entry): bool => 'login' === $entry['channel']));
    }

    protected function logContents(): string
    {
        return is_file($this->logFile()) ? (string) file_get_contents($this->logFile()) : '';
    }

    /**
     * The backup status and service status files and the log are outside the database, so the test's
     * transaction does not roll them back.
     */
    private function removeStatusFiles(): void
    {
        foreach ([$this->backupStatusFile(), $this->serviceStatusFile(), $this->logFile()] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function backupStatusFile(): string
    {
        return static::getContainer()->getParameter('app.backup_status_file');
    }

    private function serviceStatusFile(): string
    {
        return static::getContainer()->getParameter('app.service_status_file');
    }

    /**
     * The path from config/packages/monolog.yaml (when@test).
     */
    private function logFile(): string
    {
        return static::getContainer()->getParameter('kernel.logs_dir').'/test.log';
    }

    /**
     * Returns the response (success 200, validation error 422, GitHub error 502, no configuration 503; 503
     * only when the token disappears after the page was opened, because without it the dialog has no form).
     *
     * @param array<string, string> $values extra fields, e.g. ['feedback[_token]' => 'bad-token']
     */
    protected function reportFeedback(string $title, string $description = '', string $from = '/', array $values = []): Crawler
    {
        $this->client->request('GET', $from);

        return $this->client->submitForm('Send report', [
            'feedback[title]' => $title,
            'feedback[description]' => $description,
        ] + $values);
    }

    /**
     * The "Report feedback" dialog (the <dialog> element, shared by all pages).
     */
    protected function feedbackDialog(Crawler $page): Crawler
    {
        $dialog = $page->filter('dialog[data-feedback-dialog]');
        self::assertCount(1, $dialog, 'No "Report feedback" dialog.');

        return $dialog;
    }

    /**
     * @return list<array{method: string, url: string, options: array<string, mixed>}>
     */
    protected function gitHubRequests(): array
    {
        return GitHubApi::requests();
    }

    protected function setNow(string $localDateTime): void
    {
        static::mockTime(new \DateTimeImmutable($localDateTime, new \DateTimeZone(Kernel::TIMEZONE)));
    }

    /**
     * Does not follow the redirect (success: 303 to the dashboard, validation error: 422 with the form).
     */
    protected function addBatch(string $name, string $type = 'wine', string $startDate = '', string $description = ''): void
    {
        $this->client->request('GET', '/batches/new');
        $this->client->submitForm('Save', [
            'batch[name]' => $name,
            'batch[type]' => $type,
            'batch[startDate]' => $startDate,
            'batch[description]' => $description,
        ]);
    }

    protected function openBatch(string $name): Crawler
    {
        $crawler = $this->client->request('GET', '/');

        return $this->client->click($this->sidebarItem($crawler, $name)->filter('a')->link());
    }

    protected function openBatchEdit(string $name): Crawler
    {
        $this->openBatch($name);

        return $this->client->clickLink('Edit batch');
    }

    /**
     * Does not follow the redirect.
     *
     * @param array<string, string> $values e.g. ['_csrf_token' => 'bad'] for testing rejection
     */
    protected function deleteBatch(string $name, array $values = []): void
    {
        $this->openBatchEdit($name);
        $this->client->submitForm('Delete batch', $values);
    }

    /**
     * Submits the quick entry form on the currently open batch page.
     *
     * @param string $occurredAt format of the date field, e.g. '2026-03-15'; null = leave the default
     */
    protected function addEntry(string $note, ?string $occurredAt = null): Crawler
    {
        $values = ['entry[note]' => $note];
        if (null !== $occurredAt) {
            $values['entry[occurredAt]'] = $occurredAt;
        }

        $crawler = $this->client->submitForm('Add', $values);

        return $this->client->getResponse()->isRedirect() ? $this->client->followRedirect() : $crawler;
    }

    protected function entryWithNote(Crawler $page, string $note): Crawler
    {
        $entry = $page->filter('[data-entry]')->reduce(
            static fn (Crawler $e): bool => trim($e->filter('[data-entry-note]')->text()) === $note,
        );
        self::assertCount(1, $entry, sprintf('No entry "%s" in the journal.', $note));

        return $entry;
    }

    protected function openEntryEdit(string $note): Crawler
    {
        $entry = $this->entryWithNote($this->client->getCrawler(), $note);

        return $this->client->click($entry->selectLink('Edit entry')->link());
    }

    /**
     * Does not follow the redirect.
     *
     * @param array<string, string> $values e.g. ['_csrf_token' => 'bad'] for testing rejection
     */
    protected function deleteEntry(string $note, array $values = []): void
    {
        $this->openEntryEdit($note);
        $this->client->submitForm('Delete entry', $values);
    }

    protected function assertBatchNotFoundPage(): void
    {
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('main h1', 'Batch not found');
        self::assertSelectorExists('head meta[name="turbo-visit-control"][content="reload"]');
    }

    protected function sidebarItem(Crawler $page, string $name): Crawler
    {
        $item = $page->filter('[data-batch]')->reduce(
            static fn (Crawler $b): bool => trim($b->filter('[data-batch-name]')->text()) === $name,
        );
        self::assertGreaterThan(0, $item->count(), sprintf('No batch "%s" in the sidebar.', $name));

        return $item->first();
    }

    /**
     * @return array<string, string> batch name => date of the last entry (dd.mm.yyyy or empty)
     */
    protected function lastEntryDates(Crawler $crawler): array
    {
        $dates = [];
        $crawler->filter('[data-batch]')->each(static function (Crawler $row) use (&$dates): void {
            $dates[trim($row->filter('[data-batch-name]')->text())] = (string) $row->filter('[data-batch-last-entry-at]')->attr('title');
        });

        return $dates;
    }

    /**
     * @return list<array{string, string, string}> name, type, start date (dd.mm.yyyy from the title attribute, or empty)
     */
    protected function batchRows(Crawler $crawler): array
    {
        return $crawler->filter('[data-batch]')->each(static fn (Crawler $row): array => [
            trim($row->filter('[data-batch-name]')->text()),
            trim($row->filter('[data-batch-type]')->text()),
            (string) $row->filter('[data-batch-start-date]')->attr('title'),
        ]);
    }

    /**
     * The sidebar texts as the user sees them (relative dates).
     *
     * @return array<string, array{type: string, start: string, last: string, plan: string}> batch name => texts
     */
    protected function sidebar(Crawler $crawler): array
    {
        $items = [];
        $crawler->filter('[data-batch]')->each(static function (Crawler $row) use (&$items): void {
            $plan = $row->filter('[data-batch-next-plan]');
            $items[trim($row->filter('[data-batch-name]')->text())] = [
                'type' => trim($row->filter('[data-batch-type]')->text()),
                'start' => trim($row->filter('[data-batch-start-date]')->text()),
                'last' => trim($row->filter('[data-batch-last-entry-at]')->text()),
                'plan' => $plan->count() > 0 ? trim($plan->text()) : '',
            ];
        });

        return $items;
    }

    /**
     * @return list<array{string, string}> entry date (dd.mm.yyyy), note
     */
    protected function journal(Crawler $crawler): array
    {
        return $crawler->filter('[data-entry]')->each(static fn (Crawler $entry): array => [
            trim($entry->filter('[data-entry-occurred-at]')->text()),
            trim($entry->filter('[data-entry-note]')->text()),
        ]);
    }
}
