<?php

namespace App\Entity;

use App\Repository\EntryRepository;
use App\Time\Calendar;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An entry has only a date (a day in Poland), stored as midnight of that day. Its status decides whether it is a
 * Plan.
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
    #[Assert\NotNull(message: 'Enter the entry date.')]
    private ?\DateTimeImmutable $occurredAt = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Enter a note.', normalizer: 'trim')]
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
        $this->occurredAt = null === $occurredAt ? null : Calendar::dayInPoland($occurredAt);
    }

    /**
     * The date decides the status only when the entry is added; after that a Plan stays a Plan until someone
     * changes the status.
     */
    public function takeStatusFromDate(Calendar $calendar): void
    {
        $this->status = $this->isDatedInFuture($calendar)
            ? EntryStatus::Planned
            : EntryStatus::Done;
    }

    public function getStatus(): EntryStatus
    {
        return $this->status;
    }

    /**
     * An edit can set any status, including undoing a confirmation; the date stays as the Owner entered it.
     */
    public function setStatus(EntryStatus $status): void
    {
        $this->status = $status;
    }

    /**
     * Only something that has already happened can be done. Validation rejects such a state instead of
     * switching the status: the Owner decides whether to correct the date or keep the plan.
     */
    public function isDoneInFuture(Calendar $calendar): bool
    {
        return EntryStatus::Done === $this->status && $this->isDatedInFuture($calendar);
    }

    private function isDatedInFuture(Calendar $calendar): bool
    {
        return null !== $this->occurredAt && $calendar->isFuture($this->occurredAt);
    }

    public function isPlan(): bool
    {
        return EntryStatus::Planned === $this->status;
    }

    /**
     * Deleting does not change the status, so a deleted Plan still has the planned status.
     */
    public function isOpenPlan(): bool
    {
        return $this->isPlan() && !$this->isDeleted();
    }

    /**
     * The date of a done entry is the day it was done, not the planned day. Changes nothing on an entry that
     * is not a Plan, because the click may come from a stale tab.
     */
    public function markDone(Calendar $calendar): void
    {
        if (!$this->isPlan()) {
            return;
        }
        $this->status = EntryStatus::Done;
        $this->occurredAt = $calendar->today();
    }

    public function cancel(): void
    {
        if (!$this->isPlan()) {
            return;
        }
        $this->status = EntryStatus::Cancelled;
    }

    public function isCancelled(): bool
    {
        return EntryStatus::Cancelled === $this->status;
    }

    public function isOverduePlan(Calendar $calendar): bool
    {
        return $this->isPlan() && null !== $this->occurredAt && $calendar->isOverdue($this->occurredAt);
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

    /**
     * An entry of a deleted batch has no marker of its own.
     */
    public function isDeleted(): bool
    {
        return null !== $this->deletedAt || null !== $this->batch->getDeletedAt();
    }

    public function markDeleted(\DateTimeImmutable $deletedAt): void
    {
        $this->deletedAt = $deletedAt;
    }
}
