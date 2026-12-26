<?php

namespace App\Twig;

use App\Sidebar\Sidebar;
use App\Sidebar\SidebarBatch;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The `sidebar_batches()` function for the sidebar in templates/_sidebar.html.twig, so controllers do not have to
 * pass the batch list to every view.
 */
final class SidebarExtension extends AbstractExtension
{
    public function __construct(private readonly Sidebar $sidebar)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('sidebar_batches', $this->batches(...)),
        ];
    }

    /**
     * @return list<SidebarBatch>
     */
    public function batches(): array
    {
        return $this->sidebar->batches();
    }
}
