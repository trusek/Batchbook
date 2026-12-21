<?php

namespace App\Health;

use App\Discord\DiscordChannel;
use App\Feedback\Feedback;
use App\Owner\OwnerPassword;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Stan usług (GLOSSARY).
 * Sprawdzenie uruchamia codziennie cron (app:health:check) albo przycisk „Sprawdź teraz” na stronie stanu usług;
 * pasek boczny i strona tylko czytają zapisany wynik (summary()), bez żądań do GitHuba i Discorda.
 * Plik stanu trzyma tylko ostatni wynik, więc historię sprawdzeń daje log (kanał health), wpis dla każdej usługi.
 */
#[WithMonologChannel('health')]
final class ServiceHealth
{
    public function __construct(
        private readonly BackupCheck $backups,
        private readonly Feedback $feedback,
        private readonly DiscordChannel $discord,
        private readonly OwnerPassword $ownerPassword,
        private readonly ServiceStatusFile $statusFile,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function check(\DateTimeImmutable $now): HealthSummary
    {
        $statuses = array_map(
            fn (Service $service): ServiceStatus => ServiceStatus::of($service, $this->checkFor($service)->check($now), $now),
            Service::cases(),
        );
        foreach ($statuses as $status) {
            $this->log($status);
        }
        $this->statusFile->save($statuses);

        return new HealthSummary($statuses, $now);
    }

    public function summary(\DateTimeImmutable $now): HealthSummary
    {
        return new HealthSummary($this->statusFile->load(), $now);
    }

    private function log(ServiceStatus $status): void
    {
        $context = ['service' => $status->service->value, 'detail' => $status->detail];
        if ($status->working) {
            $this->logger->info(sprintf('Usługa działa: %s.', $status->service->label()), $context);
        } else {
            $this->logger->warning(sprintf('Usługa nie działa: %s.', $status->service->label()), $context);
        }
    }

    private function checkFor(Service $service): ServiceCheck
    {
        return match ($service) {
            Service::Backups => $this->backups,
            Service::Feedback => $this->feedback,
            Service::Discord => $this->discord,
            Service::Login => $this->ownerPassword,
        };
    }
}
