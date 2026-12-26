<?php

namespace App\Feedback;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use App\Kernel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Reports feedback on the application as an issue on GitHub (ADR 0001).
 * Without any batch data, because the repository is public.
 *
 * The `github.client` client (config/packages/framework.yaml) has the API address, GitHub headers and timeout; in
 * tests a fake API replaces it (tests/Fake/GitHubApi.php).
 */
final class Feedback implements ServiceCheck
{
    public const REPOSITORY = 'trusek/Batchbook';
    public const LABEL = 'needs-triage';

    /** A GitHub token that expires within this many days already needs replacing. */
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
     * Checks the token without creating an issue: reads the REPOSITORY repository.
     * It does not check the token's permissions: the repository is public, so any valid token can read it, and
     * writing issues cannot be checked without writing one.
     * 403/404 (e.g. the repository was made private) means no permission.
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
            return CheckResult::working(new TranslatableMessage('The token works.'));
        }
        $expires = $expiresAt->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('d.m.Y');
        if ($expiresAt < $now->modify(sprintf('+%d days', self::TOKEN_EXPIRY_WARNING_DAYS))) {
            return CheckResult::failing(new TranslatableMessage('The token expires on %date%. Generate a new token and replace GITHUB_TOKEN in .env (instructions in README).', ['%date%' => $expires]));
        }

        return CheckResult::working(new TranslatableMessage('The token works and expires on %date%.', ['%date%' => $expires]));
    }

    /**
     * The expiry date from GitHub's header, e.g. "2026-04-22 06:31:31 UTC"; null for tokens without one.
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

    public function report(string $title, string $description, string $pagePath): FeedbackResult
    {
        if (!$this->isConfigured()) {
            return FeedbackResult::failed(FeedbackFailure::NotConfigured);
        }

        $footer = sprintf('Reported from: `%s`', $pagePath);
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
     * 403 with the request limit used up (x-ratelimit-remaining: 0) means temporary unavailability, not a
     * missing permission.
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
