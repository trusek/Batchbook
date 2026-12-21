<?php

namespace App\Owner;

use Symfony\Component\HttpFoundation\Cookie;

final readonly class LoginResult
{
    private function __construct(
        public ?Cookie $cookie,
        public ?\DateTimeImmutable $blockedUntil,
    ) {
    }

    public static function loggedIn(Cookie $cookie): self
    {
        return new self($cookie, null);
    }

    public static function wrongPassword(): self
    {
        return new self(null, null);
    }

    public static function blocked(\DateTimeImmutable $until): self
    {
        return new self(null, $until);
    }
}
