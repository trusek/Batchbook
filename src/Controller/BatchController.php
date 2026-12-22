<?php

namespace App\Controller;

use App\Entity\Batch;
use App\Form\BatchFormType;
use App\Owner\OwnerAuthenticator;
use App\Repository\BatchRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class BatchController extends AbstractController
{
    public function __construct(
        private readonly BatchRepository $batches,
        private readonly ClockInterface $clock,
        private readonly BatchPage $page,
    ) {
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/nastawy/nowy', name: 'batch_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $batch = new Batch($this->clock->now());
        $form = $this->createForm(BatchFormType::class, $batch);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->batches->save($batch);

            return $this->redirectToRoute('dashboard', status: Response::HTTP_SEE_OTHER);
        }

        // render() ustawia 422 dla nieprawidłowego formularza (wymóg Turbo).
        return $this->render('batch/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/nastawy/{id}', name: 'batch_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        return $this->page->show($id);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/nastawy/{id}/edycja', name: 'batch_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $batch = $this->batches->findVisible($id);
        if (null === $batch) {
            return $this->page->notFound();
        }

        $form = $this->createForm(BatchFormType::class, $batch);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $this->batches->save($batch);

                return $this->redirectToRoute('batch_show', ['id' => $id], Response::HTTP_SEE_OTHER);
            }
            $this->batches->discardChanges($batch);
        }

        return $this->render('batch/edit.html.twig', [
            'batch' => $batch,
            'form' => $form,
        ]);
    }

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[IsCsrfTokenValid(DeleteToken::ID, tokenKey: DeleteToken::FIELD)]
    #[Route('/nastawy/{id}/usun', name: 'batch_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id): Response
    {
        $batch = $this->batches->findVisible($id);
        if (null === $batch) {
            return $this->page->notFound();
        }

        $batch->markDeleted($this->clock->now());
        $this->batches->save($batch);

        return $this->redirectToRoute('dashboard', status: Response::HTTP_SEE_OTHER);
    }
}
