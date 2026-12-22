<?php

namespace App\Controller;

use App\Form\LoginFormType;
use App\Owner\LoginMethods;
use App\Owner\LoginTarget;
use App\Owner\OwnerAuthenticator;
use App\Owner\OwnerLoginRateLimiter;
use App\Owner\OwnerPassword;
use App\Owner\SecurityKey;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Hasło sprawdza App\Owner\OwnerAuthenticator jeszcze przed kontrolerem; tu trafia tylko nieudana próba albo
 * wysłanie bez hasha na serwerze.
 */
final class LoginController extends AbstractController
{
    /** Jest na liście bezstanowych tokenów w config/packages/csrf.yaml i w security.firewalls.main.logout. */
    public const LOGOUT_TOKEN_ID = 'logout';
    public const LOGOUT_TOKEN_FIELD = '_csrf_token';
    public const ROUTE = 'login';

    #[Route('/logowanie', name: self::ROUTE, methods: ['GET', 'POST'])]
    public function logIn(Request $request, OwnerPassword $ownerPassword, SecurityKey $securityKey, LoginMethods $loginMethods, AuthenticationUtils $authentication, OwnerLoginRateLimiter $limiter, ClockInterface $clock): Response
    {
        if ($this->isGranted(OwnerAuthenticator::ROLE)) {
            return new RedirectResponse(LoginTarget::from($request), Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(LoginFormType::class);
        $form->handleRequest($request);

        // Każde wysłanie, które dotrze do renderowania, jest odrzucone; Turbo pokazuje taką odpowiedź tylko ze statusem błędu.
        $response = new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        $error = $authentication->getLastAuthenticationError();
        // Piąta nieudana próba już zaczyna blokadę, więc jej odpowiedź też o niej mówi.
        $blockedUntil = null !== $error ? $limiter->blockedUntil($request) : null;

        if (null !== $blockedUntil) {
            $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(0, $blockedUntil->getTimestamp() - $clock->now()->getTimestamp()));
        } elseif ($error instanceof BadCredentialsException) {
            $form->get('password')->addError(new FormError('Nieprawidłowe hasło.'));
        } elseif ($form->isSubmitted() && !$ownerPassword->isConfigured() && $securityKey->isConfigured()) {
            $form->get('password')->addError(new FormError('Hasło nie jest ustawione na serwerze. Zaloguj się Kluczem.'));
        }

        return $this->render('login/show.html.twig', [
            'form' => $form,
            'configured' => $loginMethods->anyConfigured(),
            'securityKey' => $securityKey->isConfigured() ? $securityKey : null,
            'target' => LoginTarget::from($request),
            'blockedUntil' => $blockedUntil,
        ], $response);
    }

    #[Route('/wylogowanie', name: 'logout', methods: ['POST'])]
    public function logOut(): never
    {
        throw new \LogicException('Wylogowanie obsługuje security.firewalls.main.logout, zanim żądanie dotrze do kontrolera.');
    }
}
