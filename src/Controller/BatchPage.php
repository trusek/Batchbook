<?php

namespace App\Controller;

use App\Entity\Batch;
use App\Entity\Entry;
use App\Form\EntryFormType;
use App\Repository\BatchRepository;
use App\Repository\EntryRepository;
use App\Time\Calendar;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Several routes show the batch page in different states, and the template depends on the forms, their names and
 * statuses. That knowledge lives only here, so controllers do not each assemble the page their own way.
 * Entry changes are here too, because each of them ends on the batch page (or on the dashboard it was clicked
 * from).
 */
final class BatchPage
{
    private const TEMPLATE = 'batch/show.html.twig';
    private const NOT_FOUND_TEMPLATE = 'batch/not_found.html.twig';

    // A separate name (entry_edit[...]), so the fields do not collide with the quick entry on the same page.
    private const EDIT_FORM_NAME = 'entry_edit';

    public function __construct(
        private readonly BatchRepository $batches,
        private readonly EntryRepository $entries,
        private readonly ClockInterface $clock,
        private readonly Calendar $calendar,
        private readonly FormFactoryInterface $formFactory,
        private readonly UrlGeneratorInterface $urls,
        private readonly Environment $twig,
    ) {
    }

    public function show(int $batchId): Response
    {
        $batch = $this->batches->findVisible($batchId);
        if (null === $batch) {
            return $this->notFound();
        }

        return $this->respond($batch, $this->newEntryForm($batch));
    }

    public function addEntry(int $batchId, Request $request): Response
    {
        $batch = $this->batches->findVisible($batchId);
        if (null === $batch) {
            return $this->notFound();
        }

        $form = $this->newEntryForm($batch);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entry = $form->getData();
            $entry->takeStatusFromDate($this->calendar);
            $this->entries->save($entry);

            return $this->redirectTo($batch);
        }

        return $this->respond($batch, $form);
    }

    /**
     * The response is the whole batch page, not just the form: Turbo cuts the entry frame ("entry-<id>") out
     * of it, and without JS it works as an ordinary page.
     */
    public function editEntry(int $entryId, Request $request): Response
    {
        return $this->withEntry($entryId, function (Entry $entry) use ($entryId, $request): Response {
            $batch = $entry->getBatch();

            $form = $this->formFactory->createNamed(self::EDIT_FORM_NAME, EntryFormType::class, $entry, [
                'action' => $this->urls->generate('entry_edit', ['id' => $entryId]),
                'with_status' => true,
            ]);
            $form->handleRequest($request);

            if ($form->isSubmitted()) {
                if ($form->isValid()) {
                    $this->entries->save($entry);

                    return $this->redirectTo($batch);
                }
                $this->entries->discardChanges($entry);
            }

            return $this->respond($batch, $this->newEntryForm($batch, focusNote: false), $form);
        });
    }

    public function deleteEntry(int $entryId): Response
    {
        return $this->withEntry($entryId, function (Entry $entry): Response {
            $entry->markDeleted($this->clock->now());
            $this->entries->save($entry);

            return $this->redirectTo($entry->getBatch());
        });
    }

    public function markPlanDone(int $entryId, Request $request): Response
    {
        return $this->closePlan($entryId, $request, fn (Entry $plan) => $plan->markDone($this->calendar));
    }

    public function cancelPlan(int $entryId, Request $request): Response
    {
        return $this->closePlan($entryId, $request, static fn (Entry $plan) => $plan->cancel());
    }

    /**
     * A missing entry ends on this page too: an entry without a batch has no page of its own.
     */
    public function notFound(): Response
    {
        return new Response($this->twig->render(self::NOT_FOUND_TEMPLATE), Response::HTTP_NOT_FOUND);
    }

    /**
     * @param callable(Entry): void $close
     */
    private function closePlan(int $entryId, Request $request, callable $close): Response
    {
        return $this->withEntry($entryId, function (Entry $plan) use ($request, $close): Response {
            $close($plan);
            $this->entries->save($plan);

            if (ReturnTo::DASHBOARD === $request->request->get(ReturnTo::FIELD)) {
                return new RedirectResponse($this->urls->generate('dashboard'), Response::HTTP_SEE_OTHER);
            }

            return $this->redirectTo($plan->getBatch());
        });
    }

    /**
     * @param callable(Entry): Response $action
     */
    private function withEntry(int $entryId, callable $action): Response
    {
        $entry = $this->entries->findVisible($entryId);

        return null === $entry ? $this->notFound() : $action($entry);
    }

    /**
     * @return FormInterface<Entry>
     */
    private function newEntryForm(Batch $batch, bool $focusNote = true): FormInterface
    {
        $entry = new Entry($batch, $this->clock->now());
        $entry->setOccurredAt($this->clock->now());

        return $this->formFactory->create(EntryFormType::class, $entry, [
            'action' => $this->urls->generate('entry_new', ['batchId' => $batch->getId()]),
            'focus_note' => $focusNote,
        ]);
    }

    /**
     * @param FormInterface<Entry>      $entryForm
     * @param FormInterface<Entry>|null $editForm
     */
    private function respond(Batch $batch, FormInterface $entryForm, ?FormInterface $editForm = null): Response
    {
        $parameters = [
            'batch' => $batch,
            'entries' => $this->entries->findJournal($batch),
            'entry_form' => $entryForm->createView(),
        ];
        if (null !== $editForm) {
            $parameters['edited_entry'] = $editForm->getData();
            $parameters['edit_form'] = $editForm->createView();
        }

        // Turbo shows the response to a submitted form only with an error status.
        $rejected = self::isRejected($entryForm) || (null !== $editForm && self::isRejected($editForm));

        return new Response(
            $this->twig->render(self::TEMPLATE, $parameters),
            $rejected ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }

    /**
     * @param FormInterface<Entry> $form
     */
    private static function isRejected(FormInterface $form): bool
    {
        return $form->isSubmitted() && !$form->isValid();
    }

    private function redirectTo(Batch $batch): RedirectResponse
    {
        return new RedirectResponse(
            $this->urls->generate('batch_show', ['id' => $batch->getId()]),
            Response::HTTP_SEE_OTHER,
        );
    }
}
