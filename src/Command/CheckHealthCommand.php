<?php

namespace App\Command;

use App\Discord\DeliveryOutcome;
use App\Discord\DiscordChannel;
use App\Health\ServiceHealth;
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
        private readonly DiscordChannel $discord,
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

        $summary = $this->health->check($now);
        $delivery = $this->discord->deliver($summary->message($this->discord->link('health')), (bool) $input->getOption('dry-run'));
        $failing = $summary->failingLabels();

        match ($delivery->outcome) {
            DeliveryOutcome::NothingToSend => $output->writeln(sprintf('%s: wszystkie usługi działają.', $day)),
            DeliveryOutcome::DryRun => $output->writeln((string) $delivery->content, OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Disabled => $output->writeln(sprintf('%s: nie działa: %s. Wiadomość wyłączona (pusty DISCORD_WEBHOOK_URL).', $day, $failing)),
            DeliveryOutcome::Failed => $errors->writeln(sprintf('%s: nie działa: %s. Nie wysłano wiadomości. %s', $day, $failing, $delivery->reason), OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Sent => $output->writeln(sprintf('%s: nie działa: %s. Wysłano wiadomość.', $day, $failing)),
        };

        return DeliveryOutcome::Failed === $delivery->outcome ? Command::FAILURE : Command::SUCCESS;
    }
}
