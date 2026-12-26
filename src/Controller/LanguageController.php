<?php

namespace App\Controller;

use App\Locale\Language;
use App\Locale\LanguageSelector;
use App\Owner\LoginTarget;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LanguageController
{
    /**
     * POST, because Turbo prefetches links on hover, which would already change the language. No CSRF token: the worst
     * a foreign page can do is change the language of the interface.
     */
    #[Route('/language/{language}', name: 'language', methods: ['POST'])]
    public function __invoke(Language $language, Request $request, ClockInterface $clock): Response
    {
        $response = new RedirectResponse(LoginTarget::from($request), Response::HTTP_SEE_OTHER);
        $response->headers->setCookie(Cookie::create(LanguageSelector::COOKIE, $language->value, $clock->now()->modify('+1 year')));

        return $response;
    }
}
