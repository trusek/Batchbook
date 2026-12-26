<?php

namespace App\Owner;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Logging out is a POST, and the firewall redirects to security.firewalls.main.logout.target with status 302.
 * After a submitted form Turbo requires 303, like every other redirect after a POST in the application.
 */
final class LogoutRedirect
{
    /**
     * After DefaultLogoutListener (priority 64), which creates the redirect.
     */
    #[AsEventListener(dispatcher: 'security.event_dispatcher.main')]
    public function __invoke(LogoutEvent $event): void
    {
        $event->getResponse()?->setStatusCode(Response::HTTP_SEE_OTHER);
    }
}
