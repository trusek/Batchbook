<?php

namespace App\Controller;

use App\Health\ServiceHealth;
use App\Owner\OwnerAuthenticator;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HealthController extends AbstractController
{
    /** Jest na liście bezstanowych tokenów w config/packages/csrf.yaml. */
    public const TOKEN_ID = 'health-check';
    public const TOKEN_FIELD = '_csrf_token';

    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/stan-uslug', name: 'health', methods: ['GET'])]
    public function show(
        ServiceHealth $health,
        ClockInterface $clock,
        #[Autowire(env: 'APP_VERSION')] string $version,
    ): Response
    {
        return $this->render('health/show.html.twig', [
            'summary' => $health->summary($clock->now()),
            'version' => $version,
        ]);
    }

    /**
     * Bez wiadomości na Discorda: tę wysyła tylko cron.
     * Może potrwać do kilkudziesięciu sekund, gdy GitHub albo Discord nie odpowiada.
     */
    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[IsCsrfTokenValid(self::TOKEN_ID, tokenKey: self::TOKEN_FIELD)]
    #[Route('/stan-uslug', name: 'health_check', methods: ['POST'])]
    public function check(ServiceHealth $health, ClockInterface $clock): Response
    {
        $health->check($clock->now());

        return $this->redirectToRoute('health', status: Response::HTTP_SEE_OTHER);
    }
}
