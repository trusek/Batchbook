<?php

namespace App\Command;

use App\Entity\Batch;
use App\Entity\BatchType;
use App\Entity\Entry;
use App\Time\Calendar;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * Demo data for looking at the application (README: "Demo data").
 *
 * All dates are relative to the clock, so the dashboard always has plans and activity.
 */
#[When(env: 'dev')]
#[When(env: 'test')]
#[AsCommand(
    name: 'app:seed-demo',
    description: 'Fills an empty database with demo data (batches with done entries and Plans).',
)]
final class SeedDemoCommand extends Command
{
    private \DateTimeImmutable $now;

    private \DateTimeImmutable $today;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly Calendar $calendar,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Delete all existing batches and entries before filling.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $connection = $this->entityManager->getConnection();

        // Directly through DBAL, to count and delete soft-deleted rows too (the filter does not see them).
        $existing = (int) $connection->fetchOne('SELECT COUNT(*) FROM batch');
        if ($existing > 0) {
            if (!$input->getOption('force')) {
                $errors->writeln(sprintf('The database is not empty (batches: %d). Demo data needs an empty database; --force deletes the existing data.', $existing));

                return Command::FAILURE;
            }
            $connection->executeStatement('DELETE FROM entry');
            $connection->executeStatement('DELETE FROM batch');
        }

        $now = $this->clock->now();
        $this->now = $now->setTime((int) $now->format('H'), (int) $now->format('i'));
        $this->today = $this->calendar->today();

        $this->seed();
        $this->entityManager->flush();

        $output->writeln('Demo data added.');

