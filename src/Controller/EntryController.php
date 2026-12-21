<?php

namespace App\Controller;

use App\Owner\OwnerAuthenticator;
use App\Repository\EntryRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class EntryController extends AbstractController
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly ClockInterface $clock,
        private readonly BatchPage $page,
    ) {
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/nastawy/{batchId}/wpisy', name: 'entry_new', requirements: ['batchId' => '\d+'], methods: ['POST'])]
    public function new(int $batchId, Request $request): Response
    {
        return $this->page->addEntry($batchId, $request);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/wpisy/{id}/edycja', name: 'entry_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        return $this->page->editEntry($id, $request);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[IsCsrfTokenValid(BatchPage::DELETE_TOKEN_ID, tokenKey: BatchPage::DELETE_TOKEN_FIELD)]
    #[Route('/wpisy/{id}/usun', name: 'entry_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id): Response
    {
        $entry = $this->entries->findVisible($id);
        if (null === $entry) {
            return $this->page->notFound();
        }

        $entry->markDeleted($this->clock->now());
        $this->entries->save($entry);

        return $this->redirectToRoute('batch_show', ['id' => $entry->getBatch()->getId()], Response::HTTP_SEE_OTHER);
    }
}
