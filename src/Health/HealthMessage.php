<?php

namespace App\Health;

use App\Entity\ServiceStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Treść wiadomości na Discorda o usługach, które nie działają: nagłówek z liczbą, pozycja „• usługa: opis”
 * i link do strony stanu usług (z APP_URL; pusty APP_URL pomija link).
 */
final class HealthMessage
{
    /** Limit znaków wiadomości Discorda. */
    private const MAX_LENGTH = 2000;

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(env: 'APP_URL')]
        private readonly string $appUrl,
    ) {
    }

    /**
     * @param list<ServiceStatus> $statuses wyniki wszystkich usług
     *
     * @return string|null treść albo null, gdy wszystkie usługi działają
     */
    public function compose(array $statuses): ?string
    {
        $failing = ServiceStatus::failing($statuses);
        if ([] === $failing) {
            return null;
        }

        $lines = [sprintf('**Stan usług: nie działa %d z %d**', \count($failing), \count($statuses))];
        foreach ($failing as $status) {
            $lines[] = sprintf('• %s: %s', $status->getService()->label(), $status->getDetail());
        }
        $appUrl = rtrim(trim($this->appUrl), '/');
        if ('' !== $appUrl) {
            $lines[] = 'Szczegóły: '.$appUrl.$this->urls->generate('health');
        }

        return mb_substr(implode("\n", $lines), 0, self::MAX_LENGTH);
    }
}
