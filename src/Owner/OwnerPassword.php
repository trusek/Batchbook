<?php

namespace App\Owner;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hash hasła Właściciela (ADR 0003): na serwerze jest tylko on. Hasło sprawdza Security (security.providers.owner).
 */
final class OwnerPassword
{
    public function __construct(
        #[Autowire(env: 'trim:OWNER_PASSWORD_HASH')]
        private readonly string $passwordHash,
    ) {
    }

    public function isConfigured(): bool
    {
        return null !== password_get_info($this->passwordHash)['algo'];
    }

    public function isDamaged(): bool
    {
        return '' !== $this->passwordHash && !$this->isConfigured();
    }
}
