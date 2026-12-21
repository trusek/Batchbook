<?php

namespace App\Entity;

use App\Kernel;
use App\Repository\EntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Wpis ma samą datę (dzień w strefie Europe/Warsaw), zapisaną jako północ tego dnia.
 */
#[ORM\Entity(repositoryClass: EntryRepository::class)]
class Entry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Batch $batch;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\NotNull(message: 'Podaj datę wpisu.')]
    private ?\DateTimeImmutable $occurredAt = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Wpisz notatkę.', normalizer: 'trim')]
    private ?string $note = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function __construct(Batch $batch, \DateTimeImmutable $createdAt)
    {
        $this->batch = $batch;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBatch(): Batch
    {
        return $this->batch;
    }

    public function getOccurredAt(): ?\DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function setOccurredAt(?\DateTimeImmutable $occurredAt): void
    {
        $this->occurredAt = $occurredAt?->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->setTime(0, 0);
    }

    /**
     * Wpis przyszły to plan; wpis z dzisiejszą datą należy już do dziennika.
     * Ten sam warunek stosuje EntryRepository::whereFuture() w zapytaniach.
     */
    public function isFutureAt(\DateTimeImmutable $now): bool
    {
        return null !== $this->occurredAt && $this->occurredAt >= self::firstFutureDay($now);
    }

    /**
     * Dzień liczy się w strefie aplikacji, nawet gdy zegar podaje czas w innej.
     */
    public static function firstFutureDay(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->modify('tomorrow');
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function markDeleted(\DateTimeImmutable $deletedAt): void
    {
        $this->deletedAt = $deletedAt;
    }
}
