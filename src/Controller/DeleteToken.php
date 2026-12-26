<?php

namespace App\Controller;

/**
 * The CSRF token of the templates/_delete_form.html.twig form.
 * The ID must be on the list of stateless tokens in config/packages/csrf.yaml.
 */
final class DeleteToken
{
    public const ID = 'delete';
    public const FIELD = '_csrf_token';
}
