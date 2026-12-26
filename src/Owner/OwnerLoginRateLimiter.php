<?php

namespace App\Owner;

use App\Controller\LoginController;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\AbstractRequestRateLimiter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The limit of login attempts from one IP (ADR 0003, framework.rate_limiter.owner_login), for
 * security.firewalls.main.login_throttling.
 * Symfony's default limiter also counts by username and has a looser limit for the IP alone, and there is no
 * username here.
 * Behind Tailscale Funnel the client's IP comes from X-Forwarded-For (framework.trusted_proxies).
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
     * RateLimiter gives the end of the window in UTC, while the Owner and the log see local time.
     *
     * @return \DateTimeImmutable|null end of the window until which login from the IP of the request is blocked; null when it is not
     */
    public function blockedUntil(Request $request): ?\DateTimeImmutable
    {
        $limit = $this->peek($request);

        return 0 === $limit->getRemainingTokens() ? $limit->getRetryAfter()->setTimezone($this->clock->now()->getTimezone()) : null;
    }

    /**
     * Failed attempts in the current window, counting the one that has just failed.
     */
    public function failures(Request $request): int
    {
        $limit = $this->peek($request);

        return $limit->getLimit() - $limit->getRemainingTokens();
    }

    /**
     * login_throttling covers every authenticator of the firewall, including remember-me. The limit concerns
     * only the login form: otherwise someone's failed attempts from the same IP (e.g. the whole home network)
     * would log out a remembered Owner.
     */
    protected function getLimiters(Request $request): array
    {
        if (LoginController::ROUTE !== $request->attributes->get('_route')) {
            return [];
        }

        // Without REMOTE_ADDR (only outside an HTTP server) such attempts share one counter.
        return [$this->limiterFactory->create($request->getClientIp() ?? '')];
    }
}
