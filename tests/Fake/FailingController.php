<?php

namespace App\Tests\Fake;

/**
 * Strona, która zawsze kończy się niezłapanym wyjątkiem, jak błąd aplikacji. Tylko w środowisku test
 * (config/routes.yaml, config/services.yaml), bo aplikacja nie ma strony, którą da się zepsuć na żądanie.
 */
final class FailingController
{
    public const PATH = '/test/blad-aplikacji';
    public const MESSAGE = 'Celowy błąd aplikacji z testu.';

    public function __invoke(): never
    {
        throw new \RuntimeException(self::MESSAGE);
    }
}
