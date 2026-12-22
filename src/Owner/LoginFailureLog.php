<?php

namespace App\Owner;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Limit prób to jedyna ochrona przed zgadywaniem hasła (ADR 0003), więc ślad prób i blokad pozwala zauważyć zgadującego.
 * Log jest bez wpisanego hasła: nieudana próba to często literówka w prawdziwym haśle.
 */
#[WithMonologChannel('login')]
final class LoginFailureLog
{
    public function __construct(
        private readonly OwnerLoginRateLimiter $limiter,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Po login_throttling (priorytet 0), który dopiero wtedy liczy pierwszą próbę w oknie.
     */
    #[AsEventListener(priority: -10)]
    public function __invoke(LoginFailureEvent $event): void
    {
        if ($event->getAuthenticator() instanceof SecurityKeyAuthenticator) {
            $this->logger->warning('Nieudane logowanie Kluczem.', ['ip' => $event->getRequest()->getClientIp(), 'reason' => $event->getException()->getMessage()]);

            return;
        }
        // Nieważne ciasteczko remember-me (np. po zmianie hasha) to nie próba logowania.
        if (!$event->getAuthenticator() instanceof OwnerAuthenticator) {
            return;
        }
        $request = $event->getRequest();
        $ip = $request->getClientIp();
        $duringBlock = $event->getException() instanceof TooManyLoginAttemptsAuthenticationException;
        if (!$duringBlock) {
            $this->logger->warning('Nieudane logowanie.', ['ip' => $ip, 'failures' => $this->limiter->failures($request)]);
        }

        $until = $this->limiter->blockedUntil($request);
        if (null !== $until) {
            $message = $duringBlock ? 'Odrzucone logowanie w trakcie blokady.' : 'Logowanie zablokowane.';
            $this->logger->warning($message, ['ip' => $ip, 'until' => $until->format(\DateTimeInterface::ATOM)]);
        }
    }
}
