<?php

namespace App\Owner;

use Monolog\Attribute\WithMonologChannel;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Każda nieudana próba logowania i blokada trafia do logu (ADR 0003), bez wpisanego hasła.
 */
#[WithMonologChannel('login')]
final class LoginFailureLog
{
    public function __construct(
        private readonly OwnerLoginRateLimiter $limiter,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Po login_throttling (priorytet 0), który dopiero wtedy liczy pierwszą próbę w oknie.
     */
    #[AsEventListener(priority: -10)]
    public function __invoke(LoginFailureEvent $event): void
    {
        // Nieważne ciasteczko remember-me (np. po zmianie hasha) to nie próba logowania.
        if (!$event->getAuthenticator() instanceof OwnerAuthenticator) {
            return;
        }
        $request = $event->getRequest();
        $ip = $request->getClientIp();
        if ($event->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
            $this->blocked('Odrzucone logowanie w trakcie blokady.', $ip, $this->limiter->blockedUntil($request));

            return;
        }

        $this->logger->warning('Nieudane logowanie.', ['ip' => $ip, 'failures' => $this->limiter->failures($request)]);
        $until = $this->limiter->blockedUntil($request);
        if (null !== $until) {
            $this->blocked('Logowanie zablokowane.', $ip, $until);
        }
    }

    private function blocked(string $message, ?string $ip, ?\DateTimeImmutable $until): void
    {
        $until = $until?->setTimezone($this->clock->now()->getTimezone());
        $this->logger->warning($message, ['ip' => $ip, 'until' => $until?->format(\DateTimeInterface::ATOM)]);
    }
}
