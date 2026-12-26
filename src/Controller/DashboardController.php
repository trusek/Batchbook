<?php

namespace App\Controller;

use App\Repository\BatchRepository;
use App\Repository\EntryRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The start screen (dashboard). The batch list is in the sidebar (templates/_sidebar.html.twig).
 */
final class DashboardController extends AbstractController
{
    private const UPCOMING_LIMIT = 10;
    private const RECENT_LIMIT = 15;

    #[Route('/', name: 'dashboard', methods: ['GET'])]
    public function index(BatchRepository $batches, EntryRepository $entries): Response
    {
        return $this->render('dashboard/index.html.twig', [
            'has_batches' => $batches->count() > 0,
            'upcoming' => $entries->findUpcoming(self::UPCOMING_LIMIT),
            'recent' => $entries->findRecent(self::RECENT_LIMIT),
        ]);
    }
}
