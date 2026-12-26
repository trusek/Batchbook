<?php

namespace App\Reminder;

/**
 * An action on a particular entry, stored in the custom_id of a button and of a dialog. Discord sends it back on a
 * click, also in old messages, so the format must stay readable indefinitely.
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
