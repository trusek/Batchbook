<?php

namespace App\Owner;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * The attempt limit is the only protection against password guessing (ADR 0003), so a trace of attempts and blocks
 * makes it possible to notice someone guessing.
 * The log leaves out the password entered: a failed attempt is often a typo in the real password.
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
     * After login_throttling (priority 0), which only then counts the first attempt in the window.
     */
    #[AsEventListener(priority: -10)]
    public function __invoke(LoginFailureEvent $event): void
    {
        if ($event->getAuthenticator() instanceof SecurityKeyAuthenticator) {
            $this->logger->warning('Failed Security Key login.', ['ip' => $event->getRequest()->getClientIp(), 'reason' => $event->getException()->getMessage()]);

            return;
        }
        // An invalid remember-me cookie (e.g. after the hash changed) is not a login attempt.
        if (!$event->getAuthenticator() instanceof OwnerAuthenticator) {
            return;
        }
        $request = $event->getRequest();
        $ip = $request->getClientIp();
        $duringBlock = $event->getException() instanceof TooManyLoginAttemptsAuthenticationException;
        if (!$duringBlock) {
            $this->logger->warning('Failed login.', ['ip' => $ip, 'failures' => $this->limiter->failures($request)]);
        }

        $until = $this->limiter->blockedUntil($request);
        if (null !== $until) {
            $message = $duringBlock ? 'Login rejected during the block.' : 'Login blocked.';
            $this->logger->warning($message, ['ip' => $ip, 'until' => $until->format(\DateTimeInterface::ATOM)]);
        }
    }
}
