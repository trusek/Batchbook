<?php

namespace App\Controller;

use App\Form\LoginFormType;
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
    public function logIn(Request $request, OwnerLogin $login, OwnerAccess $access, ClockInterface $clock): Response
    {
        $target = LoginTarget::from($request);
        if ($access->isOwner()) {
            return new RedirectResponse($target, Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(LoginFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $cookie = $login->logIn((string) $form->get('password')->getData(), $clock->now());
            if (null !== $cookie) {
                $response = new RedirectResponse($target, Response::HTTP_SEE_OTHER);
                $response->headers->setCookie($cookie);

                return $response;
            }
            $form->get('password')->addError(new FormError($login->isConfigured()
                ? 'Nieprawidłowe hasło.'
                : 'Żadne hasło nie zadziała, dopóki na serwerze nie ma hasha hasła.'));
        }

        return $this->render('login/show.html.twig', [
            'form' => $form,
            'configured' => $login->isConfigured(),
        ]);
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
