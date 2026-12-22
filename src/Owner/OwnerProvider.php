<?php

namespace App\Owner;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * @implements UserProviderInterface<Owner>
 */
final class OwnerProvider implements UserProviderInterface
{
    public function __construct(
        #[Autowire(env: 'trim:OWNER_PASSWORD_HASH')]
        private readonly string $passwordHash,
        #[Autowire(env: 'trim:OWNER_SECURITY_KEY')]
        private readonly string $securityKey,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): Owner
    {
        if (Owner::IDENTIFIER !== $identifier) {
            throw new UserNotFoundException();
        }

        return new Owner($this->passwordHash, $this->securityKey);
    }

    public function refreshUser(UserInterface $user): Owner
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return Owner::class === $class;
    }
}
