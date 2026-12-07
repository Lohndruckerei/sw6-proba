<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Handover;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaHandoverEntity extends Entity
{
    use EntityIdTrait;

    protected string $artworkId;
    protected string $artworkFileId;
    protected string $target;
    protected ?string $supplierId = null;
    protected ?string $supplierName = null;
    protected ?string $targetSource = null;
    protected ?string $interfaceId = null;
    protected string $channel;
    protected ?array $files = null;
    protected ?string $fileMode = null;
    protected ?array $jobSheet = null;
    protected ?string $linkTokenHash = null;
    protected ?string $linkToken = null;
    protected ?\DateTimeInterface $linkExpiresAt = null;
    protected string $status;
    protected ?array $result = null;
    protected ?\DateTimeInterface $sentAt = null;
    protected ?\DateTimeInterface $downloadedAt = null;
    protected int $downloadCount = 0;
    protected ?\DateTimeInterface $supersededAt = null;
    protected ?string $supersededById = null;
    protected ?string $userId = null;
    protected ?ProbaArtworkEntity $artwork = null;

    public function getArtworkId(): string { return $this->artworkId; }
    public function getArtworkFileId(): string { return $this->artworkFileId; }
    public function getTarget(): string { return $this->target; }
    public function getSupplierId(): ?string { return $this->supplierId; }
    public function getSupplierName(): ?string { return $this->supplierName; }
    public function getTargetSource(): ?string { return $this->targetSource; }
    public function getInterfaceId(): ?string { return $this->interfaceId; }
    public function getChannel(): string { return $this->channel; }
    /** @return list<array<string, mixed>>|null */
    public function getFiles(): ?array { return $this->files; }
    /** @return array<string, mixed>|null */
    public function getJobSheet(): ?array { return $this->jobSheet; }
    public function getLinkTokenHash(): ?string { return $this->linkTokenHash; }
    public function getLinkToken(): ?string { return $this->linkToken; }
    public function getLinkExpiresAt(): ?\DateTimeInterface { return $this->linkExpiresAt; }
    public function getStatus(): string { return $this->status; }
    /** @return array<string, mixed>|null */
    public function getResult(): ?array { return $this->result; }
    public function getSentAt(): ?\DateTimeInterface { return $this->sentAt; }
    public function getDownloadedAt(): ?\DateTimeInterface { return $this->downloadedAt; }
    public function getDownloadCount(): int { return $this->downloadCount; }
    public function getSupersededAt(): ?\DateTimeInterface { return $this->supersededAt; }
    public function getSupersededById(): ?string { return $this->supersededById; }
    public function getUserId(): ?string { return $this->userId; }
    public function getArtwork(): ?ProbaArtworkEntity { return $this->artwork; }
    public function getFileMode(): ?string { return $this->fileMode; }
    public function setFileMode(?string $fileMode): void { $this->fileMode = $fileMode; }
}
