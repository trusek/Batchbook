<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Dziennik jest publiczny (ADR 0003), ale nie ma trafiać do wyszukiwarek. Strony mówią to samo metą robots
 * (templates/base.html.twig), bo nie każdy robot czyta robots.txt.
 */
final class RobotsController
{
    #[Route('/robots.txt', name: 'robots', methods: ['GET'])]
    public function __invoke(): Response
    {
        return new Response("User-agent: *\nDisallow: /\n", headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
