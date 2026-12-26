<?php

namespace App\Health;

use App\Discord\DiscordChannel;
use App\Feedback\Feedback;
use App\Owner\LoginMethods;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Service Health (GLOSSARY).
 * Cron (app:health:check) runs the check every day, or the "Check now" button on the Service Health page does; the
 * sidebar and the page only read the saved result (summary()), without requests to GitHub and Discord.
 * The status file keeps only the last result, so the log (the health channel) provides the history of checks, one
 * record per service.
 */
#[WithMonologChannel('health')]
final class ServiceHealth
{
    public function __construct(
        private readonly BackupCheck $backups,
        private readonly Feedback $feedback,
        private readonly DiscordChannel $discord,
        private readonly LoginMethods $loginMethods,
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
        $context = ['service' => $status->service->value, 'detail' => $status->describeInEnglish()];
        if ($status->working) {
            $this->logger->info(sprintf('Service works: %s.', $status->service->label()->getMessage()), $context);
        } else {
            $this->logger->warning(sprintf('Service does not work: %s.', $status->service->label()->getMessage()), $context);
        }
    }

    private function checkFor(Service $service): ServiceCheck
    {
        return match ($service) {
            Service::Backups => $this->backups,
            Service::Feedback => $this->feedback,
            Service::Discord => $this->discord,
            Service::Login => $this->loginMethods,
        };
    }
}
