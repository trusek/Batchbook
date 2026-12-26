<?php

namespace App\Command;

use App\Discord\DeliveryOutcome;
use App\Discord\DiscordChannel;
use App\Discord\Message;
use App\Discord\MessageKind;
use App\Health\ServiceHealth;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Service Health (GLOSSARY). Cron on the server runs it once a day (README: "Service Health") with the output
 * appended to ~/batchbook/health.log, so every message starts with the day.
 */
#[AsCommand(
    name: 'app:health:check',
    description: 'Checks the backups, the GitHub token, Discord (bot, click handling, webhook) and login; reports problems on Discord.',
)]
final class CheckHealthCommand extends Command
{
    public function __construct(
        private readonly ServiceHealth $health,
        private readonly DiscordChannel $discord,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the message instead of sending it (the result is saved anyway).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $now = $this->clock->now();
        $day = $now->format('Y-m-d');

        $summary = $this->health->check($now);
        $text = $summary->message($this->discord->link('health'), $this->translator);
        $delivery = $this->discord->deliver(MessageKind::ServiceStatus, null === $text ? null : new Message($text), (bool) $input->getOption('dry-run'));
        $failing = $summary->failingLabels();

        match ($delivery->outcome) {
            DeliveryOutcome::NothingToSend => $output->writeln(sprintf('%s: all services work.', $day)),
            DeliveryOutcome::DryRun => $output->writeln((string) $delivery->content, OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Disabled => $output->writeln(sprintf('%s: not working: %s. Message disabled. %s', $day, $failing, $delivery->reason)),
            DeliveryOutcome::Failed => $errors->writeln(sprintf('%s: not working: %s. Message not sent. %s', $day, $failing, $delivery->reason), OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Sent => $output->writeln(sprintf('%s: not working: %s. Message sent.', $day, $failing)),
        };

        return DeliveryOutcome::Failed === $delivery->outcome ? Command::FAILURE : Command::SUCCESS;
    }
}
