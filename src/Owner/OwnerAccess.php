<?php

namespace App\Owner;

use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Kto ogląda stronę: Właściciel (ważne ciasteczko z OwnerLogin) czy Gość. Te same zasady w sieci domowej
 * i z internetu, bez wyjątków po IP (ADR 0003).
 */
final class OwnerAccess implements EventSubscriberInterface
{
    private const REQUEST_ATTRIBUTE = '_owner';

    public function __construct(
        private readonly OwnerLogin $login,
        private readonly ClockInterface $clock,
        private readonly RequestStack $requests,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'recognize',
            KernelEvents::CONTROLLER => 'guard',
            KernelEvents::RESPONSE => 'prolong',
        ];
    }

    /**
     * Strony błędów renderuje podżądanie, więc liczy się żądanie główne.
     */
    public function isOwner(): bool
    {
        return true === $this->requests->getMainRequest()?->attributes->get(self::REQUEST_ATTRIBUTE);
    }

    public function recognize(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $request->attributes->set(
            self::REQUEST_ATTRIBUTE,
            $this->login->recognizes($request->cookies->get(OwnerLogin::COOKIE), $this->clock->now()),
        );
    }

    /**
     * Gość wraca po zalogowaniu tylko na stronę, którą otworzył (GET). Wysłanego formularza nie da się powtórzyć,
     * więc po POST trafia na pulpit.
     */
    public function guard(ControllerEvent $event): void
    {
        if ([] === $event->getAttributes(OwnerOnly::class) || $this->isOwner()) {
            return;
        }
        $request = $event->getRequest();
        $parameters = $request->isMethodSafe() ? [LoginTarget::PARAMETER => $request->getRequestUri()] : [];
        $loginUrl = $this->urls->generate('login', $parameters);

        $event->setController(static fn (): Response => new RedirectResponse($loginUrl, Response::HTTP_SEE_OTHER));
    }

    /**
     * Odpowiedzi, które same ustawiają ciasteczko (zalogowanie, wylogowanie), zostają bez zmian.
     */
    public function prolong(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->isOwner() || self::setsOwnerCookie($event->getResponse())) {
            return;
        }
        $event->getResponse()->headers->setCookie($this->login->cookieFor($this->clock->now()));
    }

    private static function setsOwnerCookie(Response $response): bool
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (OwnerLogin::COOKIE === $cookie->getName()) {
                return true;
            }
        }

        return false;
    }
}
