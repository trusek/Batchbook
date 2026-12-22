<?php

namespace App\Owner;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Jedyny użytkownik aplikacji (GLOSSARY: „Właściciel”), złożony ze zmiennych środowiskowych, bez kont w bazie.
 * Hash hasła i Klucz są tu razem, bo oba podpisują ciasteczko remember-me (security.yaml: signature_properties):
 * zmiana któregokolwiek wylogowuje wszystkie urządzenia, więc zgubiony Klucz od razu traci dostęp.
 */
final readonly class Owner implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const IDENTIFIER = 'wlasciciel';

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
