<?php

namespace App\Discord;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Odbiór kliknięć z Discorda (ADR 0004): zamiast hasła Właściciela wystarcza podpis Discorda i ID konta Właściciela.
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
     * @return array<string, string> zmienna środowiskowa => wartość, pusta = brak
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
     * @param string $body surowa treść żądania, bo podpis obejmuje dokładnie te bajty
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
        // Bez skonfigurowanego ID nikt nie jest Właścicielem, także żądanie bez użytkownika.
        return '' !== $userId && trim($this->ownerId) === $userId;
    }

    /**
     * @return non-empty-string|null null, gdy klucza nie ma albo jest błędnie wpisany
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
        // Sodium zgłasza wyjątek przy innej długości, a podpis przychodzi od kogokolwiek z internetu.
        if (2 * $length !== \strlen($hex) || !ctype_xdigit($hex)) {
            return null;
        }

        return hex2bin($hex) ?: null;
    }
}
