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
 * Login with a password alone (ADR 0003): the form has no name field, so every attempt concerns the Owner, the
 * only user in security.providers.owner.
 * Security checks the password against the hash from OWNER_PASSWORD_HASH (security.providers.owner), and
 * login_throttling limits the attempts.
 * It is also the firewall's entry point (security.firewalls.main.entry_point): this is how a Guest gets from an
 * Owner route to the login page.
 */
final class OwnerAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    /** security.firewalls.main.remember_me.name */
    public const REMEMBER_ME_COOKIE = 'owner';
    /**
     * Required by every route that changes data, sends something outside or shows Service Health: a Guest only
     * reads (ADR 0003). Templates ask for it directly with is_granted('ROLE_OWNER').
     */
    public const ROLE = 'ROLE_OWNER';

    public function __construct(
        private readonly OwnerPassword $ownerPassword,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * After logging in, a Guest returns only to a page they opened (GET). A submitted form cannot be repeated,
     * so after a POST they land on the dashboard. The firewall is stateless, so the login page address carries
     * the return address, not the session.
     */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        $parameters = $request->isMethodSafe() ? [LoginTarget::PARAMETER => $request->getRequestUri()] : [];

        return new RedirectResponse($this->urls->generate(LoginController::ROUTE, $parameters), Response::HTTP_SEE_OTHER);
    }

    /**
     * Without a hash nobody can log in with a password, so there is nothing to protect and nothing to log. A
     * submission with an invalid CSRF token (e.g. from a tab opened long ago) is not a password attempt, and
     * login_throttling counts every failure of the authenticator, including a rejected CsrfTokenBadge.
     * LoginController alone then handles both cases, and the form shows the token error.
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
            new UserBadge(Owner::IDENTIFIER),
            new PasswordCredentials(self::stringField($request, 'password')),
            [(new RememberMeBadge())->enable()],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        return new RedirectResponse(LoginTarget::from($request), Response::HTTP_SEE_OTHER);
    }

    /**
     * LoginController shows the form with the error, and the firewall is stateless, so the request carries the
     * error, not the session.
     */
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $request->attributes->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);

        return null;
    }

    /**
     * The token of the LoginFormType field, shared by all forms (framework.form.csrf_protection.token_id).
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
