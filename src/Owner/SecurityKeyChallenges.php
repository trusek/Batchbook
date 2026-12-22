<?php

namespace App\Owner;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Jednorazowe wyzwania do podpisania Kluczem. Wyzwanie samo niesie termin ważności i podpis aplikacji, więc wydanie go
 * Gościowi niczego nie zapisuje: ani sesji, ani pliku, którymi obcy mógłby zapełnić dysk. Zapisujemy dopiero zużyte
 * do udanego logowania.
 */
final class SecurityKeyChallenges
{
    /** Dłużej niż okienko przeglądarki (SecurityKeyController::TIMEOUT_MS). */
    private const LIFETIME_SECONDS = 120;
    /** Dłużej niż ważność wyzwania, żeby zapis o zużyciu nie zniknął przed nim. */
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
     * @return bool false, gdy wyzwanie było już zużyte albo nie udało się tego zapisać
     */
    public function markUsed(string $challenge): bool
    {
        $key = 'security_key_challenge.'.hash('sha256', $challenge);
        // Bez blokady dwa równoczesne żądania z tą samą odpowiedzią przeszłyby oba.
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
