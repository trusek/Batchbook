<?php

namespace App\Feedback;

/**
 * Wynik zgłoszenia uwagi: założone issue (numer i adres) albo rodzaj niepowodzenia.
 */
final readonly class FeedbackResult
{
    private function __construct(
        public ?int $issueNumber,
        public ?string $issueUrl,
        public ?FeedbackFailure $failure,
    ) {
    }

    public static function created(int $issueNumber, string $issueUrl): self
    {
        return new self($issueNumber, $issueUrl, null);
    }

    public static function failed(FeedbackFailure $failure): self
    {
        return new self(null, null, $failure);
    }

    public function isCreated(): bool
    {
        return null === $this->failure;
    }
}
