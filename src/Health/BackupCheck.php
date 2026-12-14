<?php

namespace App\Health;

use App\Kernel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stan kopii zapasowych bazy z pliku stanu, który bin/backup-db.sh zapisuje po każdym przebiegu
 * do kontenera aplikacji (na wolumen bazy). Plik ma linie `klucz=wartość`:
 *   result=ok|error, at=RRRR-MM-DDTGG:MM:SS+ZZZZ (czas przebiegu), message=… (to samo co w backup.log).
 *
 * Kopia działa, gdy ostatni przebieg się udał i był najwyżej MAX_AGE_HOURS temu: cron robi kopię co dobę o 3:00,
 * a sprawdza o 7:05, więc już jedna pominięta kopia (28 h) jest zgłaszana.
 * Starszy przebieg albo brak pliku znaczy, że cron kopii nie działa.
 */
final class BackupCheck implements ServiceCheck
{
    public const MAX_AGE_HOURS = 26;

    public function __construct(
        #[Autowire(param: 'app.backup_status_file')]
        private readonly string $statusFile,
    ) {
    }

    public function check(\DateTimeImmutable $now): CheckResult
    {
        if (!is_file($this->statusFile)) {
            return CheckResult::failing('Brak informacji o kopiach: skrypt kopii jeszcze nie zapisał stanu. Sprawdź crona i ~/batchbook/backup.log na serwerze (README: „Kopie zapasowe bazy”).');
        }

        $status = $this->read();
        $at = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:sO', $status['at'] ?? '');
        $result = $status['result'] ?? '';
        if (false === $at || !\in_array($result, ['ok', 'error'], true)) {
            return CheckResult::failing('Plik stanu kopii jest nieczytelny. Uruchom kopię ręcznie (sh batchbook/backup-db.sh) i sprawdź ~/batchbook/backup.log.');
        }

        $when = $at->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('d.m.Y H:i');
        $message = $status['message'] ?? '';

        if ('error' === $result) {
            return CheckResult::failing(sprintf('Ostatnia kopia (%s) nieudana: %s', $when, $message));
        }

        if ($now->getTimestamp() - $at->getTimestamp() > self::MAX_AGE_HOURS * 3600) {
            return CheckResult::failing(sprintf('Ostatnia kopia była %s, ponad dobę temu: cron kopii nie działa. Sprawdź crontab -l i ~/batchbook/backup.log na serwerze.', $when));
        }

        return CheckResult::working(sprintf('Ostatnia kopia %s: %s', $when, $message));
    }

    /**
     * @return array<string, string>
     */
    private function read(): array
    {
        $status = [];
        foreach (file($this->statusFile, \FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $parts = explode('=', $line, 2);
            if (2 === \count($parts)) {
                $status[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $status;
    }
}
