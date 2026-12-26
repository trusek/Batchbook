<?php

namespace App\Owner;

use Symfony\Component\HttpFoundation\Request;

/**
 * The page to return to after logging in or changing the language (a query parameter of the address that handles
 * it).
 */
final class LoginTarget
{
    public const PARAMETER = 'return_to';

    /**
     * Only a path in this application: a full address or "//host" in the parameter would be an open redirect
     * to someone else's site from a link sent to the Owner. No control characters or whitespace, because
     * browsers remove e.g. a tab and turn "/\t/host" into "//host".
     */
    public static function from(Request $request): string
    {
        $path = $request->query->getString(self::PARAMETER);

        return 1 === preg_match('#^/(?![/\\\\])[^\s\x00-\x1f\x7f]*\z#', $path) ? $path : '/';
    }
}
