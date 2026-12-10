<?php

namespace App\Feedback;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Zgłaszanie uwag do aplikacji jako issue w GitHubie (ADR 0001): issue w REPOSITORY z etykietą LABEL,
 * w treści opis i stopka ze ścieżką strony, z której zgłoszono. Bez danych nastawów, bo repozytorium jest publiczne.
 *
 * Klient `github.client` (config/packages/framework.yaml) ma adres API, nagłówki GitHuba i limit czasu;
 * w testach zastępuje go udawane API (tests/Fake/GitHubApi.php).
 */
final class Feedback
{
    public const REPOSITORY = 'trusek/Batchbook';
    public const LABEL = 'needs-triage';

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
            if (201 === $status) {
                $issue = $response->toArray();
                if (\is_int($issue['number'] ?? null) && \is_string($issue['html_url'] ?? null)) {
                    return FeedbackResult::created($issue['number'], $issue['html_url']);
                }
            }
        } catch (ExceptionInterface) {
            return FeedbackResult::failed(FeedbackFailure::GitHubUnavailable);
        }

        return FeedbackResult::failed(match ($status) {
            401 => FeedbackFailure::InvalidToken,
            403, 404 => FeedbackFailure::NoPermission,
            default => FeedbackFailure::GitHubUnavailable,
        });
    }
}
