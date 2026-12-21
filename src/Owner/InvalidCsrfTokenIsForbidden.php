<?php

namespace App\Owner;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;

/**
 * #[IsCsrfTokenValid] rzuca InvalidCsrfTokenException, czyli wyjątek uwierzytelniania. Zapora traktuje go jak brak
 * logowania: przekierowuje zalogowanego Właściciela na stronę logowania, zamiast odmówić. Zły token to odmowa (403).
 */
final class InvalidCsrfTokenIsForbidden
{
    /**
     * Przed ExceptionListener zapory (priorytet 1). Bez poprzedniego wyjątku, bo zapora szuka
     * wyjątku uwierzytelniania także w łańcuchu poprzednich.
     */
    #[AsEventListener(priority: 2)]
    public function __invoke(ExceptionEvent $event): void
    {
        if ($event->getThrowable() instanceof InvalidCsrfTokenException) {
            $event->setThrowable(new AccessDeniedHttpException('Nieprawidłowy token CSRF.'));
        }
    }
}
