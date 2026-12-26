<?php

namespace App\Controller;

/**
 * The CSRF token of the Done and Cancel buttons (templates/entry/_plan_actions.html.twig).
 * The ID must be on the list of stateless tokens in config/packages/csrf.yaml.
 */
final class PlanToken
{
    public const ID = 'plan';
    public const FIELD = '_csrf_token';
}
