<?php

namespace App\Owner;

use App\Controller\LoginController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Kto ogląda stronę: Właściciel (zalogowany w Security) czy Gość. Te same zasady w sieci domowej
 * i z internetu, bez wyjątków po IP (ADR 0003).
 */
final class OwnerAccess implements EventSubscriberInterface
{
    /** Rola Właściciela w security.providers.owner. */
    public const ROLE = 'ROLE_OWNER';

    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => 'guard',
        ];
    }

    public function isOwner(): bool
    {
        return $this->security->isGranted(self::ROLE);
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
        $loginUrl = $this->urls->generate(LoginController::ROUTE, $parameters);

        $event->setController(static fn (): Response => new RedirectResponse($loginUrl, Response::HTTP_SEE_OTHER));
    }
}
