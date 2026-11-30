<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Approval;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaApprovalEntity extends Entity
{
    use EntityIdTrait;

    protected string $artworkId;
    protected string $artworkFileId;
    protected ?string $messageId = null;
    protected string $tokenHash;
    protected ?string $linkToken = null;
    protected \DateTimeInterface $expiresAt;
    protected int $reminderCount = 0;
    protected ?\DateTimeInterface $lastReminderAt = null;
    protected ?\DateTimeInterface $remindersStoppedAt = null;
    protected ?\DateTimeInterface $expiredNotifiedAt = null;
    protected ?string $result = null;
    protected ?\DateTimeInterface $decidedAt = null;
    protected ?\DateTimeInterface $supersededAt = null;
    protected ?string $approvalText = null;
    protected ?string $approvalTextHash = null;
    protected ?string $name = null;
    protected ?string $comment = null;
    protected ?string $ipAddress = null;
    protected ?string $newFileId = null;
    protected ?string $customerId = null;
    protected ?string $userId = null;
    protected ?ProbaArtworkEntity $artwork = null;

    public function getArtworkId(): string { return $this->artworkId; }
    public function getArtworkFileId(): string { return $this->artworkFileId; }
    public function getMessageId(): ?string { return $this->messageId; }
    public function getTokenHash(): string { return $this->tokenHash; }
    public function getExpiresAt(): \DateTimeInterface { return $this->expiresAt; }
    public function getLinkToken(): ?string { return $this->linkToken; }
    public function getReminderCount(): int { return $this->reminderCount; }
    public function getLastReminderAt(): ?\DateTimeInterface { return $this->lastReminderAt; }
    public function getRemindersStoppedAt(): ?\DateTimeInterface { return $this->remindersStoppedAt; }
    public function getExpiredNotifiedAt(): ?\DateTimeInterface { return $this->expiredNotifiedAt; }
    public function getResult(): ?string { return $this->result; }
    public function getDecidedAt(): ?\DateTimeInterface { return $this->decidedAt; }
    public function getSupersededAt(): ?\DateTimeInterface { return $this->supersededAt; }
    public function getApprovalText(): ?string { return $this->approvalText; }
    public function getApprovalTextHash(): ?string { return $this->approvalTextHash; }
    public function getName(): ?string { return $this->name; }
    public function getComment(): ?string { return $this->comment; }
    public function getIpAddress(): ?string { return $this->ipAddress; }
    public function getNewFileId(): ?string { return $this->newFileId; }
    public function getCustomerId(): ?string { return $this->customerId; }
    public function getUserId(): ?string { return $this->userId; }
    public function getArtwork(): ?ProbaArtworkEntity { return $this->artwork; }
}
