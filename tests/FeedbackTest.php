<?php

namespace App\Tests;

use App\Tests\Fake\GitHubApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * „Zgłoś uwagę”: dialog w pasku bocznym zakłada issue w trusek/Batchbook przez API GitHuba (ADR 0001).
 * GitHub jest udawany (Fake\GitHubApi).
 */
final class FeedbackTest extends AppWebTestCase
{
    public function testButtonAndDialogFormAreInSidebarOnEveryPage(): void
    {
        $this->addBatch('Wino z aronii');
        $pages = [
            'pulpit' => $this->client->request('GET', '/'),
            'nowy nastaw' => $this->client->request('GET', '/nastawy/nowy'),
            'strona nastawu' => $this->openBatch('Wino z aronii'),
        ];
        $batchPath = $this->client->getRequest()->getPathInfo();
        $pages['edycja nastawu'] = $this->openBatchEdit('Wino z aronii');
        $paths = ['pulpit' => '/', 'nowy nastaw' => '/nastawy/nowy', 'strona nastawu' => $batchPath, 'edycja nastawu' => $batchPath.'/edycja'];

        foreach ($pages as $name => $page) {
            $button = $page->filter('aside button')->reduce(static fn ($b): bool => 'Zgłoś uwagę' === trim($b->text()));
            self::assertCount(1, $button, $name);
            self::assertSame('feedback-dialog', $button->attr('aria-controls'), $name);
            $dialog = $this->feedbackDialog($page);
            self::assertSame('feedback-dialog', $dialog->attr('id'));
            self::assertNull($dialog->attr('open'), sprintf('%s: dialog zamknięty, dopóki się go nie otworzy', $name));
            self::assertSame($paths[$name], $dialog->filter('[name="feedback[path]"]')->attr('value'), $name);
        }
    }

    public function testWithoutTokenDialogSaysWhatIsMissingInsteadOfForm(): void
    {
        $this->withoutGitHubToken();

        $page = $this->client->request('GET', '/');

        self::assertCount(1, $page->filter('aside button:contains("Zgłoś uwagę")'), 'Przycisk jest także bez konfiguracji.');
        $dialog = $this->feedbackDialog($page);
        self::assertStringContainsString('Zgłaszanie nie jest skonfigurowane: brak GITHUB_TOKEN w .env, patrz README.', $dialog->text());
        self::assertCount(0, $dialog->filter('form'));
    }

    public function testReportWithoutTokenIsNotSent(): void
    {
        $this->client->request('GET', '/');
        $form = $this->client->getCrawler()->selectButton('Wyślij zgłoszenie')->form(['feedback[title]' => 'Coś']);
        $this->withoutGitHubToken();

        $page = $this->client->submit($form);

        self::assertResponseStatusCodeSame(503);
        self::assertStringContainsString('Zgłaszanie nie jest skonfigurowane', $this->feedbackDialog($page)->text());
        self::assertSame([], $this->gitHubRequests());
    }

    public function testReportCreatesIssueAndShowsItsNumberAndLink(): void
    {
        $page = $this->reportFeedback('Brakuje sortowania', 'Chcę sortować nastawy po dacie.');

        self::assertResponseIsSuccessful();
        $dialog = $this->feedbackDialog($page);
        self::assertStringContainsString('Zgłoszono uwagę #101', $dialog->text());
        self::assertSame('https://github.com/trusek/Batchbook/issues/101', $dialog->selectLink('#101')->attr('href'));
        self::assertCount($dialog->filter('form')->count(), $dialog->filter('[hidden] form'), 'Po sukcesie formularz jest ukryty.');

        $requests = $this->gitHubRequests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame('https://api.github.com/repos/trusek/Batchbook/issues', $requests[0]['url']);
        self::assertSame([
            'title' => 'Brakuje sortowania',
            'body' => "Chcę sortować nastawy po dacie.\n\nZgłoszono z: `/`",
            'labels' => ['needs-triage'],
        ], $this->sentIssue($requests[0]));
        $headers = $requests[0]['options']['normalized_headers'] ?? [];
        self::assertIsArray($headers);
        self::assertSame(['Authorization: Bearer test-token'], $headers['authorization'] ?? null);
        self::assertSame(['Accept: application/vnd.github+json'], $headers['accept'] ?? null);
    }

    public function testAfterSuccessDialogHoldsEmptyFormForNextReport(): void
    {
        $page = $this->reportFeedback('Brakuje sortowania', 'Chcę sortować nastawy po dacie.', '/nastawy/nowy');

        $blank = $this->feedbackDialog($page)->filter('[data-feedback-form]');
        self::assertCount(1, $blank, 'Po zamknięciu dialogu kontroler pokazuje ten pusty formularz.');
        self::assertNotNull($blank->attr('hidden'));
        self::assertSame('', (string) $blank->filter('#feedback_title')->attr('value'));
        self::assertSame('', $blank->filter('#feedback_description')->text());
        self::assertSame('/nastawy/nowy', $blank->filter('[name="feedback[path]"]')->attr('value'));
        self::assertCount(1, $blank->selectButton('Wyślij zgłoszenie'));
    }

