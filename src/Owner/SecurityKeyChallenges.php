<?php

namespace App\Owner;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * One-time challenges to be signed with the Security Key. A challenge itself carries its expiry time and the
 * application's signature, so issuing one to a Guest stores nothing: neither a session nor a file, with which a
 * stranger could fill the disk. We store only those used for a successful login.
 */
final class SecurityKeyChallenges
{
    /** Longer than the browser dialog (SecurityKeyController::TIMEOUT_MS). */
    private const LIFETIME_SECONDS = 120;
    /** Longer than the challenge is valid, so the record of its use does not disappear before it does. */
    private const USED_MARKER_SECONDS = 2 * self::LIFETIME_SECONDS;
    private const RANDOM_BYTES = 32;
    private const EXPIRY_BYTES = 8;

    public function __construct(
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        private readonly string $secret,
        private readonly CacheItemPoolInterface $cache,
        private readonly LockFactory $locks,
        private readonly ClockInterface $clock,
    ) {
    }

    public function issue(): string
    {
        $payload = random_bytes(self::RANDOM_BYTES).pack('J', $this->clock->now()->getTimestamp() + self::LIFETIME_SECONDS);

        return $payload.$this->sign($payload);
    }

    public function isValid(string $challenge): bool
    {
        $payload = substr($challenge, 0, self::RANDOM_BYTES + self::EXPIRY_BYTES);
        if (!hash_equals($this->sign($payload), substr($challenge, \strlen($payload)))) {
            return false;
        }
        $expiry = unpack('J', $payload, self::RANDOM_BYTES);

        return false !== $expiry && $this->clock->now()->getTimestamp() <= $expiry[1];
    }

    /**
     * @return bool false when the challenge was already used or recording its use failed
     */
    public function markUsed(string $challenge): bool
    {
        $key = 'security_key_challenge.'.hash('sha256', $challenge);
        // Without a lock, two simultaneous requests with the same answer would both pass.
        $lock = $this->locks->createLock($key);
        $lock->acquire(true);
        try {
            $item = $this->cache->getItem($key);

            return !$item->isHit() && $this->cache->save($item->set(true)->expiresAfter(self::USED_MARKER_SECONDS));
        } finally {
            $lock->release();
        }
    }

    private function sign(string $payload): string
    {
        return hash_hmac('sha256', 'security-key-challenge'.$payload, $this->secret, true);
    }
}
