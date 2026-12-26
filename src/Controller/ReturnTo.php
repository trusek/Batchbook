<?php

namespace App\Controller;

/**
 * The page an action on a Plan returns to (templates/entry/_plan_actions.html.twig).
 * A fixed value instead of a return address from the request: the redirect must not lead outside the application.
 */
final class ReturnTo
{
    public const FIELD = 'from';
    public const DASHBOARD = 'dashboard';
}
