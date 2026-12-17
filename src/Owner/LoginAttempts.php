<?php

namespace App\Owner;

use Monolog\Attribute\WithMonologChannel;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[WithMonologChannel('login')]
final class LoginAttempts
{
    private const LIMIT = 5;
    private const WINDOW = 15 * 60;

    public function __construct(
        #[Autowire(service: 'login_attempts.cache')]
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function blockedUntil(string $ip, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $key = $this->key($ip);
        $item = $this->cache->getItem($key);
        if (!$item->isHit()) {
            return null;
        }

        $state = $this->state($item);
        if (null === $state) {
            $this->cache->deleteItem($key);

            return null;
        }

        $until = $this->windowEnd($state['windowStart'], $now);
        if ($now >= $until) {
            $this->cache->deleteItem($key);

            return null;
        }
        if ($state['failures'] < self::LIMIT) {
            return null;
        }

        $this->logger->warning('Login rejected while blocked.', [
            'ip' => $ip,
            'until' => $until->format(\DateTimeInterface::ATOM),
        ]);

        return $until;
    }

    public function recordFailure(string $ip, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $key = $this->key($ip);
        $item = $this->cache->getItem($key);
        $state = $item->isHit() ? $this->state($item) : null;

        if (null === $state || $now >= $this->windowEnd($state['windowStart'], $now)) {
            $state = ['windowStart' => $now->getTimestamp(), 'failures' => 0];
        }

        ++$state['failures'];
        $item->set($state);
        $item->expiresAfter(self::WINDOW);
        $this->cache->save($item);

        $this->logger->warning('Login failed.', [
            'ip' => $ip,
            'failures' => $state['failures'],
        ]);

        $until = $this->windowEnd($state['windowStart'], $now);
        if (self::LIMIT === $state['failures']) {
            $this->logger->warning('Login blocked.', [
                'ip' => $ip,
                'until' => $until->format(\DateTimeInterface::ATOM),
            ]);
        }

        return $state['failures'] >= self::LIMIT ? $until : null;
    }

    public function recordSuccess(string $ip): void
    {
        $this->cache->deleteItem($this->key($ip));
    }

    /** @return array{windowStart: int, failures: int}|null */
    private function state(CacheItemInterface $item): ?array
    {
        $state = $item->get();
        if (!is_array($state) || !is_int($state['windowStart'] ?? null) || !is_int($state['failures'] ?? null)) {
            return null;
        }

        return ['windowStart' => $state['windowStart'], 'failures' => $state['failures']];
    }

    private function windowEnd(int $windowStart, \DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimestamp($windowStart)->modify('+'.self::WINDOW.' seconds');
    }

    private function key(string $ip): string
    {
        return 'owner_login_'.hash('sha256', $ip);
    }
}