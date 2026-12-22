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
 * Baza testów funkcjonalnych: wszystko przez HTTP, zegar zamrożony.
 *
 * - Zegar (ClockInterface) jest zamrożony na DEFAULT_NOW; zmień go przez
 *   $this->setNow('2026-03-18 09:30'). Czas jest w strefie Europe/Warsaw. Ten sam zegar liczy
 *   okno limitu prób logowania i ważność ciasteczka remember-me (tests/frozen-clock.php).
 * - Baza testowa jest tworzona z migracji raz na przebieg (tests/bootstrap.php),
 *   a DAMA DoctrineTestBundle cofa zmiany po każdym teście, więc każdy test
 *   startuje na pustej bazie.
 * - Lista nastawów jest w pasku bocznym na każdej stronie ([data-batch] w nawigacji „Nastawy”).
 * - Zgłoszenia uwag trafiają do udawanego API GitHuba (Fake\GitHubApi), nigdy do prawdziwego.
 * - Przypomnienia trafiają do udawanego webhooka Discorda (Fake\DiscordWebhook), a po withDiscordBot() do udawanego
 *   API bota (Fake\DiscordBotApi).
 * - Bez backupRan() pliku stanu kopii nie ma, jak przed pierwszą kopią.
 * - Log Monologa trafia do var/log/test.log, nie do logu dev ani prod; logEntries() czyta wpisy z bieżącego testu.
 * - Każdy test zaczyna jako zalogowany Właściciel (logIn() w setUp()); logOut() przełącza na Gościa.
 */
