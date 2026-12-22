<?php

namespace App\Owner;

use App\Controller\SecurityKeyController;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Uid\Uuid;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorDataLoader;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CollectedClientData;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * Logowanie Kluczem (#118), niezależne od hasła. Ma osobną trasę, więc OwnerLoginRateLimiter go nie obejmuje:
 * podpisu Klucza nie da się zgadnąć, a zgadujący hasło nie może zablokować Klucza.
 * Token CSRF jest zbędny: jednorazowe wyzwanie i adres pochodzenia podpisuje sam Klucz.
 */
final class SecurityKeyAuthenticator extends AbstractAuthenticator
{
    /** Prawdziwa odpowiedź ma poniżej 2 KB. */
    private const MAX_ANSWER_BYTES = 16_384;

    public function __construct(
        private readonly SecurityKey $securityKey,
        private readonly SecurityKeyChallenges $challenges,
    ) {
    }

    public function supports(Request $request): bool
    {
        return SecurityKeyController::ROUTE === $request->attributes->get('_route')
            && $request->isMethod('POST')
            && $this->securityKey->isConfigured();
    }

    public function authenticate(Request $request): Passport
    {
        // Przed parsowaniem: CBOR z megabajtów od Gościa wyczerpałby pamięć, a tego błędu nie da się złapać ani zalogować.
        if (\strlen($request->getContent()) > self::MAX_ANSWER_BYTES) {
            throw new AuthenticationException('Answer too large.');
        }
        try {
            $answer = $request->toArray();
            $credentialId = self::field($answer, 'id');
            $clientData = CollectedClientData::createFormJson(\is_string($answer['clientDataJSON'] ?? null) ? $answer['clientDataJSON'] : '');
            $response = AuthenticatorAssertionResponse::create(
                $clientData,
                AuthenticatorDataLoader::create()->load(self::field($answer, 'authenticatorData')),
                self::field($answer, 'signature'),
            );
        } catch (\Throwable $error) {
            // Dane podaje klient, a biblioteka zgłasza uszkodzone wieloma klasami, także TypeError.
            throw new AuthenticationException('Malformed answer.', previous: $error);
        }

        if (!hash_equals($this->securityKey->credentialId, $credentialId)) {
            throw new AuthenticationException('Unknown security key.');
        }
        if (!$this->challenges->isValid($clientData->challenge)) {
            throw new AuthenticationException('Invalid or expired challenge.');
        }
        $this->verify($response);
        if (!$this->challenges->markUsed($clientData->challenge)) {
            throw new AuthenticationException('Challenge already used.');
        }

        return new SelfValidatingPassport(new UserBadge(Owner::IDENTIFIER), [(new RememberMeBadge())->enable()]);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        return new JsonResponse(['location' => LoginTarget::from($request)]);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function verify(AuthenticatorAssertionResponse $response): void
    {
        $key = $this->securityKey;
        $ceremony = new CeremonyStepManagerFactory();
        $ceremony->setAllowedOrigins([$key->allowedOriginFor($response->clientDataJSON->origin)]);
        // Konfiguracja jest tylko do odczytu, więc licznika podpisów nie zapisujemy: 0 przyjmuje każdy.
        $record = CredentialRecord::create(
            $key->credentialId,
            PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            [],
            'none',
            EmptyTrustPath::create(),
            Uuid::fromString('00000000-0000-0000-0000-000000000000'),
            $key->publicKey,
            Owner::IDENTIFIER,
            0,
        );
        $options = PublicKeyCredentialRequestOptions::create(
            $response->clientDataJSON->challenge,
            $key->domain,
            [PublicKeyCredentialDescriptor::create(PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY, $key->credentialId)],
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_DISCOURAGED,
        );

        try {
            AuthenticatorAssertionResponseValidator::create($ceremony->requestCeremony())
                ->check($record, $response, $options, $key->domain, Owner::IDENTIFIER);
        } catch (\Exception $error) {
            throw new AuthenticationException($error->getMessage(), previous: $error);
        }
    }

    /**
     * @param array<mixed> $answer
     */
    private static function field(array $answer, string $name): string
    {
        $value = $answer[$name] ?? null;

        return Base64UrlSafe::decodeNoPadding(\is_string($value) ? $value : throw new \UnexpectedValueException($name));
    }
}
