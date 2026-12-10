<?php

namespace App\Tests;

use App\Tests\Fake\GitHubApi;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Wymagania WCAG 2.2 AA sprawdzalne w HTML-u: etykiety pól, powiązanie błędów z polami,
 * link pomijający pasek boczny, nazwy dostępne ikon i dialogu „Zgłoś uwagę”.
 */
final class AccessibilityTest extends AppWebTestCase
{
    public function testEveryFormFieldHasLabel(): void
    {
        $this->addBatch('Wino z aronii');
        $pages = ['nowy nastaw' => $this->client->request('GET', '/nastawy/nowy')];
        $this->openBatch('Wino z aronii');
        $pages['strona nastawu'] = $this->addEntry('nastawiono');
        $pages['edycja wpisu'] = $this->openEntryEdit('nastawiono');
        $pages['edycja nastawu'] = $this->openBatchEdit('Wino z aronii');

        foreach ($pages as $name => $page) {
            $fields = $page->filter('input:not([type="hidden"]), select, textarea');
            self::assertGreaterThan(0, $fields->count(), $name);
            $fields->each(function (Crawler $field) use ($page, $name): void {
                $label = $page->filter(sprintf('label[for="%s"]', $field->attr('id')));
                self::assertCount(1, $label, sprintf('%s: pole %s bez etykiety', $name, $field->attr('name')));
                self::assertNotSame('', trim($label->text()));
            });
        }
    }

    public function testQuickEntryFieldsHaveVisuallyHiddenLabels(): void
    {
        $this->addBatch('Wino z aronii');

        $page = $this->openBatch('Wino z aronii');

        self::assertSame('Notatka', trim($page->filter('label[for="entry_note"]')->text()));
        self::assertStringContainsString('sr-only', (string) $page->filter('label[for="entry_note"]')->attr('class'));
        self::assertSame('Data i godzina wpisu', trim($page->filter('label[for="entry_occurredAt"]')->text()));
    }

    public function testInvalidFieldsAreMarkedAndDescribedByTheirErrors(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $page = $this->addEntry(' ', '');

        self::assertResponseStatusCodeSame(422);
        $this->assertInvalidWithError($page, 'entry_note', 'Wpisz notatkę.');
        $this->assertInvalidWithError($page, 'entry_occurredAt', 'Podaj datę i godzinę wpisu.');

        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawiono');
        $page = $this->editEntry('nastawiono', ['entry_edit[note]' => '']);
        self::assertResponseStatusCodeSame(422);
        $this->assertInvalidWithError($page, 'entry_edit_note', 'Wpisz notatkę.');
        self::assertNull($page->filter('#entry_edit_occurredAt')->attr('aria-invalid'));

        $this->addBatch(' ');
        self::assertResponseStatusCodeSame(422);
        $this->assertInvalidWithError($this->client->getCrawler(), 'batch_name', 'Podaj nazwę nastawu.');

        $page = $this->reportFeedback(' ');
        self::assertResponseStatusCodeSame(422);
        $this->assertInvalidWithError($page, 'feedback_title', 'Wpisz tytuł zgłoszenia.');
    }

    public function testFeedbackDialogIsNamedAndAnnouncesOutcome(): void
    {
        $page = $this->client->request('GET', '/');

        $dialog = $this->feedbackDialog($page);
        self::assertSame('Zgłoś uwagę', trim($page->filter('#'.$dialog->attr('aria-labelledby'))->text()));
        $opener = $page->filter(sprintf('button[aria-controls="%s"]', $dialog->attr('id')));
        self::assertSame('Zgłoś uwagę', trim($opener->text()));
        self::assertSame('dialog', $opener->attr('aria-haspopup'));
        self::assertSame('Tytuł', trim($dialog->filter('label[for="feedback_title"]')->text()));
        self::assertCount(1, $dialog->selectButton('Anuluj'));

        $page = $this->reportFeedback('Brakuje sortowania');
        $status = $this->feedbackDialog($page)->filter('[role="status"]');
        self::assertStringContainsString('Zgłoszono uwagę #101', $status->text());
        $this->assertFocusedAfterResponse($status);

        GitHubApi::respondWith(new MockResponse('', ['http_code' => 500]));
        $page = $this->reportFeedback('Brakuje sortowania');
        $alert = $this->feedbackDialog($page)->filter('[role="alert"]');
        self::assertStringContainsString('GitHub nie odpowiada', $alert->text());
        $this->assertFocusedAfterResponse($alert);
    }

    public function testFeedbackWithoutConfigurationMovesFocusToMessage(): void
    {
        $this->client->request('GET', '/');
        $form = $this->client->getCrawler()->selectButton('Wyślij zgłoszenie')->form(['feedback[title]' => 'Coś']);
        $this->withoutGitHubToken();

        $page = $this->client->submit($form);

        self::assertResponseStatusCodeSame(503);
        $message = $this->feedbackDialog($page)->filter('[data-feedback-message]');
        self::assertStringContainsString('Zgłaszanie nie jest skonfigurowane', $message->text());
        $this->assertFocusedAfterResponse($message);
    }

    /**
     * Kontroler feedback po podmianie ramki przenosi fokus na pierwsze pole z aria-invalid, a bez niego
     * na jedyny [data-feedback-focus], który musi dać się sfokusować skryptem (tabindex="-1").
     */
    private function assertFocusedAfterResponse(Crawler $message): void
    {
        self::assertCount(1, $message);
        $dialog = $message->closest('dialog');
        self::assertNotNull($dialog);
        self::assertCount(0, $dialog->filter('[aria-invalid="true"]'));
        self::assertCount(1, $dialog->filter('[data-feedback-focus]'));
        self::assertNotNull($message->attr('data-feedback-focus'), 'Fokus trafia na komunikat.');
        self::assertSame('-1', $message->attr('tabindex'));
    }

    public function testSkipLinkPrecedesSidebarAndTargetsMainContent(): void
    {
        $page = $this->client->request('GET', '/');

        $firstLink = $page->filter('body a')->first();
        self::assertSame('Przejdź do treści', trim($firstLink->text()));
        $target = substr((string) $firstLink->attr('href'), 1);
        self::assertCount(1, $page->filter(sprintf('main[id="%s"]', $target)));
    }

    public function testEditIconsHaveAccessibleNames(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $page = $this->addEntry('zlano znad osadu', '2026-03-14T10:00');

        self::assertCount(1, $page->filter('main h1')->selectLink('Edytuj nastaw'));
        self::assertCount(1, $this->entryWithNote($page, 'zlano znad osadu')->selectLink('Edytuj wpis z 14.03.2026 10:00'));
        self::assertCount(0, $page->filter('main svg:not([aria-hidden="true"])'), 'Ikony są ozdobne.');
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