abstract class AppWebTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected const DEFAULT_NOW = '2026-03-15 12:00:00';

    /** Hasło, którego hash jest w .env.test (OWNER_PASSWORD_HASH). */
    protected const OWNER_PASSWORD = 'haslo-wlasciciela';

    /** framework.rate_limiter.owner_login.limit */
    protected const LOGIN_LIMIT = 5;

    protected const BOT_TOKEN = 'sekret-bota';
    protected const BOT_CHANNEL_ID = '200';
    protected const DISCORD_OWNER_ID = '400';

    protected KernelBrowser $client;

    /** @var array<string, string> zmienne środowiskowe podmienione w teście => wartość sprzed podmiany */
    private array $savedEnv = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        // Liczniki limitu prób logowania są w cache, którego nie cofa transakcja bazy.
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
     * Nie podąża za przekierowaniem (sukces: 303 na stronę powrotu, złe hasło: 422 z formularzem).
     */
    protected function logIn(string $password = self::OWNER_PASSWORD, string $from = '/logowanie'): Crawler
    {
        $this->client->request('GET', $from);
        if ($this->client->getResponse()->isRedirect()) {
            $this->client->followRedirect();
        }

        return $this->client->submitForm('Zaloguj', ['login[password]' => $password]);
    }

    /**
     * Przez przycisk „Wyloguj” w pasku bocznym; dalej test działa jako Gość.
     */
    protected function logOut(): Crawler
    {
        $this->client->request('GET', '/');
        $this->client->submitForm('Wyloguj');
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
     * Aplikacja widzi pusty GITHUB_TOKEN (zgłaszanie nie jest skonfigurowane). Działa od następnego żądania.
     */
    protected function withoutGitHubToken(): void
    {
        $this->withEnv('GITHUB_TOKEN', '');
    }

    /**
     * Aplikacja widzi pusty DISCORD_WEBHOOK_URL (bez bota: przypomnienia wyłączone). Działa od następnego polecenia.
     */
    protected function withoutDiscordWebhook(): void
    {
        $this->withEnv('DISCORD_WEBHOOK_URL', '');
    }

    /**
     * Aplikacja ma skonfigurowanego bota; pusta wartość = brak tej zmiennej. Działa od następnego polecenia.
     */
    protected function withDiscordBot(string $token = self::BOT_TOKEN, string $channelId = self::BOT_CHANNEL_ID): void
    {
        $this->withEnv('DISCORD_BOT_TOKEN', $token);
        $this->withEnv('DISCORD_CHANNEL_ID', $channelId);
    }

    /**
     * Aplikacja ma skonfigurowany odbiór kliknięć; pusta wartość = brak tej zmiennej. Działa od następnego żądania.
     *
     * @param string|null $publicKey null = klucz pary, którą podpisuje discordKeyPair()
     */
    protected function withDiscordClicks(?string $publicKey = null, string $ownerId = self::DISCORD_OWNER_ID): void
    {
        $this->withEnv('DISCORD_PUBLIC_KEY', $publicKey ?? bin2hex(sodium_crypto_sign_publickey(self::discordKeyPair())));
        $this->withEnv('DISCORD_OWNER_ID', $ownerId);
    }

    /**
     * Klucz tylko do testów, w miejsce klucza aplikacji Discorda.
     *
     * @return non-empty-string
     */
    protected static function discordKeyPair(): string
    {
        return sodium_crypto_sign_seed_keypair(str_repeat('t', \SODIUM_CRYPTO_SIGN_SEEDBYTES));
    }

    /**
     * Aplikacja widzi pusty APP_URL (przypomnienia bez linków). Działa od następnego polecenia.
     */
    protected function withoutAppUrl(): void
    {
        $this->withEnv('APP_URL', '');
    }

    /**
     * Aplikacja widzi podany OWNER_PASSWORD_HASH, pusty = logowanie nieskonfigurowane. Działa od następnego żądania.
     */
    protected function withOwnerPasswordHash(string $hash): void
    {
        $this->withEnv('OWNER_PASSWORD_HASH', $hash);
    }

    /**
     * Ten sam hash co w .env.test, więc ciasteczko zalogowanego Właściciela znów jest ważne.
     */
    protected function restoreOwnerPasswordHash(): void
    {
        $name = 'OWNER_PASSWORD_HASH';
        if (isset($this->savedEnv[$name])) {
            $_ENV[$name] = $_SERVER[$name] = $this->savedEnv[$name];
        }
    }

    /**
     * Aplikacja działa jak z obrazu podanej Wersji. Działa od następnego żądania.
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
     * Pusta wartość wyłącza logowanie Kluczem.
     */
    protected function withSecurityKey(string $configuration): void
    {
        $this->withEnv('OWNER_SECURITY_KEY', $configuration);
    }

    private function withEnv(string $name, string $value): void
    {
        $this->savedEnv[$name] ??= (string) ($_ENV[$name] ?? $_SERVER[$name] ?? '');
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    /**
     * Uruchamia polecenie konsoli na świeżym kontenerze (jak klient przed każdym żądaniem),
     * więc widzi dane dodane przez HTTP i bieżące zmienne środowiskowe.
     *
     * @param array<string, string|bool|list<string>> $input np. ['command' => 'app:reminders:send', '--date' => '2026-03-15']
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
     * Bez żądań sprawdzających (inne niż POST).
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
     * Zapisuje plik stanu kopii zapasowych, tak jak skrypt kopii (bin/backup-db.sh) po przebiegu.
     *
     * @param string $at     czas przebiegu w formacie skryptu, np. '2026-03-15T03:00:00+0000'
     * @param string $result 'ok' albo 'error'
     */
    protected function backupRan(string $at, string $result, string $message): void
    {
        file_put_contents($this->backupStatusFile(), sprintf("result=%s\nat=%s\nmessage=%s\n", $result, $at, $message));
    }

    /**
     * Zapisuje plik stanu kopii o dowolnej treści (np. uszkodzony).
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
            self::assertIsArray($entry, 'Każda linia logu to obiekt JSON.');
            foreach (['message', 'level_name', 'channel', 'datetime'] as $field) {
                self::assertIsString($entry[$field] ?? null, sprintf('Wpis logu bez pola „%s”: %s', $field, $line));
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
     * Pliki stanu kopii, stanu usług i log leżą poza bazą, więc nie cofa ich transakcja testu.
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
     * Ścieżka z config/packages/monolog.yaml (when@test).
     */
    private function logFile(): string
    {
        return static::getContainer()->getParameter('kernel.logs_dir').'/test.log';
    }

    /**
     * Zwraca odpowiedź (sukces 200, błąd walidacji 422, błąd GitHuba 502, brak konfiguracji 503;
     * 503 tylko gdy token zniknie po otwarciu strony, bo bez niego dialog nie ma formularza).
     *
     * @param array<string, string> $values dodatkowe pola, np. ['feedback[_token]' => 'zly-token']
     */
    protected function reportFeedback(string $title, string $description = '', string $from = '/', array $values = []): Crawler
    {
        $this->client->request('GET', $from);

        return $this->client->submitForm('Wyślij zgłoszenie', [
            'feedback[title]' => $title,
            'feedback[description]' => $description,
        ] + $values);
    }

    /**
     * Dialog „Zgłoś uwagę” (element <dialog>, wspólny dla wszystkich stron).
     */
    protected function feedbackDialog(Crawler $page): Crawler
    {
        $dialog = $page->filter('dialog[data-feedback-dialog]');
        self::assertCount(1, $dialog, 'Brak dialogu „Zgłoś uwagę”.');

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
     * Nie podąża za przekierowaniem (sukces: 303 na pulpit, błąd walidacji: 422 z formularzem).
     */
    protected function addBatch(string $name, string $type = 'wine', string $startDate = '', string $description = ''): void
    {
        $this->client->request('GET', '/nastawy/nowy');
        $this->client->submitForm('Zapisz', [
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

        return $this->client->clickLink('Edytuj nastaw');
    }

    /**
     * Nie podąża za przekierowaniem.
     *
     * @param array<string, string> $values np. ['_csrf_token' => 'zly'] do testów odrzucenia
     */
    protected function deleteBatch(string $name, array $values = []): void
    {
        $this->openBatchEdit($name);
        $this->client->submitForm('Usuń nastaw', $values);
    }

    /**
     * Wysyła formularz szybkiego wpisu na aktualnie otwartej stronie nastawu.
     *
     * @param string $occurredAt format pola date, np. '2026-03-15'; null = zostaw domyślny
     */
    protected function addEntry(string $note, ?string $occurredAt = null): Crawler
    {
        $values = ['entry[note]' => $note];
        if (null !== $occurredAt) {
            $values['entry[occurredAt]'] = $occurredAt;
        }

        $crawler = $this->client->submitForm('Dodaj', $values);

        return $this->client->getResponse()->isRedirect() ? $this->client->followRedirect() : $crawler;
    }

    protected function entryWithNote(Crawler $page, string $note): Crawler
    {
        $entry = $page->filter('[data-entry]')->reduce(
            static fn (Crawler $e): bool => trim($e->filter('[data-entry-note]')->text()) === $note,
        );
        self::assertCount(1, $entry, sprintf('Brak wpisu „%s” w dzienniku.', $note));

        return $entry;
    }

    protected function openEntryEdit(string $note): Crawler
    {
        $entry = $this->entryWithNote($this->client->getCrawler(), $note);

        return $this->client->click($entry->selectLink('Edytuj wpis')->link());
    }

    /**
     * Edytuje wpis o podanej notatce (pola entry_edit[occurredAt|status|note], status: planned|done|cancelled).
     *
     * @param array<string, string> $values
     */
    protected function editEntry(string $note, array $values): Crawler
    {
        $this->openEntryEdit($note);
        $crawler = $this->client->submitForm('Zapisz', $values);

        return $this->client->getResponse()->isRedirect() ? $this->client->followRedirect() : $crawler;
    }

    /**
     * Nie podąża za przekierowaniem.
     *
     * @param array<string, string> $values np. ['_csrf_token' => 'zly'] do testów odrzucenia
     */
    protected function deleteEntry(string $note, array $values = []): void
    {
        $this->openEntryEdit($note);
        $this->client->submitForm('Usuń wpis', $values);
    }

    protected function assertBatchNotFoundPage(): void
    {
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('main h1', 'Nie ma takiego nastawu');
        self::assertSelectorExists('head meta[name="turbo-visit-control"][content="reload"]');
    }

    protected function sidebarItem(Crawler $page, string $name): Crawler
    {
        $item = $page->filter('[data-batch]')->reduce(
            static fn (Crawler $b): bool => trim($b->filter('[data-batch-name]')->text()) === $name,
        );
        self::assertGreaterThan(0, $item->count(), sprintf('Brak nastawu „%s” w pasku bocznym.', $name));

        return $item->first();
    }

    /**
     * @return array<string, string> nazwa nastawu => data ostatniego wpisu (dd.mm.rrrr lub pusta)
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
     * @return list<array{string, string, string}> nazwa, typ, data rozpoczęcia (dd.mm.rrrr z atrybutu title lub pusta)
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
     * Teksty paska bocznego, tak jak widzi je użytkownik (daty względne).
     *
     * @return array<string, array{type: string, start: string, last: string, plan: string}> nazwa nastawu => teksty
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
     * @return list<array{string, string}> data wpisu (dd.mm.rrrr), notatka
     */
    protected function journal(Crawler $crawler): array
    {
        return $crawler->filter('[data-entry]')->each(static fn (Crawler $entry): array => [
            trim($entry->filter('[data-entry-occurred-at]')->text()),
            trim($entry->filter('[data-entry-note]')->text()),
        ]);
    }
}
