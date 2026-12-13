<?php

namespace App\Command;

use App\Entity\ServiceStatus;
use App\Health\HealthMessage;
use App\Health\ServiceHealth;
use App\Reminder\DiscordWebhook;
use App\Reminder\MessageNotSent;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Stan usług (GLOSSARY): sprawdza usługi, zapisuje wynik (kropka w pasku bocznym) i wysyła wiadomość na Discorda,
 * gdy któraś nie działa. Uruchamia je raz dziennie cron na serwerze (README: „Stan usług”), z wyjściem
 * dopisywanym do ~/batchbook/health.log, dlatego każdy komunikat zaczyna się od dnia.
 */
#[AsCommand(
    name: 'app:health:check',
    description: 'Sprawdza kopie zapasowe, token GitHuba i webhook Discorda; o problemach pisze na Discorda.',
)]
final class CheckHealthCommand extends Command
{
    public function __construct(
        private readonly ServiceHealth $health,
        private readonly HealthMessage $message,
        private readonly DiscordWebhook $discord,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Wypisz treść wiadomości zamiast ją wysyłać (wynik i tak jest zapisany).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $now = $this->clock->now();
        $day = $now->format('Y-m-d');

        $statuses = $this->health->check($now);
        $message = $this->message->compose($statuses);
        if (null === $message) {
            $output->writeln(sprintf('%s: wszystkie usługi działają.', $day));

            return Command::SUCCESS;
        }

        if ($input->getOption('dry-run')) {
            $output->writeln($message, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        $failing = implode(', ', array_map(
            static fn (ServiceStatus $s): string => $s->getService()->label(),
            ServiceStatus::failing($statuses),
        ));

        if (!$this->discord->isConfigured()) {
            $output->writeln(sprintf('%s: nie działa: %s. Wiadomość wyłączona (pusty DISCORD_WEBHOOK_URL).', $day, $failing));

            return Command::SUCCESS;
        }

        try {
            $this->discord->send($message);
        } catch (MessageNotSent $e) {
            $errors->writeln(sprintf('%s: nie działa: %s. Nie wysłano wiadomości. %s', $day, $failing, $e->getMessage()), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        $output->writeln(sprintf('%s: nie działa: %s. Wysłano wiadomość.', $day, $failing));

        return Command::SUCCESS;
    }
}
