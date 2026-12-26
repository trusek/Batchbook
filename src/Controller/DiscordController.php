<?php

namespace App\Controller;

use App\Discord\Clicks;
use App\Discord\Message;
use App\Entity\Entry;
use App\Reminder\PlanAction;
use App\Reminder\PlanButton;
use App\Reminder\ReminderLayout;
use App\Repository\EntryRepository;
use App\Time\Calendar;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * No login and no CSRF: Discord sends these requests, not the Owner's browser. Discord's signature replaces them
 * (ADR 0004).
 * Discord waits 3 s for a response. The interaction token in the request is a secret, so the request body never
 * goes to the log.
 */
#[WithMonologChannel('discord')]
final class DiscordController
{
    private const PING = 1;
    private const BUTTON_CLICK = 3;
    private const MODAL_SUBMIT = 5;

    private const PONG = 1;
    private const CHANNEL_MESSAGE = 4;
    private const UPDATE_MESSAGE = 7;
    private const MODAL = 9;

    /** A message visible only to the person who clicked. */
    private const EPHEMERAL_FLAG = 1 << 6;

    public function __construct(
        private readonly Clicks $clicks,
        private readonly EntryRepository $entries,
        private readonly ReminderLayout $layout,
        private readonly Calendar $calendar,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * The Polish address may still be registered in the Discord Developer Portal; without it the buttons would stop working.
     */
    #[Route('/discord/clicks', name: 'discord_clicks', methods: ['POST'])]
    #[Route('/discord/klikniecia', name: 'discord_clicks_legacy', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $isSigned = $this->clicks->isSignedByDiscord(
            (string) $request->headers->get('X-Signature-Ed25519'),
            (string) $request->headers->get('X-Signature-Timestamp'),
            $request->getContent(),
        );
        if (!$isSigned) {
            $this->logRejected('signature');

            return new Response(status: Response::HTTP_UNAUTHORIZED);
        }

        $interaction = json_decode($request->getContent(), true);
        $type = $interaction['type'] ?? null;
        if (self::PING === $type) {
            return new JsonResponse(['type' => self::PONG]);
        }

        $userId = (string) ($interaction['member']['user']['id'] ?? '');
        if (!$this->clicks->isOwner($userId)) {
            $this->logRejected('not_owner', ['user' => $userId]);

            return self::respond(self::CHANNEL_MESSAGE, [
                'flags' => self::EPHEMERAL_FLAG,
                'content' => $this->translator->trans('Only the Owner can mark Plans.'),
            ]);
        }

        $button = PlanButton::fromCustomId((string) ($interaction['data']['custom_id'] ?? ''));
        $sent = $interaction['message']['components'] ?? null;
        if (null === $button || !\is_array($sent) || !\in_array($type, [self::BUTTON_CLICK, self::MODAL_SUBMIT], true)) {
            $this->logRejected('unknown');

            return new Response(status: Response::HTTP_BAD_REQUEST);
        }

        return self::BUTTON_CLICK === $type ? $this->ask($button, $sent) : $this->close($button, $sent);
    }

    /**
     * @param array<array<string, mixed>> $sent components of the clicked message
     */
    private function ask(PlanButton $button, array $sent): Response
    {
        $plan = $this->findPlan($button);
        $this->logAccepted('button', $button, null === $plan ? 'unchanged' : 'asked');

        // There is nothing to ask when the entry was closed or deleted elsewhere: the message shows its
        // state right away.
        return null === $plan ? $this->update($sent) : self::respond(self::MODAL, $this->layout->question($button, $plan));
    }

    /**
     * @param array<array<string, mixed>> $sent components of the message the dialog was opened from
     */
    private function close(PlanButton $button, array $sent): Response
    {
        $plan = $this->findPlan($button);
        if (null !== $plan) {
            match ($button->action) {
                PlanAction::Done => $plan->markDone($this->calendar),
                PlanAction::Cancel => $plan->cancel(),
            };
            $this->entries->save($plan);
        }
        $this->logAccepted('confirmation', $button, null === $plan ? 'unchanged' : 'changed');

        return $this->update($sent);
    }

    private function findPlan(PlanButton $button): ?Entry
    {
        $entry = $this->entries->findVisible($button->entryId);

        return null !== $entry && $entry->isPlan() ? $entry : null;
    }

    /**
     * @param array<array<string, mixed>> $sent
     */
    private function update(array $sent): Response
    {
        return self::respond(self::UPDATE_MESSAGE, [
            'flags' => Message::COMPONENTS_FLAG,
            'components' => $this->layout->refresh($sent),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function respond(int $type, array $data): Response
    {
        return new JsonResponse(['type' => $type, 'data' => $data]);
    }

    private function logAccepted(string $step, PlanButton $button, string $outcome): void
    {
        $this->logger->info('Accepted a click from Discord.', [
            'step' => $step,
            'action' => $button->action->value,
            'entry' => $button->entryId,
            'outcome' => $outcome,
        ]);
    }

    /**
     * @param array<string, string> $context
     */
    private function logRejected(string $reason, array $context = []): void
    {
        $this->logger->warning('Rejected a click from Discord.', ['reason' => $reason] + $context);
    }
}
