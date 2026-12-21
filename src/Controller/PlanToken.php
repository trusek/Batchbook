<?php

namespace App\Controller;

/**
 * Token CSRF przycisków Zrobione i Anuluj (templates/entry/_plan_actions.html.twig).
 * ID musi być na liście bezstanowych tokenów w config/packages/csrf.yaml.
 */
final class PlanToken
{
    public const ID = 'plan';
    public const FIELD = '_csrf_token';

    /**
     * Stała wartość zamiast adresu powrotu z żądania: przekierowanie nie może prowadzić poza aplikację.
     */
    public const FROM_FIELD = 'from';
    public const FROM_DASHBOARD = 'dashboard';
}
