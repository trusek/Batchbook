<?php

namespace App\Owner;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Logowanie Właściciela samym hasłem (ADR 0003): bez nazwy użytkownika i bez kont. Na serwerze jest tylko hash hasła.
 *
 * Zalogowanego Właściciela pamięta ciasteczko, a nie sesja na serwerze. Ciasteczko niesie datę ważności i podpis.
 * Podpis zależy od APP_SECRET i od hasha hasła, więc nowy hash wylogowuje wszystkie urządzenia.
 */
final class OwnerLogin implements ServiceCheck
{
    public const COOKIE = 'wlasciciel';

    /** Liczone od ostatniej wizyty: każda odpowiedź dla Właściciela odnawia ciasteczko (OwnerAccess). */
    public const REMEMBER_DAYS = 90;

    public function __construct(
        #[Autowire(env: 'OWNER_PASSWORD_HASH')]
        private readonly string $passwordHash,
        #[Autowire(param: 'kernel.secret')]
        private readonly string $secret,
    ) {
    }

    /**
     * Pusty albo zniekształcony hash znaczy, że nikt się nie zaloguje: aplikacja działa tylko do odczytu.
     */
    public function isConfigured(): bool
    {
        return null !== password_get_info($this->hash())['algo'];
    }

    /**
     * @return Cookie|null ciasteczko zalogowanego Właściciela; null przy złym haśle albo braku hasha
     */
    public function logIn(string $password, \DateTimeImmutable $now): ?Cookie
    {
        if (!$this->isConfigured() || !password_verify($password, $this->hash())) {
            return null;
        }

        return $this->cookieFor($now);
    }

    public function cookieFor(\DateTimeImmutable $now): Cookie
    {
        $expires = $now->modify(sprintf('+%d days', self::REMEMBER_DAYS))->getTimestamp();

        return Cookie::create(self::COOKIE, $expires.'.'.$this->signature($expires), $expires);
    }

    public function forget(): Cookie
    {
        return Cookie::create(self::COOKIE, null);
    }

    public function recognizes(?string $cookie, \DateTimeImmutable $now): bool
    {
        if (null === $cookie || !$this->isConfigured() || 1 !== preg_match('/^(\d+)\.([0-9a-f]{64})$/', $cookie, $parts)) {
            return false;
        }
        $expires = (int) $parts[1];

        return $expires > $now->getTimestamp() && hash_equals($this->signature($expires), $parts[2]);
    }

    public function check(\DateTimeImmutable $now): CheckResult
    {
        if ('' === $this->hash()) {
            return CheckResult::failing('Brak OWNER_PASSWORD_HASH w .env: nikt się nie zaloguje, aplikacja działa tylko do odczytu. Ustaw hash hasła (instrukcja w README).');
        }
        if (!$this->isConfigured()) {
            return CheckResult::failing('OWNER_PASSWORD_HASH w .env nie jest hashem hasła: nikt się nie zaloguje. Wpisz hash w apostrofach, bo znaki $ bez nich znikają (instrukcja w README).');
        }

        return CheckResult::working('Hasło Właściciela jest ustawione.');
    }

    private function signature(int $expires): string
    {
        return hash_hmac('sha256', self::COOKIE.'|'.$expires, $this->secret.'|'.$this->hash());
    }

    private function hash(): string
    {
        return trim($this->passwordHash);
    }
}
