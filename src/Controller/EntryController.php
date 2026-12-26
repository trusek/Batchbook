<?php

namespace App\Controller;

use App\Owner\OwnerAuthenticator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class EntryController extends AbstractController
{
    public function __construct(
        private readonly BatchPage $page,
    ) {
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/batches/{batchId}/entries', name: 'entry_new', requirements: ['batchId' => '\d+'], methods: ['POST'])]
    public function new(int $batchId, Request $request): Response
    {
        return $this->page->addEntry($batchId, $request);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/entries/{id}/edit', name: 'entry_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        return $this->page->editEntry($id, $request);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[IsCsrfTokenValid(DeleteToken::ID, tokenKey: DeleteToken::FIELD)]
    #[Route('/entries/{id}/delete', name: 'entry_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id): Response
    {
        return $this->page->deleteEntry($id);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[IsCsrfTokenValid(PlanToken::ID, tokenKey: PlanToken::FIELD)]
    #[Route('/entries/{id}/done', name: 'entry_done', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function done(int $id, Request $request): Response
    {
        return $this->page->markPlanDone($id, $request);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[IsCsrfTokenValid(PlanToken::ID, tokenKey: PlanToken::FIELD)]
    #[Route('/entries/{id}/cancel', name: 'entry_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request): Response
    {
        return $this->page->cancelPlan($id, $request);
    }
}
