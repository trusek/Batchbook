<?php

namespace App\Controller;

use App\Owner\SecurityKey;
use App\Owner\SecurityKeyChallenges;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * The challenge for assets/controllers/security_key_controller.js. App\Owner\SecurityKeyAuthenticator checks the
 * key's answer (POST) before the request gets here; it gets here only when no Security Key is configured.
 */
final class SecurityKeyController
{
    public const ROUTE = 'login_security_key';
    private const TIMEOUT_MS = 60_000;

    #[Route('/login/security-key', name: self::ROUTE, methods: ['GET', 'POST'])]
    public function __invoke(Request $request, SecurityKey $securityKey, SecurityKeyChallenges $challenges): JsonResponse
    {
        if (!$securityKey->isConfigured() || !$request->isMethodSafe()) {
            throw new NotFoundHttpException('Security Key login is not configured.');
        }

        return new JsonResponse([
            'challenge' => Base64UrlSafe::encodeUnpadded($challenges->issue()),
            'rpId' => $securityKey->domain,
            'credentialId' => Base64UrlSafe::encodeUnpadded($securityKey->credentialId),
            'userVerification' => PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_DISCOURAGED,
            'timeout' => self::TIMEOUT_MS,
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
