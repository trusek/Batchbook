<?php

namespace App\Feedback;

/**
 * Wynik sprawdzenia tokena GitHuba bez zakładania issue: niepowodzenie (jak przy zgłoszeniu) albo poprawny token
 * z datą wygaśnięcia, gdy GitHub ją podał (tokeny fine-grained).
 */
final readonly class TokenCheck
{
    public function __construct(
        public ?FeedbackFailure $failure,
        public ?\DateTimeImmutable $expiresAt = null,
    ) {
    }
}
