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
 * Dane demo do oglądania aplikacji (README: „Dane demo”).
 *
 * Wszystkie daty liczone są względem zegara, więc pulpit zawsze ma plany i aktywność.
 */
#[When(env: 'dev')]
#[When(env: 'test')]
#[AsCommand(
    name: 'app:seed-demo',
    description: 'Wypełnia pustą bazę danymi demo (nastawy z wpisami zrobionymi i Planami).',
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
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Usuń wszystkie istniejące nastawy i wpisy przed wypełnieniem.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $connection = $this->entityManager->getConnection();

        // Bezpośrednio przez DBAL, żeby policzyć i usunąć także miękko usunięte wiersze (filtr ich nie widzi).
        $existing = (int) $connection->fetchOne('SELECT COUNT(*) FROM batch');
        if ($existing > 0) {
            if (!$input->getOption('force')) {
                $errors->writeln(sprintf('Baza nie jest pusta (nastawów: %d). Dane demo wymagają pustej bazy; --force usuwa istniejące dane.', $existing));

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

        $output->writeln('Dodano dane demo.');

        return Command::SUCCESS;
    }

    private function seed(): void
    {
        $this->seedLongJournal();

        $this->addBatch('Wino truskawkowe', BatchType::Wine, -60, "Truskawki z ogródka, drożdże NDA 21.\nFermentacja w miazdze przez tydzień.", [
            [-60, 'nastawiono: 4 kg truskawek, 3 l wody, 500 g cukru'],
            [-53, 'odciśnięto owoce, 3 l soku'],
            [-53, 'dolano wody do 7 l, dodano 400 g cukru'],
            [-30, 'fermentacja zwalnia, Blg 4'],
            [-7, 'zlano znad osadu'],
            [3, 'zlać ponownie, sprawdzić klarowność'],
        ]);
        $this->addBatch('IPA Citra', BatchType::Beer, -14, 'Single hop Citra, 20 l.', [
            [-14, 'zacieranie 66°C, 60 min'],
            [-14, 'gotowanie, chmielenie 20 g na 60 min, 30 g na 10 min'],
            [-14, 'zadano drożdże US-05, Blg 14'],
            [-4, 'Blg 3,5'],
            [1, 'chmielenie na zimno, 50 g Citry'],
            [6, 'butelkowanie, 6 g cukru na litr'],
        ]);
        $this->addBatch('Wino z aronii', BatchType::Wine, null, 'Data rozpoczęcia nieznana: nastaw z kartki bez daty.', [
            [-40, 'Blg 20'],
            [-20, 'Blg 8'],
            [10, 'sprawdzić Blg'],
        ]);
        $this->addBatch('Pusty nastaw', BatchType::Beer, null, null, []);
        $this->addBatch('Cydr na przyszły tydzień', BatchType::Wine, 5, 'Same plany, nastaw jeszcze nie ruszył.', [
            [4, 'kupić 10 kg jabłek'],
            [5, 'wycisnąć sok i nastawić'],
            [12, 'sprawdzić fermentację'],
        ]);
        $this->addBatch(str_repeat('Bardzo długa nazwa nastawu, która nie mieści się w pasku bocznym ', 3).'– koniec', BatchType::Wine, -10, null, [
            [-10, 'nastawiono'],
        ]);
        $this->addBatch('<b>Stout</b> & "Porter" \'imperialny\'', BatchType::Beer, -21, '<script>alert("nie wykonuj")</script> & &amp; <i>kursywa</i>', [
            [-21, '<b>pogrubienie</b> się nie pogrubia & znaki "cudzysłowu" zostają'],
            [2, 'dodać <płatki> dębowe'],
        ]);
        $this->addBatch('Żółć gęślą jaźń 🍷 Miód z kwiatami', BatchType::Wine, -33, 'Zażółć gęślą jaźń. ZAŻÓŁĆ GĘŚLĄ JAŹŃ. 🐝🍯', [
            [-33, 'nastawiono 🍯 miód lipowy 3 kg'],
            [-2, 'piękny kolor 🌸, pachnie kwiatami'],
        ]);
        $this->addBatch('Wpis z dziś i plan na jutro', BatchType::Beer, -3, 'Wpis z dziś to najnowsza aktywność, wpis z jutra to najbliższy plan.', [
            [0, 'wpis z dziś'],
            [1, 'plan na jutro'],
        ]);
        $this->addBatch('Długa notatka', BatchType::Wine, -45, null, [
            [-45, implode("\n", [
                'Nastawienie, wszystko po kolei:',
                '1. 5 l soku z jasnych winogron',
                '2. 400 g rodzynek',
                '3. drożdże HD A54 2 g, uwodnione w 50 ml wody 30°C przez 15 min',
                '4. pożywka TAP 2 g',
                '5. pirosiarczyn potasu 1 g',
                '',
                'Przepis: https://example.com/bardzo/dlugi/adres/przepisu/ktory/nie/ma/spacji/i/moze/rozepchnac/kolumne?param=wartosc&inny=1',
                str_repeat('Bardzo długa linia bez łamania. ', 20),
            ])],
            [-1, 'BezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacji'],
        ]);
        $this->addBatch('Kilka wpisów z tego samego dnia', BatchType::Beer, -8, 'Wpisy z tą samą datą: wyżej ten dodany później.', [
            [-8, 'pierwszy (dodany najwcześniej)'],
            [-8, 'drugi'],
            [-8, 'trzeci (dodany najpóźniej)'],
            [7, 'plan A tego samego dnia'],
            [7, 'plan B tego samego dnia'],
        ]);
        $this->addBatch('Stary nastaw sprzed lat', BatchType::Wine, -1100, 'Leżakuje od lat.', [
            [-1100, 'nastawiono'],
            [-1000, 'zlano do gąsiora'],
            [-400, 'zabutelkowano'],
        ]);
        $this->addBatch('Plan za ponad rok', BatchType::Wine, -200, null, [
            [-200, 'nastawiono'],
            [400, 'otworzyć pierwszą butelkę'],
        ]);
        $this->addBatch('Wpis sprzed daty rozpoczęcia', BatchType::Beer, -5, 'Pierwszy wpis jest wcześniejszy niż data rozpoczęcia.', [
            [-9, 'zakupy: słód, chmiel, drożdże'],
            [-5, 'warzenie'],
        ]);
        $this->addBatch('Nastaw z usuniętymi wpisami', BatchType::Wine, -25, 'Usunięty wpis i usunięty plan nie powinny być nigdzie widoczne.', [
            [-25, 'nastawiono'],
            [-12, 'USUNIĘTY WPIS: nie powinno go być widać', true],
            [1, 'USUNIĘTY PLAN: nie powinno go być w przypomnieniu', true],
        ]);
        $this->addBatch('Rozpoczęty dziś', BatchType::Beer, 0, null, [
            [0, 'wpis z dziś'],
        ]);
        $this->addBatch('Wczoraj, jutro, za 3 dni', BatchType::Wine, -6, 'Sprawdzenie dat względnych.', [
            [-1, 'wczoraj'],
            [1, 'jutro'],
            [3, 'za 3 dni'],
        ]);

        $plainBatches = [
            ['Pszeniczne', BatchType::Beer], ['Wino z wiśni', BatchType::Wine], ['Porter bałtycki', BatchType::Beer],
            ['Wino z czarnego bzu', BatchType::Wine], ['APA', BatchType::Beer], ['Wino z rabarbaru', BatchType::Wine],
            ['Koźlak', BatchType::Beer], ['Miód trójniak', BatchType::Wine], ['Pils', BatchType::Beer],
            ['Wino z jabłek i gruszek', BatchType::Wine], ['Saison', BatchType::Beer], ['Wino z dzikiej róży', BatchType::Wine],
        ];
        foreach ($plainBatches as $i => [$name, $type]) {
            $day = -15 - 7 * $i;
            $this->addBatch($name, $type, $day, null, [[$day, 'nastawiono']]);
        }

        $deleted = $this->addBatch('USUNIĘTY NASTAW: nie powinno go być widać', BatchType::Beer, -10, null, [
            [-10, 'wpis usuniętego nastawu'],
            [1, 'plan usuniętego nastawu'],
        ]);
        $deleted->markDeleted($this->now);
    }

    private function seedLongJournal(): void
    {
        $entries = [
            [-120, 'nastawiono: miód gryczany 2900 g, cukier 1000 g, glukoza 560 g, sok z czarnej porzeczki 2 l, woda do 10 l'],
            [-120, 'zadano drożdże UCLM S325 2,5 g i Spring Arom 3 g'],
            [-116, 'pożywka TAP 2 g'],
            [-112, 'Spring Ferm 2 g'],
            [-90, 'pierwsze zlanie znad osadu'],
            [-60, 'drugie zlanie znad osadu'],
            [-30, 'klaruje się, odstawiono do piwnicy'],
            [-5, 'degustacja: słodki, mocny, porzeczka wyraźna'],
        ];
        $blg = 30.0;
        for ($day = -119; $day <= -2; $day += 3) {
            $blg = max(5.0, $blg - ($day < -90 ? 1.5 : 0.25));
            $entries[] = [$day, sprintf('Blg %s, temp. %d°C', number_format($blg, 1, ',', ''), 18 + (abs($day) % 3))];
        }
        array_push($entries,
            [2, 'trzecie zlanie znad osadu'],
            [9, 'sprawdzić Blg'],
            [16, 'sprawdzić Blg'],
            [30, 'stabilizacja: pirosiarczyn i sorbinian'],
            [45, 'butelkowanie'],
            [90, 'degustacja po 3 miesiącach w butelce'],
        );

        $this->addBatch('Miód pitny z czarną porzeczką', BatchType::Wine, -120, "Dwójniak gryczany z porzeczką, nastaw na 10 l.\nABV (szacunek): ~13–14%, ograniczone przez drożdże.", $entries);
    }

    /**
     * @param ?int                                                       $startDay dzień rozpoczęcia względem dziś (null = bez daty)
     * @param list<array{0: int, 1: string, 2?: bool}>                $entries  [dzień względem dziś, notatka, usunięty?]
     */
    private function addBatch(string $name, BatchType $type, ?int $startDay, ?string $description, array $entries): Batch
    {
        $startDate = null === $startDay ? null : $this->day($startDay);
        $occurredAts = array_map(fn (array $row): \DateTimeImmutable => $this->day($row[0]), $entries);

        // Nastaw dodany przed swoim pierwszym wpisem i datą rozpoczęcia, ale nigdy w przyszłości.
        $batch = new Batch(min([$this->now, ...$occurredAts, ...array_filter([$startDate])]));
        $batch->setName($name);
        $batch->setType($type);
        $batch->setStartDate($startDate);
        $batch->setDescription($description);
        $this->entityManager->persist($batch);

        foreach ($entries as $i => $row) {
            $note = $row[1];
            $occurredAt = $occurredAts[$i];
            // Kolejność dodania = kolejność na liście (rozstrzyga wpisy z tą samą datą).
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
