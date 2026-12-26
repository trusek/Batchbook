<?php

namespace App\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The Version in every record instead of one line at startup, because FrankenPHP has no distinct application
 * start.
 */
#[AsMonologProcessor]
final readonly class VersionProcessor
{
    public function __construct(
        #[Autowire(env: 'APP_VERSION')]
        private string $version,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $record->extra['version'] = $this->version;

        return $record;
    }
}
