<?php

namespace App\Controller;

use App\Form\LoginFormType;
use App\Owner\LoginAttempts;
use App\Owner\LoginTarget;
use App\Owner\OwnerAccess;
use App\Owner\OwnerLogin;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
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

        if ($form->isSubmitted() && $form->isValid()) {
            $now = $clock->now();
            $ip = $request->getClientIp() ?? 'unknown';
            if ($login->isConfigured()) {
                $blockedUntil = $attempts->blockedUntil($ip, $now);
                if (null !== $blockedUntil) {
                    return $this->blockedResponse($form, $blockedUntil, $now);
                }
            }

            $cookie = $login->logIn((string) $form->get('password')->getData(), $now);
            if (null !== $cookie) {
                $attempts->recordSuccess($ip);
                $response = new RedirectResponse($target, Response::HTTP_SEE_OTHER);
                $response->headers->setCookie($cookie);

                return $response;
            }
            // Brak hasha opisuje już komunikat nad formularzem, więc przy polu nie ma drugiego.
            if ($login->isConfigured()) {
                $blockedUntil = $attempts->recordFailure($ip, $now);
                if (null !== $blockedUntil) {
                    return $this->blockedResponse($form, $blockedUntil, $now);
                }
                $form->get('password')->addError(new FormError('Nieprawidłowe hasło.'));
            }
        }

        // Każde wysłanie, które tu dotarło, jest odrzucone; Turbo pokazuje taką odpowiedź tylko ze statusem błędu.
        return $this->render('login/show.html.twig', [
            'form' => $form,
            'configured' => $login->isConfigured(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param FormInterface<array{password: ?string}|null> $form
     */
    private function blockedResponse(FormInterface $form, \DateTimeImmutable $blockedUntil, \DateTimeImmutable $now): Response
    {
        $response = new Response(status: Response::HTTP_TOO_MANY_REQUESTS);
        $response->headers->set('Retry-After', (string) ($blockedUntil->getTimestamp() - $now->getTimestamp()));

        return $this->render('login/show.html.twig', [
            'form' => $form,
            'configured' => true,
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
