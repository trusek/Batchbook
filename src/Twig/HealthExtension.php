<?php

namespace App\Twig;

use App\Health\HealthSummary;
use App\Health\ServiceHealth;
use Psr\Clock\ClockInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Funkcja `service_health()` dla kropki stanu usług w pasku bocznym (templates/_sidebar.html.twig),
 * żeby kontrolery nie musiały przekazywać stanu do każdego widoku. Czyta tylko zapisany wynik.
 */
final class HealthExtension extends AbstractExtension
{
    public function __construct(
        private readonly ServiceHealth $health,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('service_health', $this->summary(...)),
        ];
    }

    public function summary(): HealthSummary
    {
        return $this->health->summary($this->clock->now());
    }
}
