<?php

namespace App\Owner;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hash hasła Właściciela (ADR 0003): na serwerze jest tylko on. Hasło sprawdza Security (security.providers.owner).
 */
final class OwnerPassword implements ServiceCheck
{
    public function __construct(
        #[Autowire(env: 'trim:OWNER_PASSWORD_HASH')]
        private readonly string $passwordHash,
    ) {
    }

    /**
     * Pusty albo zniekształcony hash znaczy, że nikt się nie zaloguje: aplikacja działa tylko do odczytu.
     */
    public function isConfigured(): bool
    {
        return null !== password_get_info($this->passwordHash)['algo'];
    }

    public function check(\DateTimeImmutable $now): CheckResult
    {
        if ('' === $this->passwordHash) {
            return CheckResult::failing('Brak OWNER_PASSWORD_HASH w .env: nikt się nie zaloguje, aplikacja działa tylko do odczytu. Ustaw hash hasła (instrukcja w README).');
        }
        if (!$this->isConfigured()) {
            return CheckResult::failing('OWNER_PASSWORD_HASH w .env nie jest hashem hasła: nikt się nie zaloguje. Wpisz hash w apostrofach, bo znaki $ bez nich znikają (instrukcja w README).');
        }

        return CheckResult::working('Hasło Właściciela jest ustawione.');
    }
}
