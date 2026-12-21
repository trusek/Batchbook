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

    #[ORM\Column(enumType: EntryStatus::class)]
    private EntryStatus $status = EntryStatus::Done;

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
     * Data rozstrzyga o statusie tylko przy dodaniu; potem Plan zostaje Planem, aż ktoś zmieni status.
     */
    public function takeStatusFromDate(\DateTimeImmutable $now): void
    {
        $this->status = null !== $this->occurredAt && $this->occurredAt > self::today($now)
            ? EntryStatus::Planned
            : EntryStatus::Done;
    }

    public function isPlan(): bool
    {
        return EntryStatus::Planned === $this->status;
    }

    public function isOverduePlanAt(\DateTimeImmutable $now): bool
    {
        return $this->isPlan() && null !== $this->occurredAt && self::isOverdue($this->occurredAt, $now);
    }

    /**
     * Plan na dziś nie jest jeszcze zaległy: staje się nim dopiero od następnego dnia w Polsce.
     */
    public static function isOverdue(\DateTimeImmutable $planDate, \DateTimeImmutable $now): bool
    {
        return $planDate < self::today($now);
    }

    /**
     * Dzień liczy się w strefie aplikacji, nawet gdy zegar podaje czas w innej.
     */
    private static function today(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->setTime(0, 0);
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