    public function testFooterHasPathOfReportingPageWithoutBatchData(): void
    {
        $this->addBatch('Wino z aronii', 'wine', '2026-03-01', 'Tajny przepis babci');
        $this->openBatch('Wino z aronii');
        $batchPath = $this->client->getRequest()->getPathInfo();
        self::assertMatchesRegularExpression('#^/nastawy/\d+$#', $batchPath);

        $this->reportFeedback('Dziennik się nie przewija', from: $batchPath.'?x=1');

        $issue = $this->sentIssue($this->gitHubRequests()[0]);
        self::assertSame(sprintf('Zgłoszono z: `%s`', $batchPath), $issue['body']);
        self::assertStringNotContainsString('aronii', (string) json_encode($issue));
        self::assertStringNotContainsString('babci', (string) json_encode($issue));
    }

    public function testBlankDescriptionGivesBodyWithFooterOnly(): void
    {
        $this->reportFeedback('Krótka myśl', "  \n ", '/nastawy/nowy');

        self::assertSame('Zgłoszono z: `/nastawy/nowy`', $this->sentIssue($this->gitHubRequests()[0])['body']);
    }

    public function testBlankTitleIsRejectedAtFieldAndNothingIsSent(): void
    {
        $page = $this->reportFeedback('   ', 'Sam opis bez tytułu.');

        self::assertResponseStatusCodeSame(422);
        $dialog = $this->feedbackDialog($page);
        $titleRow = $dialog->filter('#feedback_title')->ancestors()->first();
        self::assertStringContainsString('Wpisz tytuł zgłoszenia.', $titleRow->text());
        self::assertSame('Sam opis bez tytułu.', $dialog->filter('#feedback_description')->text());
        self::assertSame([], $this->gitHubRequests());
    }

    public function testInvalidCsrfTokenIsRejectedAndNothingIsSent(): void
    {
        $this->reportFeedback('Uwaga z obcej strony', values: ['feedback[_token]' => 'zly-token']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->gitHubRequests());
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function gitHubFailures(): iterable
    {
        yield '401 nieprawidłowy lub wygasły token' => [
            new MockResponse('{"message":"Bad credentials"}', ['http_code' => 401]),
            'GitHub odrzucił token: jest nieprawidłowy albo wygasł. Wygeneruj nowy token i podmień GITHUB_TOKEN w .env',
        ];
        yield '403 brak uprawnień' => [
            new MockResponse('{"message":"Resource not accessible by personal access token"}', ['http_code' => 403]),
            'Token nie ma uprawnień do zakładania issue w trusek/Batchbook.',
        ];
        yield '404 brak dostępu do repozytorium' => [
            new MockResponse('{"message":"Not Found"}', ['http_code' => 404]),
            'Token nie ma uprawnień do zakładania issue w trusek/Batchbook.',
        ];
        yield '500 błąd GitHuba' => [
            new MockResponse('', ['http_code' => 500]),
            'GitHub nie odpowiada, spróbuj później.',
        ];
        yield 'przekroczony czas' => [
            new MockResponse('', ['error' => 'Idle timeout reached for "https://api.github.com/repos/trusek/Batchbook/issues".']),
            'GitHub nie odpowiada, spróbuj później.',
        ];
        yield 'nieoczekiwana odpowiedź 201' => [
            new MockResponse('nie JSON', ['http_code' => 201]),
            'GitHub nie odpowiada, spróbuj później.',
        ];
    }

    #[DataProvider('gitHubFailures')]
    public function testGitHubFailureShowsMessageAndKeepsTypedText(MockResponse $response, string $message): void
    {
        GitHubApi::respondWith($response);

        $page = $this->reportFeedback('Brakuje sortowania', "Po dacie\ni po nazwie.");

        self::assertResponseStatusCodeSame(502);
        $dialog = $this->feedbackDialog($page);
        self::assertStringContainsString($message, $dialog->filter('[role="alert"]')->text());
        self::assertSame('Brakuje sortowania', $dialog->filter('#feedback_title')->attr('value'));
        self::assertSame("Po dacie\ni po nazwie.", $dialog->filter('#feedback_description')->text(normalizeWhitespace: false));
        self::assertSame('/', $dialog->filter('[name="feedback[path]"]')->attr('value'));
        self::assertCount(1, $dialog->selectButton('Wyślij zgłoszenie'), 'Można ponowić.');
    }

    /**
     * @param array{options: array<string, mixed>} $request
     *
     * @return array<mixed>
     */
    private function sentIssue(array $request): array
    {
        $body = $request['options']['body'] ?? '';
        self::assertIsString($body);

        return (array) json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
    }
}
