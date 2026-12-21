<?php

namespace App\Controller;

use App\Health\ServiceHealth;
use App\Owner\OwnerAuthenticator;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HealthController extends AbstractController
{
    /** Jest na liście bezstanowych tokenów w config/packages/csrf.yaml. */
    public const TOKEN_ID = 'health-check';
    public const TOKEN_FIELD = '_csrf_token';

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/stan-uslug', name: 'health', methods: ['GET'])]
    public function show(ServiceHealth $health, ClockInterface $clock): Response
    {
        return $this->render('health/show.html.twig', [
            'summary' => $health->summary($clock->now()),
        ]);
    }

    /**
     * Bez wiadomości na Discorda: tę wysyła tylko cron.
     * Może potrwać do kilkunastu sekund, gdy GitHub albo Discord nie odpowiada.
     */
    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/stan-uslug', name: 'health_check', methods: ['POST'])]
    public function check(Request $request, ServiceHealth $health, ClockInterface $clock): Response
    {
        if (!$this->isCsrfTokenValid(self::TOKEN_ID, $request->getPayload()->getString(self::TOKEN_FIELD))) {
            throw new AccessDeniedHttpException('Nieprawidłowy token CSRF.');
        }

        $health->check($clock->now());

        return $this->redirectToRoute('health', status: Response::HTTP_SEE_OTHER);
    }
}
