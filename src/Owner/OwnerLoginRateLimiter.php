<?php

namespace App\Owner;

use App\Controller\LoginController;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\AbstractRequestRateLimiter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limit prób logowania z jednego IP (ADR 0003, framework.rate_limiter.owner_login), dla security.firewalls.main.login_throttling.
 * Domyślny limiter Symfony liczy też po nazwie użytkownika i ma luźniejszy limit na samo IP, a tu nazwy nie ma.
 * Za Tailscale Funnel IP klienta pochodzi z X-Forwarded-For (framework.trusted_proxies).
 */
final class OwnerLoginRateLimiter extends AbstractRequestRateLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.owner_login')]
        private readonly RateLimiterFactoryInterface $limiterFactory,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * RateLimiter podaje koniec okna w UTC, a Właściciel i log widzą czas lokalny.
     *
     * @return \DateTimeImmutable|null koniec okna, do którego logowanie z IP żądania jest zablokowane; null, gdy nie jest
     */
    public function blockedUntil(Request $request): ?\DateTimeImmutable
    {
        $limit = $this->peek($request);

        return 0 === $limit->getRemainingTokens() ? $limit->getRetryAfter()->setTimezone($this->clock->now()->getTimezone()) : null;
    }

    /**
     * Nieudane próby w bieżącym oknie, licząc tę, która właśnie się nie udała.
     */
    public function failures(Request $request): int
    {
        $limit = $this->peek($request);

        return $limit->getLimit() - $limit->getRemainingTokens();
    }

    /**
     * login_throttling obejmuje każdy authenticator zapory, także remember-me. Limit dotyczy tylko formularza logowania:
     * inaczej czyjeś nieudane próby z tego samego IP (np. cała sieć domowa) wylogowałyby zapamiętanego Właściciela.
     */
    protected function getLimiters(Request $request): array
    {
        if (LoginController::ROUTE !== $request->attributes->get('_route')) {
            return [];
        }

        // Bez REMOTE_ADDR (tylko poza serwerem HTTP) takie próby dzielą jeden licznik.
        return [$this->limiterFactory->create($request->getClientIp() ?? '')];
    }
}
