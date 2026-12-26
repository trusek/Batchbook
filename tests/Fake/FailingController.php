<?php

namespace App\Tests\Fake;

/**
 * A page that always ends with an uncaught exception, like an application error. Only in the test environment
 * (config/routes.yaml, config/services.yaml), because the application has no page that can be broken on demand.
 */
final class FailingController
{
    public const PATH = '/test/application-error';
    public const MESSAGE = 'Deliberate application error from a test.';

    public function __invoke(): never
    {
        throw new \RuntimeException(self::MESSAGE);
    }
}
