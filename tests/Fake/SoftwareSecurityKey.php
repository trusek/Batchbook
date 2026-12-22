<?php

namespace App\Tests\Fake;

use CBOR\ByteStringObject;
use CBOR\MapItem;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\UnsignedIntegerObject;
use ParagonIE\ConstantTime\Base64UrlSafe;

/**
 * Programowy klucz bezpieczeństwa: podpisuje wyzwania własną parą kluczy P-256, tak jak Klucz przez przeglądarkę.
 */
final class SoftwareSecurityKey
{
    private const USER_PRESENT = 0x01;

    private readonly \OpenSSLAsymmetricKey $privateKey;

    public function __construct(private readonly string $credentialId = 'klucz-wlasciciela')
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        \assert(false !== $key);
        $this->privateKey = $key;
    }

    /**
     * Wartość OWNER_SECURITY_KEY, taka jak z bin/read-security-key.ps1.
     */
    public function configuration(string $domain): string
    {
        return implode(':', [$domain, Base64UrlSafe::encodeUnpadded($this->credentialId), Base64UrlSafe::encodeUnpadded($this->publicKey())]);
    }

    /**
     * @return array{id: string, clientDataJSON: string, authenticatorData: string, signature: string}
     */
    public function answer(string $challenge, string $origin, ?string $domain = null, bool $touched = true): array
    {
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false], \JSON_THROW_ON_ERROR);
        $domain ??= (string) parse_url($origin, \PHP_URL_HOST);
        $authenticatorData = hash('sha256', $domain, true).\chr($touched ? self::USER_PRESENT : 0).pack('N', 1);
        openssl_sign($authenticatorData.hash('sha256', $clientData, true), $signature, $this->privateKey, \OPENSSL_ALGO_SHA256);

        return array_map(Base64UrlSafe::encodeUnpadded(...), [
            'id' => $this->credentialId,
            'clientDataJSON' => $clientData,
            'authenticatorData' => $authenticatorData,
            'signature' => $signature,
        ]);
    }

    private function publicKey(): string
    {
        $details = openssl_pkey_get_details($this->privateKey);
        \assert(false !== $details);

        return (string) MapObject::create([
            MapItem::create(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2)),
            MapItem::create(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7)),
            MapItem::create(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1)),
            MapItem::create(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($details['ec']['x'], 32, "\0", \STR_PAD_LEFT))),
            MapItem::create(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($details['ec']['y'], 32, "\0", \STR_PAD_LEFT))),
        ]);
    }
}
