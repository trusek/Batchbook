<?php

namespace App\Command;

use App\Discord\DeliveryOutcome;
use App\Discord\DiscordChannel;
use App\Discord\MessageKind;
use App\Kernel;
use App\Reminder\Reminder;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Przypomnienie na Discorda (GLOSSARY). Uruchamia je raz dziennie cron na serwerze (README: „Przypomnienia”),
 * z wyjściem dopisywanym do ~/batchbook/reminders.log, dlatego każdy komunikat zaczyna się od dnia.
 */
#[AsCommand(
    name: 'app:reminders:send',
    description: 'Wysyła na Discorda przypomnienie o wpisach przyszłych za 3 dni i jutro.',
)]
final class SendRemindersCommand extends Command
{
    public function __construct(
        private readonly Reminder $reminder,
        private readonly DiscordChannel $discord,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'Licz tak, jakby dziś był ten dzień (RRRR-MM-DD); domyślnie dziś.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Wypisz treść przypomnienia zamiast ją wysyłać.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        $date = $input->getOption('date');
        $today = \is_string($date) ? self::parseDate($date) : $this->clock->now();
        if (null === $today) {
            $errors->writeln(sprintf('Nieprawidłowa data „%s”, podaj RRRR-MM-DD.', $date));

            return Command::INVALID;
        }
        $day = $today->format('Y-m-d');

        $delivery = $this->discord->deliver(MessageKind::Reminder, $this->reminder->compose($today), (bool) $input->getOption('dry-run'));

        match ($delivery->outcome) {
            DeliveryOutcome::NothingToSend => $output->writeln(sprintf('%s: brak wpisów do przypomnienia.', $day)),
            DeliveryOutcome::DryRun => $output->writeln((string) $delivery->content, OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Disabled => $output->writeln(sprintf('%s: przypomnienia wyłączone (pusty DISCORD_WEBHOOK_URL).', $day)),
            DeliveryOutcome::Failed => $errors->writeln(sprintf('%s: nie wysłano przypomnienia. %s', $day, $delivery->reason), OutputInterface::OUTPUT_RAW),
            DeliveryOutcome::Sent => $output->writeln(sprintf('%s: wysłano przypomnienie.', $day)),
        };

        return DeliveryOutcome::Failed === $delivery->outcome ? Command::FAILURE : Command::SUCCESS;
    }

    private static function parseDate(string $date): ?\DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(Kernel::TIMEZONE));

        return false !== $parsed && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }
}
