<?php

namespace App\Tests;

use App\Tests\Fake\GitHubApi;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * WCAG 2.2 AA requirements that can be checked in the HTML: field labels, errors linked to fields,
 * the link that skips the sidebar, accessible names of the icons and of the "Report feedback" dialog.
 */
final class AccessibilityTest extends AppWebTestCase
{
    use EntryEditing;

    public function testEveryFormFieldHasLabel(): void
    {
        $this->addBatch('Chokeberry wine');
        $pages = ['new batch' => $this->client->request('GET', '/batches/new')];
        $this->openBatch('Chokeberry wine');
        $pages['batch page'] = $this->addEntry('started');
        $pages['entry edit'] = $this->openEntryEdit('started');
        $pages['batch edit'] = $this->openBatchEdit('Chokeberry wine');

        foreach ($pages as $name => $page) {
            $fields = $page->filter('input:not([type="hidden"]), select, textarea');
            self::assertGreaterThan(0, $fields->count(), $name);
            $fields->each(function (Crawler $field) use ($page, $name): void {
                $label = $page->filter(sprintf('label[for="%s"]', $field->attr('id')));
                self::assertCount(1, $label, sprintf('%s: field %s without a label', $name, $field->attr('name')));
                self::assertNotSame('', trim($label->text()));
            });
        }
    }

    public function testQuickEntryFieldsHaveVisuallyHiddenLabels(): void
    {
        $this->addBatch('Chokeberry wine');

        $page = $this->openBatch('Chokeberry wine');

        self::assertSame('Note', trim($page->filter('label[for="entry_note"]')->text()));
        self::assertStringContainsString('sr-only', (string) $page->filter('label[for="entry_note"]')->attr('class'));
        self::assertSame('Entry date', trim($page->filter('label[for="entry_occurredAt"]')->text()));
    }

    public function testInvalidFieldsAreMarkedAndDescribedByTheirErrors(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $page = $this->addEntry(' ', '');

        self::assertResponseStatusCodeSame(422);
        $this->assertInvalidWithError($page, 'entry_note', 'Enter a note.');
        $this->assertInvalidWithError($page, 'entry_occurredAt', 'Enter the entry date.');

        $this->openBatch('Chokeberry wine');
        $this->addEntry('started');
        $page = $this->editEntryExpectingRejection('started', ['entry_edit[note]' => '']);
        $this->assertInvalidWithError($page, 'entry_edit_note', 'Enter a note.');
        self::assertNull($page->filter('#entry_edit_occurredAt')->attr('aria-invalid'));

        $this->addBatch(' ');
        self::assertResponseStatusCodeSame(422);
        $this->assertInvalidWithError($this->client->getCrawler(), 'batch_name', 'Enter the batch name.');

        $page = $this->reportFeedback(' ');
        self::assertResponseStatusCodeSame(422);
        $this->assertInvalidWithError($page, 'feedback_title', 'Enter the report title.');
    }

    public function testFeedbackDialogIsNamedAndAnnouncesOutcome(): void
    {
        $page = $this->client->request('GET', '/');

        $dialog = $this->feedbackDialog($page);
        self::assertSame('Report feedback', trim($page->filter('#'.$dialog->attr('aria-labelledby'))->text()));
        $opener = $page->filter(sprintf('button[aria-controls="%s"]', $dialog->attr('id')));
        self::assertSame('Report feedback', trim($opener->text()));
        self::assertSame('dialog', $opener->attr('aria-haspopup'));
        self::assertSame('Title', trim($dialog->filter('label[for="feedback_title"]')->text()));
        self::assertCount(1, $dialog->selectButton('Cancel'));

        $page = $this->reportFeedback('Sorting is missing');
        $status = $this->feedbackDialog($page)->filter('[role="status"]');
        self::assertStringContainsString('Feedback reported: #101. It will be triaged on GitHub.', $status->text());
        $this->assertFocusedAfterResponse($status);

        GitHubApi::respondWith(new MockResponse('', ['http_code' => 500]));
        $page = $this->reportFeedback('Sorting is missing');
        $alert = $this->feedbackDialog($page)->filter('[role="alert"]');
        self::assertStringContainsString('GitHub is not responding', $alert->text());
        $this->assertFocusedAfterResponse($alert);
    }

    public function testFeedbackWithoutConfigurationMovesFocusToMessage(): void
    {
        $this->client->request('GET', '/');
        $form = $this->client->getCrawler()->selectButton('Send report')->form(['feedback[title]' => 'Something']);
        $this->withoutGitHubToken();

        $page = $this->client->submit($form);

        self::assertResponseStatusCodeSame(503);
        $message = $this->feedbackDialog($page)->filter('[data-feedback-message]');
        self::assertStringContainsString('Feedback is not configured', $message->text());
        $this->assertFocusedAfterResponse($message);
    }

    /**
     * After replacing the frame the feedback controller moves focus to the first field with aria-invalid, and without one
     * to the only [data-feedback-focus], which must be focusable by script (tabindex="-1").
     */
    private function assertFocusedAfterResponse(Crawler $message): void
    {
        self::assertCount(1, $message);
        $dialog = $message->closest('dialog');
        self::assertNotNull($dialog);
        self::assertCount(0, $dialog->filter('[aria-invalid="true"]'));
        self::assertCount(1, $dialog->filter('[data-feedback-focus]'));
        self::assertNotNull($message->attr('data-feedback-focus'), 'Focus goes to the message.');
        self::assertSame('-1', $message->attr('tabindex'));
    }

    public function testSkipLinkPrecedesSidebarAndTargetsMainContent(): void
    {
        $page = $this->client->request('GET', '/');

        $firstLink = $page->filter('body a')->first();
        self::assertSame('Skip to content', trim($firstLink->text()));
        $target = substr((string) $firstLink->attr('href'), 1);
        self::assertCount(1, $page->filter(sprintf('main[id="%s"]', $target)));
    }

    public function testEditIconsHaveAccessibleNames(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $page = $this->addEntry('racked off the lees', '2026-03-14');

        self::assertCount(1, $page->filter('main h1')->selectLink('Edit batch'));
        self::assertCount(1, $this->entryWithNote($page, 'racked off the lees')->selectLink('Edit entry from 14.03.2026'));
        self::assertCount(0, $page->filter('main svg:not([aria-hidden="true"])'), 'The icons are decorative.');
    }

    private function assertInvalidWithError(Crawler $page, string $fieldId, string $message): void
    {
        $field = $page->filter('#'.$fieldId);
        self::assertSame('true', $field->attr('aria-invalid'), $fieldId);
        $describedBy = array_filter(explode(' ', (string) $field->attr('aria-describedby')));
        self::assertNotEmpty($describedBy, $fieldId);
        $descriptions = implode(' ', array_map(static fn (string $id): string => $page->filter('#'.$id)->text(), $describedBy));
        self::assertStringContainsString($message, $descriptions);
    }
}
