<?php

namespace App\Reminder;

/**
 * Akcja na konkretnym wpisie, zapisana w custom_id przycisku i okienka. Discord odsyła ją przy kliknięciu, także
 * w starych wiadomościach, więc format musi zostać czytelny bezterminowo.
 */
final readonly class PlanButton
{
    public function __construct(
        public PlanAction $action,
        public int $entryId,
    ) {
    }

    public static function fromCustomId(string $customId): ?self
    {
        if (1 !== preg_match('/^plan:([a-z]+):(\d{1,18})$/D', $customId, $match)) {
            return null;
        }
        $action = PlanAction::tryFrom($match[1]);

        return null === $action ? null : new self($action, (int) $match[2]);
    }

    public function customId(): string
    {
        return sprintf('plan:%s:%d', $this->action->value, $this->entryId);
    }
}
