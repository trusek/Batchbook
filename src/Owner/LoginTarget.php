<?php

namespace App\Owner;

use Symfony\Component\HttpFoundation\Request;

/**
 * Strona, na którą Właściciel wraca po zalogowaniu (parametr adresu strony logowania).
 */
final class LoginTarget
{
    public const PARAMETER = 'powrot';

    /**
     * Tylko ścieżka w tej aplikacji: pełny adres albo „//host” w parametrze dałby otwarte przekierowanie
     * na cudzą stronę z linku podesłanego Właścicielowi. Bez znaków sterujących i odstępów, bo przeglądarka
     * usuwa np. tabulator i z „/\t/host” robi „//host”.
     */
    public static function from(Request $request): string
    {
        $path = $request->query->getString(self::PARAMETER);

        return 1 === preg_match('#^/(?![/\\\\])[^\s\x00-\x1f\x7f]*\z#', $path) ? $path : '/';
    }
}