        return Command::SUCCESS;
    }

    private function seed(): void
    {
        $this->seedLongJournal();

        $this->addBatch('Strawberry wine', BatchType::Wine, -60, "Strawberries from the garden, NDA 21 yeast.\nFermented on the pulp for a week.", [
            [-60, 'started: 4 kg strawberries, 3 l water, 500 g sugar'],
            [-53, 'pressed the fruit, 3 l of juice'],
            [-53, 'topped up with water to 7 l, added 400 g sugar'],
            [-30, 'fermentation is slowing down, Blg 4'],
            [-7, 'racked off the lees'],
            [3, 'rack again, check clarity'],
        ]);
        $this->addBatch('IPA Citra', BatchType::Beer, -14, 'Single hop Citra, 20 l.', [
            [-14, 'mash at 66°C, 60 min'],
            [-14, 'boil, hops 20 g at 60 min, 30 g at 10 min'],
            [-14, 'pitched US-05 yeast, Blg 14'],
            [-4, 'Blg 3.5'],
            [1, 'dry hopping, 50 g Citra'],
            [6, 'bottling, 6 g sugar per litre'],
        ]);
        $this->addBatch('Chokeberry wine', BatchType::Wine, null, 'Start date unknown: a batch from a note without a date.', [
            [-40, 'Blg 20'],
            [-20, 'Blg 8'],
            [10, 'check Blg'],
        ]);
        $this->addBatch('Empty batch', BatchType::Beer, null, null, []);
        $this->addBatch('Cider for next week', BatchType::Wine, 5, 'Plans only, the batch has not started yet.', [
            [4, 'buy 10 kg of apples'],
            [5, 'press the juice and start the batch'],
            [12, 'check fermentation'],
        ]);
        $this->addBatch(str_repeat('A very long batch name that does not fit in the sidebar ', 3).'– end', BatchType::Wine, -10, null, [
            [-10, 'started'],
        ]);
        $this->addBatch('<b>Stout</b> & "Porter" \'imperial\'', BatchType::Beer, -21, '<script>alert("do not run")</script> & &amp; <i>italics</i>', [
            [-21, '<b>bold</b> is not bold & "quote" marks stay'],
            [2, 'add oak <chips>'],
        ]);
        $this->addBatch('Żółć gęślą jaźń 🍷 Mead with flowers', BatchType::Wine, -33, 'Zażółć gęślą jaźń. ZAŻÓŁĆ GĘŚLĄ JAŹŃ. 🐝🍯', [
            [-33, 'started 🍯 linden honey 3 kg'],
            [-2, 'beautiful colour 🌸, smells of flowers'],
        ]);
        $this->addBatch('Entry today and plan for tomorrow', BatchType::Beer, -3, 'Today\'s entry is the latest activity, tomorrow\'s is the next plan.', [
            [0, 'entry from today'],
            [1, 'plan for tomorrow'],
        ]);
        $this->addBatch('Long note', BatchType::Wine, -45, null, [
            [-45, implode("\n", [
                'Starting the batch, step by step:',
                '1. 5 l of white grape juice',
                '2. 400 g raisins',
                '3. HD A54 yeast 2 g, rehydrated in 50 ml of water at 30°C for 15 min',
                '4. TAP nutrient 2 g',
                '5. potassium metabisulphite 1 g',
                '',
                'Recipe: https://example.com/very/long/recipe/address/that/has/no/spaces/and/may/stretch/the/column/too/wide?param=value&other=1',
                str_repeat('A very long line without breaks. ', 20),
            ])],
            [-1, 'NoSpacesNoSpacesNoSpacesNoSpacesNoSpacesNoSpacesNoSpacesNoSpacesNoSpacesNoSpacesNoSpaces'],
        ]);
        $this->addBatch('Several entries from the same day', BatchType::Beer, -8, 'Entries with the same date: the one added later comes first.', [
            [-8, 'first (added earliest)'],
            [-8, 'second'],
            [-8, 'third (added latest)'],
            [7, 'plan A on the same day'],
            [7, 'plan B on the same day'],
        ]);
        $this->addBatch('Old batch from years ago', BatchType::Wine, -1100, 'Ageing for years.', [
            [-1100, 'started'],
            [-1000, 'racked into a demijohn'],
            [-400, 'bottled'],
        ]);
        $this->addBatch('Plan over a year away', BatchType::Wine, -200, null, [
            [-200, 'started'],
            [400, 'open the first bottle'],
        ]);
        $this->addBatch('Entry before the start date', BatchType::Beer, -5, 'The first entry is earlier than the start date.', [
            [-9, 'shopping: malt, hops, yeast'],
            [-5, 'brewing'],
        ]);
        $this->addBatch('Batch with deleted entries', BatchType::Wine, -25, 'The deleted entry and the deleted plan should not be visible anywhere.', [
            [-25, 'started'],
            [-12, 'DELETED ENTRY: should not be visible', true],
            [1, 'DELETED PLAN: should not be in the reminder', true],
        ]);
        $this->addBatch('Started today', BatchType::Beer, 0, null, [
            [0, 'entry from today'],
        ]);
        $this->addBatch('Yesterday, tomorrow, in 3 days', BatchType::Wine, -6, 'Checks relative dates.', [
            [-1, 'yesterday'],
            [1, 'tomorrow'],
            [3, 'in 3 days'],
        ]);

        $plainBatches = [
            ['Wheat beer', BatchType::Beer], ['Cherry wine', BatchType::Wine], ['Baltic porter', BatchType::Beer],
            ['Elderberry wine', BatchType::Wine], ['APA', BatchType::Beer], ['Rhubarb wine', BatchType::Wine],
            ['Bock', BatchType::Beer], ['Trójniak mead', BatchType::Wine], ['Pils', BatchType::Beer],
            ['Apple and pear wine', BatchType::Wine], ['Saison', BatchType::Beer], ['Rosehip wine', BatchType::Wine],
        ];
        foreach ($plainBatches as $i => [$name, $type]) {
            $day = -15 - 7 * $i;
            $this->addBatch($name, $type, $day, null, [[$day, 'started']]);
        }

        $deleted = $this->addBatch('DELETED BATCH: should not be visible', BatchType::Beer, -10, null, [
            [-10, 'entry of a deleted batch'],
            [1, 'plan of a deleted batch'],
        ]);
        $deleted->markDeleted($this->now);
    }

    private function seedLongJournal(): void
    {
        $entries = [
            [-120, 'started: buckwheat honey 2900 g, sugar 1000 g, glucose 560 g, blackcurrant juice 2 l, water to 10 l'],
            [-120, 'pitched UCLM S325 yeast 2.5 g and Spring Arom 3 g'],
            [-116, 'TAP nutrient 2 g'],
            [-112, 'Spring Ferm 2 g'],
            [-90, 'first racking off the lees'],
            [-60, 'second racking off the lees'],
            [-30, 'clearing, moved to the cellar'],
            [-5, 'tasting: sweet, strong, distinct blackcurrant'],
        ];
        $blg = 30.0;
        for ($day = -119; $day <= -2; $day += 3) {
            $blg = max(5.0, $blg - ($day < -90 ? 1.5 : 0.25));
            $entries[] = [$day, sprintf('Blg %s, temp. %d°C', number_format($blg, 1, '.', ''), 18 + (abs($day) % 3))];
        }
        array_push($entries,
            [2, 'third racking off the lees'],
            [9, 'check Blg'],
            [16, 'check Blg'],
            [30, 'stabilising: metabisulphite and sorbate'],
            [45, 'bottling'],
            [90, 'tasting after 3 months in the bottle'],
        );

        $this->addBatch('Blackcurrant mead', BatchType::Wine, -120, "Buckwheat dwójniak with blackcurrant, a 10 l batch.\nABV (estimate): ~13–14%, limited by the yeast.", $entries);
    }

    /**
     * @param ?int                                                       $startDay start day relative to today (null = no date)
     * @param list<array{0: int, 1: string, 2?: bool}>                $entries  [day relative to today, note, deleted?]
     */
    private function addBatch(string $name, BatchType $type, ?int $startDay, ?string $description, array $entries): Batch
    {
        $startDate = null === $startDay ? null : $this->day($startDay);
        $occurredAts = array_map(fn (array $row): \DateTimeImmutable => $this->day($row[0]), $entries);

        // The batch was added before its first entry and start date, but never in the future.
        $batch = new Batch(min([$this->now, ...$occurredAts, ...array_filter([$startDate])]));
        $batch->setName($name);
        $batch->setType($type);
        $batch->setStartDate($startDate);
        $batch->setDescription($description);
        $this->entityManager->persist($batch);

        foreach ($entries as $i => $row) {
            $note = $row[1];
            $occurredAt = $occurredAts[$i];
            // The order of adding = the order in the list (it decides between entries with the same
            // date).
            $createdAt = min($occurredAt, $this->now)->modify(sprintf('+%d seconds', $i));
            $entry = new Entry($batch, $createdAt);
            $entry->setOccurredAt($occurredAt);
            $entry->takeStatusFromDate($this->calendar);
            $entry->setNote($note);
            if ($row[2] ?? false) {
                $entry->markDeleted($this->now);
            }
            $this->entityManager->persist($entry);
        }

        return $batch;
    }

    private function day(int $offset): \DateTimeImmutable
    {
        return $this->today->modify(sprintf('%+d days', $offset));
    }
}
