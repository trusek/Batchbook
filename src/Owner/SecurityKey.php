<?php

namespace App\Owner;

use CBOR\Decoder;
use CBOR\Normalizable;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Key\Ec2Key;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\TranslatableMessage;
use Webauthn\StringStream;

/**
 * The Owner's Security Key (GLOSSARY) from OWNER_SECURITY_KEY: `domain:identifier:COSE public key`, the last two
 * in base64url. bin/read-security-key.ps1 prints the value.
 * The key is bound to the domain from APP_URL, not from the Host header, because the client supplies the header.
 */
final class SecurityKey
{
    public const LOCAL_DOMAIN = 'localhost';

    public readonly string $domain;
    public readonly string $credentialId;
    /** COSE */
    public readonly string $publicKey;
    /** null when the Security Key works or is not set */
    public readonly ?TranslatableMessage $problem;

    private readonly bool $present;
    /** @var string|null origin from APP_URL; null when APP_URL is empty */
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
            3 !== \count($parts) || '' === $this->domain || '' === $this->credentialId || !self::isPublicKey($this->publicKey) => new TranslatableMessage('OWNER_SECURITY_KEY in .env is malformed. Read the Security Key again (bin/read-security-key.ps1) and paste the whole line.'),
            '' !== $appUrl && !self::browserAllowsKey($scheme, $appDomain) => new TranslatableMessage('The Security Key does not work with APP_URL %url%: an https:// address with a domain is required.', ['%url%' => $appUrl]),
            $this->domain === $appDomain => null,
            '' === $appUrl => new TranslatableMessage('The Security Key was read for the domain %domain%, but with an empty APP_URL only %expected% works. Read the Security Key again for the right address (bin/read-security-key.ps1).', ['%domain%' => $this->domain, '%expected%' => $appDomain]),
            default => new TranslatableMessage('The Security Key was read for the domain %domain%, but APP_URL points to %expected%. Read the Security Key again for the right address (bin/read-security-key.ps1).', ['%domain%' => $this->domain, '%expected%' => $appDomain]),
        };
    }

    public function isConfigured(): bool
    {
        return $this->present && null === $this->problem;
    }

    /**
     * With an empty APP_URL we do not know the port (HTTP_PORT), so any port on localhost matches.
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
            // The libraries report damaged data with many exception classes; each means the same.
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
