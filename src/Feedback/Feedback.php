<?php

namespace App\Feedback;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use App\Kernel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Zgłaszanie uwag do aplikacji jako issue w GitHubie (ADR 0001): issue w REPOSITORY z etykietą LABEL,
 * w treści opis i stopka ze ścieżką strony, z której zgłoszono. Bez danych nastawów, bo repozytorium jest publiczne.
 *
 * Klient `github.client` (config/packages/framework.yaml) ma adres API, nagłówki GitHuba i limit czasu;
 * w testach zastępuje go udawane API (tests/Fake/GitHubApi.php).
 */
final class Feedback implements ServiceCheck
{
    public const REPOSITORY = 'trusek/Batchbook';
    public const LABEL = 'needs-triage';

    /** Token GitHuba, który wygaśnie w ciągu tylu dni, trzeba już wymienić. */
    public const TOKEN_EXPIRY_WARNING_DAYS = 14;

    public function __construct(
        #[Autowire(service: 'github.client')]
        private readonly HttpClientInterface $github,
        #[Autowire(env: 'GITHUB_TOKEN')]
        private readonly string $token,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->token);
    }

    /**
     * Sprawdza token bez zakładania issue (Stan usług): odczyt repozytorium REPOSITORY.
     * Wykrywa brak tokena, token odrzucony lub wygasły (401), niedostępność GitHuba i token, który wygaśnie
     * w ciągu TOKEN_EXPIRY_WARNING_DAYS dni. Uprawnień tokena nie sprawdza: repozytorium jest publiczne,
     * więc odczyt udaje się każdym ważnym tokenem, a zapisu issue nie da się sprawdzić bez zapisu.
     * 403/404 (np. repozytorium zmienione na prywatne) to brak uprawnień.
     */
    public function check(\DateTimeImmutable $now): CheckResult
    {
        if (!$this->isConfigured()) {
            return CheckResult::failing(FeedbackFailure::NotConfigured->message());
        }

        try {
            $response = $this->github->request('GET', sprintf('/repos/%s', self::REPOSITORY), [
                'auth_bearer' => trim($this->token),
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                return CheckResult::failing(self::failureFor($response)->message());
            }
            $expiresAt = self::expiration($response->getHeaders(false));
        } catch (ExceptionInterface) {
            return CheckResult::failing(FeedbackFailure::GitHubUnavailable->message());
        }

        if (null === $expiresAt) {
            return CheckResult::working('Token działa.');
        }
        $expires = $expiresAt->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('d.m.Y');
        if ($expiresAt < $now->modify(sprintf('+%d days', self::TOKEN_EXPIRY_WARNING_DAYS))) {
            return CheckResult::failing(sprintf('Token wygasa %s. Wygeneruj nowy token i podmień GITHUB_TOKEN w .env (instrukcja w README).', $expires));
        }

        return CheckResult::working(sprintf('Token działa, wygasa %s.', $expires));
    }

    /**
     * Data wygaśnięcia z nagłówka GitHuba, np. „2026-04-22 06:31:31 UTC”; null dla tokenów bez daty.
     *
     * @param array<string, list<string>> $headers
     */
    private static function expiration(array $headers): ?\DateTimeImmutable
    {
        $value = $headers['github-authentication-token-expiration'][0] ?? null;
        if (null === $value) {
            return null;
        }
        $expiresAt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s T', trim($value))
            ?: \DateTimeImmutable::createFromFormat('Y-m-d H:i:s O', trim($value));

        return false === $expiresAt ? null : $expiresAt;
    }

    /**
     * @param string $pagePath ścieżka strony bez zapytania, np. /nastawy/12
     */
    public function report(string $title, string $description, string $pagePath): FeedbackResult
    {
        if (!$this->isConfigured()) {
            return FeedbackResult::failed(FeedbackFailure::NotConfigured);
        }

        $footer = sprintf('Zgłoszono z: `%s`', $pagePath);
        $description = trim($description);

        try {
            $response = $this->github->request('POST', sprintf('/repos/%s/issues', self::REPOSITORY), [
                'auth_bearer' => trim($this->token),
                'json' => [
                    'title' => trim($title),
                    'body' => '' === $description ? $footer : $description."\n\n".$footer,
                    'labels' => [self::LABEL],
                ],
            ]);

            $status = $response->getStatusCode();
            $issue = 201 === $status ? $response->toArray() : [];

            if (\is_int($issue['number'] ?? null) && \is_string($issue['html_url'] ?? null)) {
                return FeedbackResult::created($issue['number'], $issue['html_url']);
            }

            return FeedbackResult::failed(self::failureFor($response));
        } catch (ExceptionInterface) {
            return FeedbackResult::failed(FeedbackFailure::GitHubUnavailable);
        }
    }

    /**
     * Niepowodzenie dla odpowiedzi GitHuba innej niż oczekiwana. 403 z wyczerpanym limitem zapytań
     * (x-ratelimit-remaining: 0) to chwilowa niedostępność, nie brak uprawnień.
     */
    private static function failureFor(ResponseInterface $response): FeedbackFailure
    {
        $status = $response->getStatusCode();
        $rateLimited = '0' === ($response->getHeaders(false)['x-ratelimit-remaining'][0] ?? null);

        return match (true) {
            401 === $status => FeedbackFailure::InvalidToken,
            403 === $status && $rateLimited => FeedbackFailure::GitHubUnavailable,
            403 === $status, 404 === $status => FeedbackFailure::NoPermission,
            default => FeedbackFailure::GitHubUnavailable,
        };
    }
}
