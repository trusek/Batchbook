<?php

namespace App\Command;

use App\Entity\Batch;
use App\Entity\BatchType;
use App\Entity\Entry;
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
 * Dane demo do oglądania aplikacji (README: „Dane demo”). Tylko dev i test: w prod polecenia nie ma.
 *
 * Wszystkie daty liczone są względem zegara, więc pulpit zawsze ma plany i aktywność.
 * Zestaw: 30 widocznych nastawów, w tym jeden z ponad 50 wpisami, przypadki brzegowe
 * (bez daty rozpoczęcia, bez wpisów, same plany, wpis z chwili wgrania i plan za godzinę, długie i nietypowe teksty,
 * plany jutro i za 3 dni dla przypomnień) oraz usunięty nastaw i usunięte wpisy, których nie powinno być widać.
 */
#[When(env: 'dev')]
#[When(env: 'test')]
#[AsCommand(
    name: 'app:seed-demo',
    description: 'Wypełnia pustą bazę danymi demo (nastawy z wpisami przeszłymi i przyszłymi).',
)]
final class SeedDemoCommand extends Command
{
    private \DateTimeImmutable $now;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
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

        $this->seed();
        $this->entityManager->flush();

        $output->writeln('Dodano dane demo.');

        return Command::SUCCESS;
    }

    private function seed(): void
    {
        $this->seedLongJournal();

        $this->addBatch('Wino truskawkowe', BatchType::Wine, -60, "Truskawki z ogródka, drożdże NDA 21.\nFermentacja w miazdze przez tydzień.", [
            [-60, '18:00', 'nastawiono: 4 kg truskawek, 3 l wody, 500 g cukru'],
            [-53, '19:30', 'odciśnięto owoce, 3 l soku'],
            [-53, '19:45', 'dolano wody do 7 l, dodano 400 g cukru'],
            [-30, '10:00', 'fermentacja zwalnia, Blg 4'],
            [-7, '17:00', 'zlano znad osadu'],
            [3, '18:00', 'zlać ponownie, sprawdzić klarowność'],
        ]);
        $this->addBatch('IPA Citra', BatchType::Beer, -14, 'Single hop Citra, 20 l.', [
            [-14, '09:00', 'zacieranie 66°C, 60 min'],
            [-14, '13:00', 'gotowanie, chmielenie 20 g na 60 min, 30 g na 10 min'],
            [-14, '16:30', 'zadano drożdże US-05, Blg 14'],
            [-4, '20:00', 'Blg 3,5'],
            [1, '09:00', 'chmielenie na zimno, 50 g Citry'],
            [6, '18:00', 'butelkowanie, 6 g cukru na litr'],
        ]);
        $this->addBatch('Wino z aronii', BatchType::Wine, null, 'Data rozpoczęcia nieznana: nastaw z kartki bez daty.', [
            [-40, '12:00', 'Blg 20'],
            [-20, '12:00', 'Blg 8'],
            [10, '12:00', 'sprawdzić Blg'],
        ]);
        $this->addBatch('Pusty nastaw', BatchType::Beer, null, null, []);
        $this->addBatch('Cydr na przyszły tydzień', BatchType::Wine, 5, 'Same plany, nastaw jeszcze nie ruszył.', [
            [4, '19:00', 'kupić 10 kg jabłek'],
            [5, '10:00', 'wycisnąć sok i nastawić'],
            [12, '10:00', 'sprawdzić fermentację'],
        ]);
        $this->addBatch(str_repeat('Bardzo długa nazwa nastawu, która nie mieści się w pasku bocznym ', 3).'– koniec', BatchType::Wine, -10, null, [
            [-10, '12:00', 'nastawiono'],
        ]);
        $this->addBatch('<b>Stout</b> & "Porter" \'imperialny\'', BatchType::Beer, -21, '<script>alert("nie wykonuj")</script> & &amp; <i>kursywa</i>', [
            [-21, '11:00', '<b>pogrubienie</b> się nie pogrubia & znaki "cudzysłowu" zostają'],
            [2, '11:00', 'dodać <płatki> dębowe'],
        ]);
        $this->addBatch('Żółć gęślą jaźń 🍷 Miód z kwiatami', BatchType::Wine, -33, 'Zażółć gęślą jaźń. ZAŻÓŁĆ GĘŚLĄ JAŹŃ. 🐝🍯', [
            [-33, '08:15', 'nastawiono 🍯 miód lipowy 3 kg'],
            [-2, '08:15', 'piękny kolor 🌸, pachnie kwiatami'],
        ]);
        $this->addBatch('Wpis z chwili wgrania danych', BatchType::Beer, -3, 'Wpis z czasem wgrania danych to najnowsza aktywność, wpis godzinę później to najbliższy plan.', [
            [0, null, 'wpis z chwili wgrania danych'],
            [0, '+60', 'plan za godzinę'],
        ]);
        $this->addBatch('Długa notatka', BatchType::Wine, -45, null, [
            [-45, '20:00', implode("\n", [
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
            [-1, '21:00', 'BezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacjiBezSpacji'],
        ]);
        $this->addBatch('Kilka wpisów o tej samej godzinie', BatchType::Beer, -8, 'Wpisy z równym czasem: wyżej ten dodany później.', [
            [-8, '10:00', 'pierwszy (dodany najwcześniej)'],
            [-8, '10:00', 'drugi'],
            [-8, '10:00', 'trzeci (dodany najpóźniej)'],
            [7, '10:00', 'plan A o tej samej godzinie'],
            [7, '10:00', 'plan B o tej samej godzinie'],
        ]);
        $this->addBatch('Stary nastaw sprzed lat', BatchType::Wine, -1100, 'Leżakuje od lat.', [
            [-1100, '15:00', 'nastawiono'],
            [-1000, '15:00', 'zlano do gąsiora'],
            [-400, '15:00', 'zabutelkowano'],
        ]);
        $this->addBatch('Plan za ponad rok', BatchType::Wine, -200, null, [
            [-200, '12:00', 'nastawiono'],
            [400, '12:00', 'otworzyć pierwszą butelkę'],
        ]);
        $this->addBatch('Wpis sprzed daty rozpoczęcia', BatchType::Beer, -5, 'Pierwszy wpis jest wcześniejszy niż data rozpoczęcia.', [
            [-9, '18:00', 'zakupy: słód, chmiel, drożdże'],
            [-5, '09:00', 'warzenie'],
        ]);
        $this->addBatch('Nastaw z usuniętymi wpisami', BatchType::Wine, -25, 'Usunięty wpis i usunięty plan nie powinny być nigdzie widoczne.', [
            [-25, '12:00', 'nastawiono'],
            [-12, '12:00', 'USUNIĘTY WPIS: nie powinno go być widać', true],
            [1, '07:00', 'USUNIĘTY PLAN: nie powinno go być w przypomnieniu', true],
        ]);
        $this->addBatch('Rozpoczęty dziś', BatchType::Beer, 0, null, [
            [0, '00:00', 'wpis o północy'],
        ]);
        $this->addBatch('Granice dnia', BatchType::Wine, -6, 'Wpisy o 00:00 i 23:59: sprawdzenie dat względnych.', [
            [-1, '23:59', 'wczoraj tuż przed północą'],
            [1, '00:00', 'jutro o północy'],
            [3, '23:59', 'za 3 dni tuż przed północą'],
        ]);

        $plainBatches = [
            ['Pszeniczne', BatchType::Beer], ['Wino z wiśni', BatchType::Wine], ['Porter bałtycki', BatchType::Beer],
            ['Wino z czarnego bzu', BatchType::Wine], ['APA', BatchType::Beer], ['Wino z rabarbaru', BatchType::Wine],
            ['Koźlak', BatchType::Beer], ['Miód trójniak', BatchType::Wine], ['Pils', BatchType::Beer],
            ['Wino z jabłek i gruszek', BatchType::Wine], ['Saison', BatchType::Beer], ['Wino z dzikiej róży', BatchType::Wine],
        ];
        foreach ($plainBatches as $i => [$name, $type]) {
            $day = -15 - 7 * $i;
            $this->addBatch($name, $type, $day, null, [[$day, '18:00', 'nastawiono']]);
        }

        $deleted = $this->addBatch('USUNIĘTY NASTAW: nie powinno go być widać', BatchType::Beer, -10, null, [
            [-10, '12:00', 'wpis usuniętego nastawu'],
            [1, '08:00', 'plan usuniętego nastawu'],
        ]);
        $deleted->markDeleted($this->now);
    }

    /**
     * Nastaw z długim dziennikiem: regularne pomiary Blg przez cztery miesiące, kamienie milowe i plany.
     */
    private function seedLongJournal(): void
    {
        $entries = [
            [-120, '18:00', 'nastawiono: miód gryczany 2900 g, cukier 1000 g, glukoza 560 g, sok z czarnej porzeczki 2 l, woda do 10 l'],
            [-120, '18:30', 'zadano drożdże UCLM S325 2,5 g i Spring Arom 3 g'],
            [-116, '08:00', 'pożywka TAP 2 g'],
            [-112, '08:00', 'Spring Ferm 2 g'],
            [-90, '19:00', 'pierwsze zlanie znad osadu'],
            [-60, '19:00', 'drugie zlanie znad osadu'],
            [-30, '19:00', 'klaruje się, odstawiono do piwnicy'],
            [-5, '20:00', 'degustacja: słodki, mocny, porzeczka wyraźna'],
        ];
        $blg = 30.0;
        for ($day = -119; $day <= -2; $day += 3) {
            $blg = max(5.0, $blg - ($day < -90 ? 1.5 : 0.25));
            $entries[] = [$day, '07:30', sprintf('Blg %s, temp. %d°C', number_format($blg, 1, ',', ''), 18 + (abs($day) % 3))];
        }
        array_push($entries,
            [2, '19:00', 'trzecie zlanie znad osadu'],
            [9, '19:00', 'sprawdzić Blg'],
            [16, '19:00', 'sprawdzić Blg'],
            [30, '19:00', 'stabilizacja: pirosiarczyn i sorbinian'],
            [45, '19:00', 'butelkowanie'],
            [90, '19:00', 'degustacja po 3 miesiącach w butelce'],
        );

        $this->addBatch('Miód pitny z czarną porzeczką', BatchType::Wine, -120, "Dwójniak gryczany z porzeczką, nastaw na 10 l.\nABV (szacunek): ~13–14%, ograniczone przez drożdże.", $entries);
    }

    /**
     * @param ?int                                                       $startDay dzień rozpoczęcia względem dziś (null = bez daty)
     * @param list<array{0: int, 1: ?string, 2: string, 3?: bool}> $entries  [dzień względem dziś, godzina HH:MM ('+N' = N minut po teraz, null = teraz), notatka, usunięty?]
     */
    private function addBatch(string $name, BatchType $type, ?int $startDay, ?string $description, array $entries): Batch
    {
        $startDate = null === $startDay ? null : $this->day($startDay)->setTime(0, 0);
        $occurredAts = array_map(fn (array $row): \DateTimeImmutable => match (true) {
            null === $row[1] => $this->now,
            str_starts_with($row[1], '+') => $this->now->modify(sprintf('%s minutes', $row[1])),
            default => $this->day($row[0])->modify($row[1]),
        }, $entries);

        // Nastaw dodany przed swoim pierwszym wpisem i datą rozpoczęcia, ale nigdy w przyszłości.
        $batch = new Batch(min([$this->now, ...$occurredAts, ...array_filter([$startDate])]));
        $batch->setName($name);
        $batch->setType($type);
        $batch->setStartDate($startDate);
        $batch->setDescription($description);
        $this->entityManager->persist($batch);

        foreach ($entries as $i => $row) {
            $note = $row[2];
            $occurredAt = $occurredAts[$i];
            // Kolejność dodania = kolejność na liście (rozstrzyga wpisy o równym czasie).
            $createdAt = min($occurredAt, $this->now)->modify(sprintf('+%d seconds', $i));
            $entry = new Entry($batch, $createdAt);
            $entry->setOccurredAt($occurredAt);
            $entry->setNote($note);
            if ($row[3] ?? false) {
                $entry->markDeleted($this->now);
            }
            $this->entityManager->persist($entry);
        }

        return $batch;
    }

    private function day(int $offset): \DateTimeImmutable
    {
        return $this->now->modify(sprintf('%+d days', $offset));
    }
}
