<?php

namespace App\Controller;

use App\Form\LoginFormType;
use App\Owner\LoginAttempts;
use App\Owner\LoginOutcome;
use App\Owner\LoginTarget;
use App\Owner\OwnerAccess;
use App\Owner\OwnerLogin;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class LoginController extends AbstractController
{
    /** Jest na liście bezstanowych tokenów w config/packages/csrf.yaml. */
    public const LOGOUT_TOKEN_ID = 'logout';
    public const LOGOUT_TOKEN_FIELD = '_csrf_token';

    #[Route('/logowanie', name: 'login', methods: ['GET', 'POST'])]
    public function logIn(Request $request, OwnerLogin $login, OwnerAccess $access, LoginAttempts $attempts, ClockInterface $clock): Response
    {
        $target = LoginTarget::from($request);
        if ($access->isOwner()) {
            return new RedirectResponse($target, Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(LoginFormType::class);
        $form->handleRequest($request);

        // Każde wysłanie, które dotrze do renderowania, jest odrzucone; Turbo pokazuje taką odpowiedź tylko ze statusem błędu.
        $response = new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        $blockedUntil = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $now = $clock->now();
            // IP widziane przez aplikację, bez nagłówków od proxy: zaufanie do nich ustawia dopiero #31.
            // Bez REMOTE_ADDR (tylko poza serwerem HTTP) takie próby dzielą jeden licznik.
            $result = $attempts->logIn((string) $form->get('password')->getData(), $request->getClientIp() ?? '', $now);
            switch ($result->outcome) {
                case LoginOutcome::LoggedIn:
                    $redirect = new RedirectResponse($target, Response::HTTP_SEE_OTHER);
                    $redirect->headers->setCookie($result->cookie());

                    return $redirect;
                case LoginOutcome::Blocked:
                    $blockedUntil = $result->blockedUntil();
                    $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
                    $response->headers->set('Retry-After', (string) max(0, $blockedUntil->getTimestamp() - $now->getTimestamp()));
                    break;
                case LoginOutcome::WrongPassword:
                    $form->get('password')->addError(new FormError('Nieprawidłowe hasło.'));
                    break;
                case LoginOutcome::NotConfigured:
                    // Brak hasha opisuje już komunikat nad formularzem, więc przy polu nie ma drugiego.
                    break;
            }
        }

        return $this->render('login/show.html.twig', [
            'form' => $form,
            'configured' => $login->isConfigured(),
            'blockedUntil' => $blockedUntil,
        ], $response);
    }

    #[Route('/wylogowanie', name: 'logout', methods: ['POST'])]
    public function logOut(Request $request, OwnerLogin $login): Response
    {
        if (!$this->isCsrfTokenValid(self::LOGOUT_TOKEN_ID, $request->getPayload()->getString(self::LOGOUT_TOKEN_FIELD))) {
            throw new AccessDeniedHttpException('Nieprawidłowy token CSRF.');
        }

        $response = $this->redirectToRoute('dashboard', status: Response::HTTP_SEE_OTHER);
        $response->headers->setCookie($login->forget());

        return $response;
    }
}
