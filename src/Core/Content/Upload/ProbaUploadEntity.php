<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Upload;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaUploadEntity extends Entity
{
    use EntityIdTrait;

    protected ?string $salesChannelId = null;
    protected ?string $contextToken = null;
    protected ?string $customerId = null;
    protected string $fileName;
    protected int $size;
    protected ?string $mimeType = null;
    protected ?string $sha256 = null;
    protected ?string $type = null;
    protected string $state;
    protected int $chunkSize;
    protected int $chunkCount;
    protected ?array $chunksReceived = null;
    protected ?string $storagePath = null;
    protected ?string $checkOption = null;
    protected ?int $pageCount = null;
    protected ?string $colorSpace = null;
    protected ?array $analysis = null;
    protected ?array $quickCheck = null;
    protected ?string $quickCheckStatus = null;
    protected ?string $artworkFileId = null;
    protected ?\DateTimeInterface $expiresAt = null;

    public function getSalesChannelId(): ?string { return $this->salesChannelId; }
    public function setSalesChannelId(?string $salesChannelId): void { $this->salesChannelId = $salesChannelId; }
    public function getContextToken(): ?string { return $this->contextToken; }
    public function setContextToken(?string $contextToken): void { $this->contextToken = $contextToken; }
    public function getCustomerId(): ?string { return $this->customerId; }
    public function setCustomerId(?string $customerId): void { $this->customerId = $customerId; }
    public function getFileName(): string { return $this->fileName; }
    public function setFileName(string $fileName): void { $this->fileName = $fileName; }
    public function getSize(): int { return $this->size; }
    public function setSize(int $size): void { $this->size = $size; }
    public function getMimeType(): ?string { return $this->mimeType; }
    public function setMimeType(?string $mimeType): void { $this->mimeType = $mimeType; }
    public function getSha256(): ?string { return $this->sha256; }
    public function setSha256(?string $sha256): void { $this->sha256 = $sha256; }
    public function getType(): ?string { return $this->type; }
    public function setType(?string $type): void { $this->type = $type; }
    public function getState(): string { return $this->state; }
    public function setState(string $state): void { $this->state = $state; }
    public function getChunkSize(): int { return $this->chunkSize; }
    public function setChunkSize(int $chunkSize): void { $this->chunkSize = $chunkSize; }
    public function getChunkCount(): int { return $this->chunkCount; }
    public function setChunkCount(int $chunkCount): void { $this->chunkCount = $chunkCount; }
    public function getChunksReceived(): ?array { return $this->chunksReceived; }
    public function setChunksReceived(?array $chunksReceived): void { $this->chunksReceived = $chunksReceived; }
    public function getStoragePath(): ?string { return $this->storagePath; }
    public function setStoragePath(?string $storagePath): void { $this->storagePath = $storagePath; }
    public function getCheckOption(): ?string { return $this->checkOption; }
    public function setCheckOption(?string $checkOption): void { $this->checkOption = $checkOption; }
    public function getPageCount(): ?int { return $this->pageCount; }
    public function setPageCount(?int $pageCount): void { $this->pageCount = $pageCount; }
    public function getColorSpace(): ?string { return $this->colorSpace; }
    public function setColorSpace(?string $colorSpace): void { $this->colorSpace = $colorSpace; }
    public function getAnalysis(): ?array { return $this->analysis; }
    public function setAnalysis(?array $analysis): void { $this->analysis = $analysis; }
    public function getQuickCheck(): ?array { return $this->quickCheck; }
    public function setQuickCheck(?array $quickCheck): void { $this->quickCheck = $quickCheck; }
    public function getQuickCheckStatus(): ?string { return $this->quickCheckStatus; }
    public function setQuickCheckStatus(?string $quickCheckStatus): void { $this->quickCheckStatus = $quickCheckStatus; }
    public function getArtworkFileId(): ?string { return $this->artworkFileId; }
    public function setArtworkFileId(?string $artworkFileId): void { $this->artworkFileId = $artworkFileId; }
    public function getExpiresAt(): ?\DateTimeInterface { return $this->expiresAt; }
    public function setExpiresAt(?\DateTimeInterface $expiresAt): void { $this->expiresAt = $expiresAt; }
}
