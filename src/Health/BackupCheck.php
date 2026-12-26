<?php

namespace App\Health;

use App\Kernel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The state of database backups from the status file that bin/backup-db.sh writes after every run into the
 * application container (on the database volume). The file has `key=value` lines:
 *   result=ok|error, at=YYYY-MM-DDTHH:MM:SS+ZZZZ (time of the run), message=... (the same as in backup.log).
 *
 * The backup works when the last run succeeded and was at most MAX_AGE_HOURS ago: cron makes a backup every day at
 * 3:00 and checks at 7:05, so even one skipped backup (28 h) is reported.
 * An older run or a missing file means the backup cron does not work.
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
            return CheckResult::failing(new TranslatableMessage('No information about backups: the backup script has not written its status yet. Check cron and ~/batchbook/backup.log on the server (README: "Database backups").'));
        }

        $status = $this->read();
        $at = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:sO', $status['at'] ?? '');
        $result = $status['result'] ?? '';
        if (false === $at || !\in_array($result, ['ok', 'error'], true)) {
            return CheckResult::failing(new TranslatableMessage('The backup status file is unreadable. Run the backup by hand (sh batchbook/backup-db.sh) and check ~/batchbook/backup.log.'));
        }

        $when = $at->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->format('d.m.Y H:i');
        $message = $status['message'] ?? '';

        if ('error' === $result) {
            return CheckResult::failing(new TranslatableMessage('The last backup (%when%) failed: %message%', ['%when%' => $when, '%message%' => $message]));
        }

        if ($now->getTimestamp() - $at->getTimestamp() > self::MAX_AGE_HOURS * 3600) {
            return CheckResult::failing(new TranslatableMessage('The last backup was on %when%, more than a day ago: the backup cron does not work. Check crontab -l and ~/batchbook/backup.log on the server.', ['%when%' => $when]));
        }

        return CheckResult::working(new TranslatableMessage('Last backup %when%: %message%', ['%when%' => $when, '%message%' => $message]));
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
