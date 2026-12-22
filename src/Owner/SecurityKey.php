<?php

namespace App\Owner;

use CBOR\Decoder;
use CBOR\Normalizable;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Key\Ec2Key;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webauthn\StringStream;

/**
 * Klucz Właściciela (GLOSSARY) z OWNER_SECURITY_KEY: `domena:identyfikator:klucz publiczny COSE`, dwa ostatnie
 * w base64url. Wartość wypisuje bin/read-security-key.ps1.
 * Klucz jest związany z domeną z APP_URL, a nie z nagłówka Host, bo nagłówek podaje klient.
 */
final class SecurityKey
{
    public const LOCAL_DOMAIN = 'localhost';

    public readonly string $domain;
    public readonly string $credentialId;
    /** COSE */
    public readonly string $publicKey;
    /** @var string|null co poprawić; null, gdy Klucz działa albo go nie ustawiono */
    public readonly ?string $problem;

    private readonly bool $present;
    /** @var string|null adres pochodzenia z APP_URL; null przy pustym APP_URL */
    private readonly ?string $appOrigin;

    public function __construct(
        #[Autowire(env: 'trim:OWNER_SECURITY_KEY')]
        string $configuration,
        #[Autowire(env: 'trim:APP_URL')]
        public readonly string $appUrl,
    ) {
        $this->present = '' !== $configuration;
        $parts = explode(':', $configuration);
        $this->domain = $parts[0];
        $this->credentialId = self::decode($parts[1] ?? '');
        $this->publicKey = self::decode($parts[2] ?? '');

        $url = parse_url($appUrl);
        $scheme = strtolower($url['scheme'] ?? '');
        $appDomain = '' === $appUrl ? self::LOCAL_DOMAIN : strtolower($url['host'] ?? '');
        $this->appOrigin = '' === $appUrl ? null : $scheme.'://'.$appDomain.(isset($url['port']) ? ':'.$url['port'] : '');

        $this->problem = match (true) {
            !$this->present => null,
            3 !== \count($parts) || '' === $this->domain || '' === $this->credentialId || !self::isPublicKey($this->publicKey) => 'OWNER_SECURITY_KEY w .env jest uszkodzony. Odczytaj Klucz ponownie (bin/read-security-key.ps1) i wklej całą linijkę.',
            '' !== $appUrl && !self::browserAllowsKey($scheme, $appDomain) => sprintf('Klucz nie działa z APP_URL %s: potrzebny jest adres https:// z domeną.', $appUrl),
            $this->domain !== $appDomain => sprintf(
                'Klucz odczytano dla domeny %s, a %s. Odczytaj Klucz ponownie dla właściwego adresu (bin/read-security-key.ps1).',
                $this->domain,
                '' === $appUrl ? 'przy pustym APP_URL działa tylko '.self::LOCAL_DOMAIN : 'APP_URL wskazuje '.$appDomain,
            ),
            default => null,
        };
    }

    public function isConfigured(): bool
    {
        return $this->present && null === $this->problem;
    }

    /**
     * Przy pustym APP_URL nie znamy portu (HTTP_PORT), więc na localhost pasuje każdy.
     */
    public function allowedOriginFor(string $origin): string
    {
        if (null !== $this->appOrigin) {
            return $this->appOrigin;
        }

        return 1 === preg_match('#^https?://'.self::LOCAL_DOMAIN.'(:\d+)?\z#', $origin) ? $origin : 'http://'.self::LOCAL_DOMAIN;
    }

    private static function browserAllowsKey(string $scheme, string $domain): bool
    {
        return self::LOCAL_DOMAIN === $domain
            || ('https' === $scheme && str_contains($domain, '.') && false === filter_var($domain, \FILTER_VALIDATE_IP));
    }

    private static function isPublicKey(string $cose): bool
    {
        try {
            $stream = new StringStream($cose);
            $data = Decoder::create()->decode($stream);
            if (!$stream->isEOF() || !$data instanceof Normalizable) {
                return false;
            }
            $key = Ec2Key::create((array) $data->normalize());

            return ES256::ID === $key->alg() && Ec2Key::CURVE_P256 === $key->curveId() && $key->isOnCurve();
        } catch (\Exception) {
            // Biblioteki zgłaszają uszkodzone dane wieloma klasami wyjątków; każda znaczy to samo.
            return false;
        }
    }

    private static function decode(string $value): string
    {
        try {
            return Base64UrlSafe::decodeNoPadding($value);
        } catch (\Exception) {
            return '';
        }
    }
}
