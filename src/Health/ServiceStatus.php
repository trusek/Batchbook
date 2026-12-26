<?php

namespace App\Health;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The last result of checking one service (GLOSSARY: "Service Health"), saved in the service status file
 * (ServiceStatusFile), overwritten by every check, without history.
 */
final readonly class ServiceStatus
{
    /**
     * @param list<TranslatableMessage> $details
     */
    public function __construct(
        public Service $service,
        public bool $working,
        public array $details,
        public \DateTimeImmutable $checkedAt,
    ) {
    }

    public static function of(Service $service, CheckResult $result, \DateTimeImmutable $checkedAt): self
    {
        return new self($service, $result->working, $result->details, $checkedAt);
    }

    public function describe(TranslatorInterface $translator): string
    {
        return implode(' ', array_map(static fn (TranslatableMessage $detail): string => $detail->trans($translator), $this->details));
    }

    /**
     * For the log. The English text is the translation key, so it needs no translator.
     */
    public function describeInEnglish(): string
    {
        return implode(' ', array_map(static fn (TranslatableMessage $detail): string => strtr($detail->getMessage(), $detail->getParameters()), $this->details));
    }
}
