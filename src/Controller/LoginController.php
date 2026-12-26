<?php

namespace App\Controller;

use App\Form\LoginFormType;
use App\Owner\LoginMethods;
use App\Owner\LoginTarget;
use App\Owner\OwnerAuthenticator;
use App\Owner\OwnerLoginRateLimiter;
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
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * App\Owner\OwnerAuthenticator checks the password before the controller runs; only a failed attempt or a
 * submission without a hash on the server gets here.
 */
final class LoginController extends AbstractController
{
    /** It is on the list of stateless tokens in config/packages/csrf.yaml and in security.firewalls.main.logout. */
    public const LOGOUT_TOKEN_ID = 'logout';
    public const LOGOUT_TOKEN_FIELD = '_csrf_token';
    public const ROUTE = 'login';

    #[Route('/login', name: self::ROUTE, methods: ['GET', 'POST'])]
    public function logIn(Request $request, SecurityKey $securityKey, LoginMethods $loginMethods, AuthenticationUtils $authentication, OwnerLoginRateLimiter $limiter, ClockInterface $clock, TranslatorInterface $translator): Response
    {
        if ($this->isGranted(OwnerAuthenticator::ROLE)) {
            return new RedirectResponse(LoginTarget::from($request), Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(LoginFormType::class);
        $form->handleRequest($request);

        // Every submission that gets as far as rendering is rejected; Turbo shows such a response only with
        // an error status.
        $response = new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        $error = $authentication->getLastAuthenticationError();
        // The fifth failed attempt already starts the block, so its response mentions it too.
        $blockedUntil = null !== $error ? $limiter->blockedUntil($request) : null;

        if (null !== $blockedUntil) {
            $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(0, $blockedUntil->getTimestamp() - $clock->now()->getTimestamp()));
        } elseif ($error instanceof BadCredentialsException) {
            $form->get('password')->addError(new FormError($translator->trans('Incorrect password.')));
        } elseif ($form->isSubmitted() && $loginMethods->onlySecurityKeyConfigured()) {
            $form->get('password')->addError(new FormError($translator->trans('Password login is disabled. Log in with the Security Key.')));
        }

        return $this->render('login/show.html.twig', [
            'form' => $form,
            'configured' => $loginMethods->anyConfigured(),
            'securityKey' => $securityKey->isConfigured() ? $securityKey : null,
            'target' => LoginTarget::from($request),
            'blockedUntil' => $blockedUntil,
        ], $response);
    }

    #[Route('/logout', name: 'logout', methods: ['POST'])]
    public function logOut(): never
    {
        throw new \LogicException('security.firewalls.main.logout handles logging out before the request reaches the controller.');
    }
}
