<?php

namespace App\Health;

/**
 * Ostatni wynik sprawdzenia jednej usługi (GLOSSARY: „Stan usług”), zapisany w pliku stanu usług
 * (ServiceStatusFile), nadpisywany przy każdym sprawdzeniu, bez historii.
 */
final readonly class ServiceStatus
{
    public function __construct(
        public Service $service,
        public bool $working,
        public string $detail,
        public \DateTimeImmutable $checkedAt,
    ) {
    }

    public static function of(Service $service, CheckResult $result, \DateTimeImmutable $checkedAt): self
    {
        return new self($service, $result->working, $result->detail, $checkedAt);
    }
}
