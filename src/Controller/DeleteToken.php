<?php

namespace App\Controller;

/**
 * Token CSRF formularza templates/_delete_form.html.twig.
 * ID musi być na liście bezstanowych tokenów w config/packages/csrf.yaml.
 */
final class DeleteToken
{
    public const ID = 'delete';
    public const FIELD = '_csrf_token';
}
