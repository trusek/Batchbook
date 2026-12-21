<?php

namespace App\Owner;

use Symfony\Component\HttpFoundation\Cookie;

final readonly class LoginResult
{
    private function __construct(
        public LoginOutcome $outcome,
        private ?Cookie $cookie = null,
        private ?\DateTimeImmutable $blockedUntil = null,
    ) {
    }

    public static function loggedIn(Cookie $cookie): self
    {
        return new self(LoginOutcome::LoggedIn, cookie: $cookie);
    }

    public static function wrongPassword(): self
    {
        return new self(LoginOutcome::WrongPassword);
    }

    public static function blocked(\DateTimeImmutable $until): self
    {
        return new self(LoginOutcome::Blocked, blockedUntil: $until);
    }

    public static function notConfigured(): self
    {
        return new self(LoginOutcome::NotConfigured);
    }

    public function cookie(): Cookie
    {
        return $this->cookie ?? throw new \LogicException(sprintf('Ciasteczko ma tylko wynik LoggedIn, a jest %s.', $this->outcome->name));
    }

    public function blockedUntil(): \DateTimeImmutable
    {
        return $this->blockedUntil ?? throw new \LogicException(sprintf('Koniec blokady ma tylko wynik Blocked, a jest %s.', $this->outcome->name));
    }
}
