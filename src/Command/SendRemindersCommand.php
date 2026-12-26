<?php

namespace App\Command;

use App\Discord\DeliveryOutcome;
use App\Discord\DiscordChannel;
use App\Discord\MessageKind;
use App\Reminder\Reminder;
use App\Time\Calendar;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The Discord Reminder (GLOSSARY). Cron on the server runs it once a day (README: "Reminders") with the output
 * appended to ~/batchbook/reminders.log, so every message starts with the day.
 */
#[AsCommand(
    name: 'app:reminders:send',
    description: 'Sends a Discord reminder of Plans that are overdue, in 3 days and tomorrow.',
)]
final class SendRemindersCommand extends Command
{
    public function __construct(
        private readonly Reminder $reminder,
        private readonly DiscordChannel $discord,
        private readonly Calendar $calendar,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'Calculate as if today were this day (YYYY-MM-DD); today by default.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the reminder instead of sending it.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        $date = $input->getOption('date');
        $today = \is_string($date) ? Calendar::parseDay($date) : $this->calendar->today();
        if (null === $today) {
            $errors->writeln(sprintf('Invalid date "%s", use YYYY-MM-DD.', $date));

            return Command::INVALID;
        }
        $day = $today->format('Y-m-d');

        $delivery = $this->discord->deliver(MessageKind::Reminder, $this->reminder->compose($today), (bool) $input->getOption('dry-run'));

        match ($delivery->outcome) {
            DeliveryOutcome::NothingToSend => $output->writeln(sprintf('%s: nothing to remind about.', $day)),
            DeliveryOutcome::DryRun => $output->writeln((string) $delivery->content, OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Disabled => $output->writeln(sprintf('%s: reminders disabled. %s', $day, $delivery->reason)),
            DeliveryOutcome::Failed => $errors->writeln(sprintf('%s: reminder not sent. %s', $day, $delivery->reason), OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Sent => $output->writeln(sprintf('%s: reminder sent.', $day)),
        };

        return DeliveryOutcome::Failed === $delivery->outcome ? Command::FAILURE : Command::SUCCESS;
    }
}
