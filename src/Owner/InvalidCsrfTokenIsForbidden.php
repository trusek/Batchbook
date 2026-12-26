<?php

namespace App\Owner;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;

/**
 * #[IsCsrfTokenValid] throws InvalidCsrfTokenException, which is an authentication exception. The firewall treats
 * it as a missing login: it redirects a logged-in Owner to the login page instead of refusing. A bad token means
 * refusal (403).
 */
final class InvalidCsrfTokenIsForbidden
{
    /**
     * Before the firewall's ExceptionListener (priority 1). Without a previous exception, because the firewall
     * also looks for an authentication exception in the chain of previous ones.
     */
    #[AsEventListener(priority: 2)]
    public function __invoke(ExceptionEvent $event): void
    {
        if ($event->getThrowable() instanceof InvalidCsrfTokenException) {
            $event->setThrowable(new AccessDeniedHttpException('Invalid CSRF token.'));
        }
    }
}
