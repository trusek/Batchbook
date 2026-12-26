<?php

namespace App\Tests;

use App\Tests\Fake\GitHubApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * "Report feedback": the dialog in the sidebar creates an issue in trusek/Batchbook through the GitHub API (ADR 0001).
 * GitHub is faked (Fake\GitHubApi).
 */
final class FeedbackTest extends AppWebTestCase
{
    public function testButtonAndDialogFormAreInSidebarOnEveryPage(): void
    {
        $this->addBatch('Chokeberry wine');
        $pages = [
            'dashboard' => $this->client->request('GET', '/'),
            'new batch' => $this->client->request('GET', '/batches/new'),
            'batch page' => $this->openBatch('Chokeberry wine'),
        ];
        $batchPath = $this->client->getRequest()->getPathInfo();
        $pages['batch edit'] = $this->openBatchEdit('Chokeberry wine');
        $paths = ['dashboard' => '/', 'new batch' => '/batches/new', 'batch page' => $batchPath, 'batch edit' => $batchPath.'/edit'];

        foreach ($pages as $name => $page) {
            $button = $page->filter('aside button')->reduce(static fn ($b): bool => 'Report feedback' === trim($b->text()));
            self::assertCount(1, $button, $name);
            self::assertSame('feedback-dialog', $button->attr('aria-controls'), $name);
            $dialog = $this->feedbackDialog($page);
            self::assertSame('feedback-dialog', $dialog->attr('id'));
            self::assertNull($dialog->attr('open'), sprintf('%s: the dialog is closed until it is opened', $name));
            self::assertSame($paths[$name], $dialog->filter('[name="feedback[path]"]')->attr('value'), $name);
        }
    }

    public function testWithoutTokenDialogSaysWhatIsMissingInsteadOfForm(): void
    {
        $this->withoutGitHubToken();

        $page = $this->client->request('GET', '/');

        self::assertCount(1, $page->filter('aside button:contains("Report feedback")'), 'The button is there without configuration too.');
        $dialog = $this->feedbackDialog($page);
        self::assertStringContainsString('Feedback is not configured: GITHUB_TOKEN is missing in .env, see README.', $dialog->text());
        self::assertCount(0, $dialog->filter('form'));
    }

    public function testReportWithoutTokenIsNotSent(): void
    {
        $this->client->request('GET', '/');
        $form = $this->client->getCrawler()->selectButton('Send report')->form(['feedback[title]' => 'Something']);
        $this->withoutGitHubToken();

        $page = $this->client->submit($form);

        self::assertResponseStatusCodeSame(503);
        self::assertStringContainsString('Feedback is not configured', $this->feedbackDialog($page)->text());
        self::assertSame([], $this->gitHubRequests());
    }

    public function testReportCreatesIssueAndShowsItsNumberAndLink(): void
    {
        $page = $this->reportFeedback('Sorting is missing', 'I want to sort batches by date.');

        self::assertResponseIsSuccessful();
        $dialog = $this->feedbackDialog($page);
        self::assertStringContainsString('Feedback reported: #101. It will be triaged on GitHub.', $dialog->text());
        self::assertSame('https://github.com/trusek/Batchbook/issues/101', $dialog->selectLink('#101')->attr('href'));
        self::assertCount($dialog->filter('form')->count(), $dialog->filter('[hidden] form'), 'After success the form is hidden.');

        $requests = $this->gitHubRequests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame('https://api.github.com/repos/trusek/Batchbook/issues', $requests[0]['url']);
        self::assertSame([
            'title' => 'Sorting is missing',
            'body' => "I want to sort batches by date.\n\nReported from: `/`",
            'labels' => ['needs-triage'],
        ], $this->sentIssue($requests[0]));
        $headers = $requests[0]['options']['normalized_headers'] ?? [];
        self::assertIsArray($headers);
        self::assertSame(['Authorization: Bearer test-token'], $headers['authorization'] ?? null);
        self::assertSame(['Accept: application/vnd.github+json'], $headers['accept'] ?? null);
    }

