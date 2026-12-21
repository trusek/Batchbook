<?php

namespace App\Owner;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Logowanie samym hasłem (ADR 0003): bez nazwy użytkownika, więc każda próba dotyczy jedynego użytkownika, Właściciela.
 * Hasło sprawdza Security z hashem z OWNER_PASSWORD_HASH (security.providers.owner), limit prób to login_throttling.
 */
final class OwnerAuthenticator extends AbstractAuthenticator
{
    /** Klucz użytkownika w security.providers.owner. */
    public const OWNER = 'wlasciciel';

    public function __construct(
        private readonly OwnerLogin $login,
    ) {
    }

    /**
     * Bez hasha nikt się nie zaloguje, więc nie ma czego chronić ani czego zapisywać w logu: formularz obsługuje
     * wtedy sam LoginController.
     */
    public function supports(Request $request): bool
    {
        return 'login' === $request->attributes->get('_route') && $request->isMethod('POST') && $this->login->isConfigured();
    }

    public function authenticate(Request $request): Passport
    {
        $fields = $request->getPayload()->all('login');

        return new Passport(
            new UserBadge(self::OWNER),
            new PasswordCredentials(self::stringField($fields, 'password')),
            [
                // Token pola LoginFormType, wspólny dla formularzy (framework.form.csrf_protection.token_id).
                new CsrfTokenBadge('submit', self::stringField($fields, '_token')),
                (new RememberMeBadge())->enable(),
            ],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        return new RedirectResponse(LoginTarget::from($request), Response::HTTP_SEE_OTHER);
    }

    /**
     * Formularz z błędem pokazuje LoginController, a zapora jest bezstanowa, więc błąd przekazuje żądanie, nie sesja.
     */
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $request->attributes->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);

        return null;
    }

    /**
     * @param array<mixed> $fields
     */
    private static function stringField(array $fields, string $name): string
    {
        return \is_string($fields[$name] ?? null) ? $fields[$name] : '';
    }
}
