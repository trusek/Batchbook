<?php

namespace App\Owner;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Logowanie samym hasłem chroni tylko limit prób z jednego IP (ADR 0003, framework.rate_limiter.owner_login):
 * po jego wyczerpaniu blokada trwa do końca okna, także dla poprawnego hasła.
 * Za Tailscale Funnel wszyscy mogą mieć jedno IP i wtedy limit jest wspólny; to ryzyko ADR 0003 przyjmuje.
 */
#[WithMonologChannel('login')]
final class LoginAttempts
{
    public function __construct(
        private readonly OwnerLogin $login,
        #[Autowire(service: 'limiter.owner_login')]
        private readonly RateLimiterFactoryInterface $limiter,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function logIn(string $password, string $ip, \DateTimeImmutable $now): LoginResult
    {
        // Bez hasha nikt się nie zaloguje, więc nie ma czego chronić ani czego zapisywać w logu.
        if (!$this->login->isConfigured()) {
            return LoginResult::notConfigured();
        }

        // Próba jest liczona pod blokadą przed wolnym password_verify: równoległe żądania nie przejdą razem przez limit.
        $limiter = $this->limiter->create($ip);
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            return $this->blocked('Odrzucone logowanie w trakcie blokady.', $ip, $limit, $now);
        }

        $cookie = $this->login->logIn($password, $now);
        if (null !== $cookie) {
            // Za Funnelem daje to atakującemu ze wspólnego IP świeży limit, ale Właściciel loguje się rzadko
            // (ciasteczko na 90 dni), a bez zerowania sam mógłby się zablokować po kilku literówkach.
            $limiter->reset();

            return LoginResult::loggedIn($cookie);
        }

        $this->logger->warning('Nieudane logowanie.', ['ip' => $ip, 'failures' => $limit->getLimit() - $limit->getRemainingTokens()]);
        if (0 === $limit->getRemainingTokens()) {
            return $this->blocked('Logowanie zablokowane.', $ip, $limit, $now);
        }

        return LoginResult::wrongPassword();
    }

    private function blocked(string $message, string $ip, RateLimit $limit, \DateTimeImmutable $now): LoginResult
    {
        $until = $limit->getRetryAfter()->setTimezone($now->getTimezone());
        $this->logger->warning($message, ['ip' => $ip, 'until' => $until->format(\DateTimeInterface::ATOM)]);

        return LoginResult::blocked($until);
    }
}
