<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The Journal is public (ADR 0003) but should not reach search engines. The pages say the same with a robots meta
 * tag (templates/base.html.twig), because not every robot reads robots.txt.
 */
final class RobotsController
{
    #[Route('/robots.txt', name: 'robots', methods: ['GET'])]
    public function __invoke(): Response
    {
        return new Response("User-agent: *\nDisallow: /\n", headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
