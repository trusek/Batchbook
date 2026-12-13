<?php

namespace App\Health;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Plik stanu usług (JSON, obok pliku bazy): ostatni wynik każdej usługi.
 * Celowo poza bazą: codzienne sprawdzenie zmieniałoby bazę, a skrypt kopii (bin/backup-db.sh) zapisuje
 * nową kopię tylko wtedy, gdy baza się zmieniła.
 */
final class ServiceStatusFile
{
    public function __construct(
        #[Autowire(param: 'app.service_status_file')]
        private readonly string $path,
    ) {
    }

    /**
     * Zapisuje wyniki w miejsce poprzednich (przez plik tymczasowy, żeby czytający nie trafił na połowę pliku).
     *
     * @param list<ServiceStatus> $statuses
     */
    public function save(array $statuses): void
    {
        $data = [];
        foreach ($statuses as $status) {
            $data[$status->service->value] = [
                'working' => $status->working,
                'detail' => $status->detail,
                'checkedAt' => $status->checkedAt->format(\DATE_ATOM),
            ];
        }

        $tmp = $this->path.'.tmp';
        if (false === file_put_contents($tmp, json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)) || !rename($tmp, $this->path)) {
            throw new \RuntimeException(sprintf('Nie można zapisać stanu usług do %s.', $this->path));
        }
    }

    /**
     * Zapisane wyniki w kolejności Service::cases(); usługi niesprawdzone (albo z nieczytelnym wpisem) są pominięte,
     * a brak lub uszkodzenie pliku znaczy „jeszcze nie sprawdzano”.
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
            if (!\is_array($row) || !\is_bool($row['working'] ?? null) || !\is_string($row['detail'] ?? null) || !\is_string($row['checkedAt'] ?? null)) {
                continue;
            }
            $checkedAt = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $row['checkedAt']);
            if (false === $checkedAt) {
                continue;
            }
            $statuses[] = new ServiceStatus($service, $row['working'], $row['detail'], $checkedAt);
        }

        return $statuses;
    }
}
