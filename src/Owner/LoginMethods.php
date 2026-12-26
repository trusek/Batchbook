<?php

namespace App\Owner;

use App\Health\CheckResult;
use App\Health\ServiceCheck;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The ways the Owner can log in: password and Security Key, each sufficient on its own. A malformed value is
 * reported even when the other method works: otherwise the Owner would find out about it only when they need it.
 */
final class LoginMethods implements ServiceCheck
{
    public function __construct(
        private readonly OwnerPassword $password,
        private readonly SecurityKey $securityKey,
    ) {
    }

    public function anyConfigured(): bool
    {
        return $this->password->isConfigured() || $this->securityKey->isConfigured();
    }

    public function onlySecurityKeyConfigured(): bool
    {
        return $this->securityKey->isConfigured() && !$this->password->isConfigured();
    }

    public function check(\DateTimeImmutable $now): CheckResult
    {
        $problems = [];
        $nobodyLogsIn = !$this->anyConfigured();
        if ($this->password->isDamaged()) {
            $problems[] = $nobodyLogsIn
                ? new TranslatableMessage('OWNER_PASSWORD_HASH in .env is not a password hash: nobody can log in. Enter the hash in single quotes, because without them its $ signs disappear (instructions in README).')
                : new TranslatableMessage('OWNER_PASSWORD_HASH in .env is not a password hash: you can log in only with the Security Key. Enter the hash in single quotes, because without them its $ signs disappear (instructions in README).');
        }
        if (null !== $this->securityKey->problem) {
            $alreadySaid = [] !== $problems;
            $problems[] = $this->securityKey->problem;
            if ($nobodyLogsIn && !$alreadySaid) {
                $problems[] = new TranslatableMessage('Until then nobody can log in.');
            }
        }
        if ([] !== $problems) {
            return CheckResult::failing(...$problems);
        }

        return match (true) {
            $this->password->isConfigured() && $this->securityKey->isConfigured() => CheckResult::working(new TranslatableMessage('The Owner\'s password and Security Key are set.')),
            $this->password->isConfigured() => CheckResult::working(new TranslatableMessage('The Owner\'s password is set.')),
            $this->securityKey->isConfigured() => CheckResult::working(new TranslatableMessage('The Owner\'s Security Key is set, without a password.')),
            default => CheckResult::failing(new TranslatableMessage('OWNER_PASSWORD_HASH is missing in .env: nobody can log in and the application is read-only. Set a password hash or a Security Key (instructions in README).')),
        };
    }
}
