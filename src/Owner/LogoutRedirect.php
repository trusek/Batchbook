<?php

namespace App\Owner;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Wylogowanie to POST, a zapora przekierowuje na security.firewalls.main.logout.target ze statusem 302. Turbo wymaga
 * po wysłanym formularzu 303, tak jak każde inne przekierowanie po POST w aplikacji.
 */
final class LogoutRedirect
{
    /**
     * Po DefaultLogoutListener (priorytet 64), który dopiero tworzy przekierowanie.
     */
    #[AsEventListener(dispatcher: 'security.event_dispatcher.main')]
    public function __invoke(LogoutEvent $event): void
    {
        $event->getResponse()?->setStatusCode(Response::HTTP_SEE_OTHER);
    }
}
