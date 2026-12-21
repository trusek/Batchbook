<?php

namespace App\Controller;

/**
 * Strona, na którą wraca akcja na Planie (templates/entry/_plan_actions.html.twig).
 * Stała wartość zamiast adresu powrotu z żądania: przekierowanie nie może prowadzić poza aplikację.
 */
final class ReturnTo
{
    public const FIELD = 'from';
    public const DASHBOARD = 'dashboard';
}
