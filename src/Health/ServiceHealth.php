<?php

namespace App\Health;

use App\Discord\DiscordChannel;
use App\Feedback\Feedback;

/**
 * Stan usług (GLOSSARY): sprawdza usługi wokół aplikacji (Service) i zapisuje ostatni wynik każdej.
 * Reguły należą do usług (ServiceCheck); tu jest tylko przypisanie usługi do jej sprawdzenia.
 * Sprawdzenie uruchamia codziennie cron (app:health:check) albo przycisk „Sprawdź teraz” na stronie stanu usług;
 * pasek boczny i strona tylko czytają zapisany wynik (summary()), bez żądań do GitHuba i Discorda.
 */
final class ServiceHealth
{
    public function __construct(
        private readonly BackupCheck $backups,
        private readonly Feedback $feedback,
        private readonly DiscordChannel $discord,
        private readonly ServiceStatusFile $statusFile,
    ) {
    }

    /**
     * Sprawdza wszystkie usługi, zapisuje wyniki i zwraca je jako podsumowanie.
     */
    public function check(\DateTimeImmutable $now): HealthSummary
    {
        $statuses = array_map(
            fn (Service $service): ServiceStatus => ServiceStatus::of($service, $this->checkFor($service)->check($now), $now),
            Service::cases(),
        );
        $this->statusFile->save($statuses);

        return new HealthSummary($statuses, $now);
    }

    /**
     * Ostatnio zapisany stan usług.
     */
    public function summary(\DateTimeImmutable $now): HealthSummary
    {
        return new HealthSummary($this->statusFile->load(), $now);
    }

    private function checkFor(Service $service): ServiceCheck
    {
        return match ($service) {
            Service::Backups => $this->backups,
            Service::Feedback => $this->feedback,
            Service::Discord => $this->discord,
        };
    }
}
