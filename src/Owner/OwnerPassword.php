<?php

namespace App\Owner;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The hash of the Owner's password (ADR 0003): the server has nothing but the hash. Security checks the password
 * (security.providers.owner).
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
