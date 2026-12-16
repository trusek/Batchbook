<?php

namespace App\Twig;

use App\Owner\OwnerAccess;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Funkcja `is_owner()`: szablony chowają przed Gościem wszystko, czym się coś zmienia, oraz Stan usług.
 */
final class OwnerExtension extends AbstractExtension
{
    public function __construct(
        private readonly OwnerAccess $access,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('is_owner', $this->access->isOwner(...)),
        ];
    }
}
