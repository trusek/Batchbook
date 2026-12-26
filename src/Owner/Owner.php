<?php

namespace App\Owner;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The only user of the application (GLOSSARY: "Owner"), assembled from environment variables, with no accounts in
 * the database.
 * The password hash and the Security Key are here together because both sign the remember-me cookie
 * (security.yaml: signature_properties): changing either logs out all devices, so a lost Security Key loses access
 * at once.
 */
final readonly class Owner implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const IDENTIFIER = 'owner';

    public function __construct(
        private string $passwordHash,
        private string $securityKey,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getRoles(): array
    {
        return [OwnerAuthenticator::ROLE];
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function getSecurityKey(): string
    {
        return $this->securityKey;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
