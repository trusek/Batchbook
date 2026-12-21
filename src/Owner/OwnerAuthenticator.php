<?php

namespace App\Owner;

use App\Controller\LoginController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Logowanie samym hasłem (ADR 0003): formularz nie ma pola nazwy, więc każda próba dotyczy Właściciela, jedynego
 * InMemoryUser w security.providers.owner.
 * Hasło sprawdza Security z hashem z OWNER_PASSWORD_HASH (security.providers.owner), limit prób to login_throttling.
 * Jako jedyny authenticator zapory jest też jej entry point: tędy Gość trafia na logowanie z trasy Właściciela.
 */
final class OwnerAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    /** Klucz InMemoryUser Właściciela w security.providers.owner. */
    public const OWNER = 'wlasciciel';
    /** security.firewalls.main.remember_me.name */
    public const REMEMBER_ME_COOKIE = 'wlasciciel';
    /**
     * Wymaga jej każda trasa, która zmienia dane, wysyła coś na zewnątrz albo pokazuje Stan usług: Gość tylko czyta
     * (ADR 0003). Szablony pytają o nią wprost przez is_granted('ROLE_OWNER').
     */
    public const ROLE = 'ROLE_OWNER';

    public function __construct(
        private readonly OwnerPassword $ownerPassword,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * Gość wraca po zalogowaniu tylko na stronę, którą otworzył (GET). Wysłanego formularza nie da się powtórzyć,
     * więc po POST trafia na pulpit. Zapora jest bezstanowa, więc adres powrotu niesie adres strony logowania,
     * nie sesja.
     */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        $parameters = $request->isMethodSafe() ? [LoginTarget::PARAMETER => $request->getRequestUri()] : [];

        return new RedirectResponse($this->urls->generate(LoginController::ROUTE, $parameters), Response::HTTP_SEE_OTHER);
    }

    /**
     * Bez hasha nikt się nie zaloguje, więc nie ma czego chronić ani czego zapisywać w logu. Wysłanie z nieważnym
     * tokenem CSRF (np. z karty otwartej dawno temu) to nie próba hasła, a login_throttling liczy każdą porażkę
     * authenticatora, także odrzucony CsrfTokenBadge. Oba przypadki obsługuje wtedy sam LoginController, a błąd tokenu
     * pokazuje formularz.
     */
    public function supports(Request $request): bool
    {
        return LoginController::ROUTE === $request->attributes->get('_route')
            && $request->isMethod('POST')
            && $this->ownerPassword->isConfigured()
            && $this->hasValidCsrfToken($request);
    }

    public function authenticate(Request $request): Passport
    {
        return new Passport(
            new UserBadge(self::OWNER),
            new PasswordCredentials(self::stringField($request, 'password')),
            [(new RememberMeBadge())->enable()],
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
     * Token pola LoginFormType, wspólny dla formularzy (framework.form.csrf_protection.token_id).
     */
    private function hasValidCsrfToken(Request $request): bool
    {
        return $this->csrfTokens->isTokenValid(new CsrfToken('submit', self::stringField($request, '_token')));
    }

    private static function stringField(Request $request, string $name): string
    {
        $value = $request->getPayload()->all('login')[$name] ?? null;

        return \is_string($value) ? $value : '';
    }
}