    public function testAfterSuccessDialogHoldsEmptyFormForNextReport(): void
    {
        $page = $this->reportFeedback('Sorting is missing', 'I want to sort batches by date.', '/batches/new');

        $blank = $this->feedbackDialog($page)->filter('[data-feedback-form]');
        self::assertCount(1, $blank, 'After the dialog is closed the controller shows this empty form.');
        self::assertNotNull($blank->attr('hidden'));
        self::assertSame('', (string) $blank->filter('#feedback_title')->attr('value'));
        self::assertSame('', $blank->filter('#feedback_description')->text());
        self::assertSame('/batches/new', $blank->filter('[name="feedback[path]"]')->attr('value'));
        self::assertCount(1, $blank->selectButton('Send report'));
    }

    public function testFooterHasPathOfReportingPageWithoutBatchData(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01', 'Secret recipe from Grandma');
        $this->openBatch('Chokeberry wine');
        $batchPath = $this->client->getRequest()->getPathInfo();
        self::assertMatchesRegularExpression('#^/batches/\d+$#', $batchPath);

        $this->reportFeedback('The journal does not scroll', from: $batchPath.'?x=1');

        $issue = $this->sentIssue($this->gitHubRequests()[0]);
        self::assertSame(sprintf('Reported from: `%s`', $batchPath), $issue['body']);
        self::assertStringNotContainsString('Chokeberry', (string) json_encode($issue));
        self::assertStringNotContainsString('Grandma', (string) json_encode($issue));
    }

    public function testBlankDescriptionGivesBodyWithFooterOnly(): void
    {
        $this->reportFeedback('A short thought', "  \n ", '/batches/new');

        self::assertSame('Reported from: `/batches/new`', $this->sentIssue($this->gitHubRequests()[0])['body']);
    }

    public function testBlankTitleIsRejectedAtFieldAndNothingIsSent(): void
    {
        $page = $this->reportFeedback('   ', 'Just a description without a title.');

        self::assertResponseStatusCodeSame(422);
        $dialog = $this->feedbackDialog($page);
        $titleRow = $dialog->filter('#feedback_title')->ancestors()->first();
        self::assertStringContainsString('Enter the report title.', $titleRow->text());
        self::assertSame('Just a description without a title.', $dialog->filter('#feedback_description')->text());
        self::assertSame([], $this->gitHubRequests());
    }

    public function testInvalidCsrfTokenIsRejectedAndNothingIsSent(): void
    {
        $this->reportFeedback('Feedback from a foreign page', values: ['feedback[_token]' => 'bad-token']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->gitHubRequests());
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function gitHubFailures(): iterable
    {
        yield '401 invalid or expired token' => [
            new MockResponse('{"message":"Bad credentials"}', ['http_code' => 401]),
            'GitHub rejected the token: it is invalid or has expired. Generate a new token and replace GITHUB_TOKEN in .env',
        ];
        yield '403 no permission' => [
            new MockResponse('{"message":"Resource not accessible by personal access token"}', ['http_code' => 403]),
            'The token has no permission to create issues in trusek/Batchbook.',
        ];
        yield '404 no access to the repository' => [
            new MockResponse('{"message":"Not Found"}', ['http_code' => 404]),
            'The token has no permission to create issues in trusek/Batchbook.',
        ];
        yield '500 GitHub error' => [
            new MockResponse('', ['http_code' => 500]),
            'GitHub is not responding, try again later.',
        ];
        yield 'timeout' => [
            new MockResponse('', ['error' => 'Idle timeout reached for "https://api.github.com/repos/trusek/Batchbook/issues".']),
            'GitHub is not responding, try again later.',
        ];
        yield 'unexpected 201 response' => [
            new MockResponse('not JSON', ['http_code' => 201]),
            'GitHub is not responding, try again later.',
        ];
    }

    #[DataProvider('gitHubFailures')]
    public function testGitHubFailureShowsMessageAndKeepsTypedText(MockResponse $response, string $message): void
    {
        GitHubApi::respondWith($response);

        $page = $this->reportFeedback('Sorting is missing', "By date\nand by name.");

        self::assertResponseStatusCodeSame(502);
        $dialog = $this->feedbackDialog($page);
        self::assertStringContainsString($message, $dialog->filter('[role="alert"]')->text());
        self::assertSame('Sorting is missing', $dialog->filter('#feedback_title')->attr('value'));
        self::assertSame("By date\nand by name.", $dialog->filter('#feedback_description')->text(normalizeWhitespace: false));
        self::assertSame('/', $dialog->filter('[name="feedback[path]"]')->attr('value'));
        self::assertCount(1, $dialog->selectButton('Send report'), 'It can be retried.');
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
