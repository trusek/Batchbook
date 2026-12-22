<?php

namespace App\Owner;

use App\Health\CheckResult;
use App\Health\ServiceCheck;

/**
 * Sposoby logowania Właściciela: hasło i Klucz, każdy z nich sam wystarcza. Uszkodzoną wartość zgłaszamy także wtedy,
 * gdy drugi sposób działa: inaczej Właściciel dowiedziałby się o niej dopiero, gdy będzie jej potrzebował.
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
            $problems[] = sprintf(
                'OWNER_PASSWORD_HASH w .env nie jest hashem hasła: %s. Wpisz hash w apostrofach, bo znaki $ bez nich znikają (instrukcja w README).',
                $nobodyLogsIn ? 'nikt się nie zaloguje' : 'zalogujesz się tylko Kluczem',
            );
        }
        if (null !== $this->securityKey->problem) {
            $alreadySaid = [] !== $problems;
            $problems[] = $this->securityKey->problem.($nobodyLogsIn && !$alreadySaid ? ' Do tego czasu nikt się nie zaloguje.' : '');
        }
        if ([] !== $problems) {
            return CheckResult::failing(implode(' ', $problems));
        }

        return match (true) {
            $this->password->isConfigured() && $this->securityKey->isConfigured() => CheckResult::working('Hasło i Klucz Właściciela są ustawione.'),
            $this->password->isConfigured() => CheckResult::working('Hasło Właściciela jest ustawione.'),
            $this->securityKey->isConfigured() => CheckResult::working('Klucz Właściciela jest ustawiony, bez hasła.'),
            default => CheckResult::failing('Brak OWNER_PASSWORD_HASH w .env: nikt się nie zaloguje, aplikacja działa tylko do odczytu. Ustaw hash hasła albo Klucz (instrukcja w README).'),
        };
    }
}
