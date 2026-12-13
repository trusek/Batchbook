<?php

namespace App\Health;

use App\Feedback\Feedback;
use App\Kernel;
use App\Reminder\DiscordWebhook;

/**
 * Stan usług (GLOSSARY): sprawdza usługi wokół aplikacji (Service) i zapisuje ostatni wynik każdej.
 * Sprawdzenie uruchamia codziennie cron (app:health:check) albo przycisk „Sprawdź teraz” na stronie stanu usług;
 * pasek boczny i strona tylko czytają zapisany wynik (summary()), bez żądań do GitHuba i Discorda.
 */
final class ServiceHealth
{
    /** Token GitHuba, który wygaśnie w ciągu tylu dni, trzeba już wymienić. */
    public const TOKEN_EXPIRY_WARNING_DAYS = 14;

    public function __construct(
        private readonly BackupCheck $backups,
        private readonly Feedback $feedback,
        private readonly DiscordWebhook $discord,
        private readonly ServiceStatusFile $statusFile,
    ) {
    }

    /**
     * Sprawdza wszystkie usługi i zapisuje wyniki.
     *
     * @return list<ServiceStatus> w kolejności Service::cases()
     */
    public function check(\DateTimeImmutable $now): array
    {
        $statuses = array_map(
            fn (Service $service): ServiceStatus => ServiceStatus::of($service, $this->checkService($service, $now), $now),
            Service::cases(),
        );
        $this->statusFile->save($statuses);

        return $statuses;
    }

    /**
     * Ostatnio zapisany stan usług.
     */
    public function summary(\DateTimeImmutable $now): HealthSummary
    {
        return new HealthSummary($this->statusFile->load(), $now);
    }

    private function checkService(Service $service, \DateTimeImmutable $now): CheckResult
    {
        return match ($service) {
            Service::Backups => $this->backups->check($now),
            Service::Feedback => $this->checkFeedback($now),
            Service::Discord => null === ($problem = $this->discord->problem())
                ? CheckResult::working('Webhook działa.')
                : CheckResult::failing($problem),
        };
    }

    private function checkFeedback(\DateTimeImmutable $now): CheckResult
    {
        $token = $this->feedback->checkToken();
        if (null !== $token->failure) {
            return CheckResult::failing($token->failure->message());
        }
        if (null === $token->expiresAt) {
            return CheckResult::working('Token działa.');
        }

        $expires = $token->expiresAt->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('d.m.Y');
        if ($token->expiresAt < $now->modify(sprintf('+%d days', self::TOKEN_EXPIRY_WARNING_DAYS))) {
            return CheckResult::failing(sprintf('Token wygasa %s. Wygeneruj nowy token i podmień GITHUB_TOKEN w .env (instrukcja w README).', $expires));
        }

        return CheckResult::working(sprintf('Token działa, wygasa %s.', $expires));
    }
}
