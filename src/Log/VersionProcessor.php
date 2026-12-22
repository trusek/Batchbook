<?php

namespace App\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Wersja w każdym wpisie zamiast jednej linii przy starcie, bo FrankenPHP nie ma wyraźnego startu aplikacji.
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
