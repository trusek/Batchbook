<?php

namespace App\Twig;

use App\Health\HealthSummary;
use App\Health\ServiceHealth;
use Psr\Clock\ClockInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The `service_health()` function for the Service Health dot in the sidebar (templates/_sidebar.html.twig), so
 * controllers do not have to pass the state to every view.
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
