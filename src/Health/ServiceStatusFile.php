<?php

namespace App\Health;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The service status file (JSON, next to the database file): the last result of every service.
 * Deliberately outside the database: the daily check would change the database, and the backup script
 * (bin/backup-db.sh) saves a new copy only when the database has changed.
 */
final class ServiceStatusFile
{
    public function __construct(
        #[Autowire(param: 'app.service_status_file')]
        private readonly string $path,
    ) {
    }

    /**
     * Through a temporary file, so a reader does not come across half a file.
     *
     * @param list<ServiceStatus> $statuses
     */
    public function save(array $statuses): void
    {
        $data = [];
        foreach ($statuses as $status) {
            $data[$status->service->value] = [
                'working' => $status->working,
                'details' => array_map(static fn (TranslatableMessage $detail): array => [
                    'message' => $detail->getMessage(),
                    'parameters' => $detail->getParameters(),
                ], $status->details),
                'checkedAt' => $status->checkedAt->format(\DATE_ATOM),
            ];
        }

        $tmp = $this->path.'.tmp';
        if (false === file_put_contents($tmp, json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)) || !rename($tmp, $this->path)) {
            throw new \RuntimeException(sprintf('Cannot save service status to %s.', $this->path));
        }
    }

    /**
     * A missing or damaged file means "not checked yet".
     *
     * @return list<ServiceStatus>
     */
    public function load(): array
    {
        $content = is_file($this->path) ? file_get_contents($this->path) : false;
        if (false === $content) {
            return [];
        }
        try {
            $data = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!\is_array($data)) {
            return [];
        }

        $statuses = [];
        foreach (Service::cases() as $service) {
            $row = $data[$service->value] ?? null;
            if (!\is_array($row) || !\is_bool($row['working'] ?? null) || !\is_array($row['details'] ?? null) || !\is_string($row['checkedAt'] ?? null)) {
                continue;
            }
            $checkedAt = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $row['checkedAt']);
            if (false === $checkedAt) {
                continue;
            }
            $statuses[] = new ServiceStatus($service, $row['working'], array_map(self::detail(...), array_values($row['details'])), $checkedAt);
        }

        return $statuses;
    }

    /**
     * @param array{message: string, parameters: array<string, int|string>} $detail
     */
    private static function detail(array $detail): TranslatableMessage
    {
        return new TranslatableMessage($detail['message'], $detail['parameters']);
    }
}
