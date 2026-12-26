<?php

namespace App\Discord;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Click handling for Discord (ADR 0004): Discord's signature and the ID of the Owner's account are enough instead
 * of the Owner's password.
 */
final class Clicks
{
    public function __construct(
        #[Autowire(env: 'DISCORD_PUBLIC_KEY')]
        private readonly string $publicKey,
        #[Autowire(env: 'DISCORD_OWNER_ID')]
        private readonly string $ownerId,
    ) {
    }

    public function areConfigured(): bool
    {
        return null !== $this->publicKeyBytes() && '' !== trim($this->ownerId);
    }

    /**
     * @return array<string, string> environment variable => value, empty = missing
     */
    public function settings(): array
    {
        return ['DISCORD_PUBLIC_KEY' => trim($this->publicKey), 'DISCORD_OWNER_ID' => trim($this->ownerId)];
    }

    public function hasMalformedPublicKey(): bool
    {
        return '' !== trim($this->publicKey) && null === $this->publicKeyBytes();
    }

    /**
     * @param string $body the raw request body, because the signature covers exactly these bytes
     */
    public function isSignedByDiscord(string $signature, string $timestamp, string $body): bool
    {
        $signatureBytes = self::hexBytes($signature, \SODIUM_CRYPTO_SIGN_BYTES);
        $publicKey = $this->publicKeyBytes();

        return null !== $signatureBytes
            && null !== $publicKey
            && '' !== $timestamp
            && sodium_crypto_sign_verify_detached($signatureBytes, $timestamp.$body, $publicKey);
    }

    public function isOwner(string $userId): bool
    {
        // Without a configured ID nobody is the Owner, and neither is a request without a user.
        return '' !== $userId && trim($this->ownerId) === $userId;
    }

    /**
     * @return non-empty-string|null null when the key is missing or mistyped
     */
    private function publicKeyBytes(): ?string
    {
        return self::hexBytes(trim($this->publicKey), \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
    }

    /**
     * @return non-empty-string|null
     */
    private static function hexBytes(string $hex, int $length): ?string
    {
        // Sodium throws on any other length, and the signature can come from anyone on the internet.
        if (2 * $length !== \strlen($hex) || !ctype_xdigit($hex)) {
            return null;
        }

        return hex2bin($hex) ?: null;
    }
}
