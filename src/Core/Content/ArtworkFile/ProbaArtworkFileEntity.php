<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\ArtworkFile;

use Lohndruckerei\Proba\Core\Content\Acknowledgement\ProbaAcknowledgementCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\CheckItem\ProbaCheckItemCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaArtworkFileEntity extends Entity
{
    use EntityIdTrait;

    protected string $artworkId;
    protected int $versionNumber;
    protected string $status;
    protected string $source;
    protected ?string $uploadId = null;
    protected ?string $customerId = null;
    protected ?string $userId = null;
    protected string $fileName;
    protected int $size;
    protected ?string $mimeType = null;
    protected ?string $sha256 = null;
    protected ?string $type = null;
    protected ?string $storagePath = null;
    protected ?int $pageCount = null;
    protected ?string $colorSpace = null;
    protected ?array $analysis = null;
    protected ?array $quickCheck = null;
    protected ?string $quickCheckStatus = null;
    protected ?array $report = null;
    protected ?array $distribution = null;
    protected ?array $answers = null;
    protected ?string $note = null;
    protected ?\DateTimeInterface $supersededAt = null;

    /** @var list<array<string, mixed>>|null */
    protected ?array $parts = null;
    protected ?\DateTimeInterface $checkedAt = null;
    protected ?\DateTimeInterface $approvedAt = null;
    protected ?string $approvedBy = null;
    protected ?\DateTimeInterface $handedOverAt = null;
    protected ?ProbaArtworkEntity $artwork = null;
    protected ?ProbaCheckItemCollection $checkItems = null;
    protected ?ProbaAcknowledgementCollection $acknowledgements = null;

    public function getArtworkId(): string { return $this->artworkId; }
    public function setArtworkId(string $artworkId): void { $this->artworkId = $artworkId; }
    public function getVersionNumber(): int { return $this->versionNumber; }
    public function setVersionNumber(int $versionNumber): void { $this->versionNumber = $versionNumber; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function getSource(): string { return $this->source; }
    public function setSource(string $source): void { $this->source = $source; }
    public function getUploadId(): ?string { return $this->uploadId; }
    public function setUploadId(?string $uploadId): void { $this->uploadId = $uploadId; }
    public function getCustomerId(): ?string { return $this->customerId; }
    public function setCustomerId(?string $customerId): void { $this->customerId = $customerId; }
    public function getUserId(): ?string { return $this->userId; }
    public function setUserId(?string $userId): void { $this->userId = $userId; }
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
    public function getStoragePath(): ?string { return $this->storagePath; }
    public function setStoragePath(?string $storagePath): void { $this->storagePath = $storagePath; }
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
    public function getReport(): ?array { return $this->report; }
    public function setReport(?array $report): void { $this->report = $report; }
    public function getDistribution(): ?array { return $this->distribution; }
    public function setDistribution(?array $distribution): void { $this->distribution = $distribution; }
    public function getAnswers(): ?array { return $this->answers; }
    public function setAnswers(?array $answers): void { $this->answers = $answers; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): void { $this->note = $note; }
    public function getSupersededAt(): ?\DateTimeInterface { return $this->supersededAt; }
    public function setSupersededAt(?\DateTimeInterface $supersededAt): void { $this->supersededAt = $supersededAt; }
    public function getArtwork(): ?ProbaArtworkEntity { return $this->artwork; }
    public function setArtwork(?ProbaArtworkEntity $artwork): void { $this->artwork = $artwork; }
    public function getCheckItems(): ?ProbaCheckItemCollection { return $this->checkItems; }
    public function setCheckItems(?ProbaCheckItemCollection $checkItems): void { $this->checkItems = $checkItems; }
    public function getAcknowledgements(): ?ProbaAcknowledgementCollection { return $this->acknowledgements; }
    public function setAcknowledgements(?ProbaAcknowledgementCollection $acknowledgements): void { $this->acknowledgements = $acknowledgements; }

    /** @return list<array<string, mixed>>|null */
    public function getParts(): ?array { return $this->parts; }
    /** @param list<array<string, mixed>>|null $parts */
    public function setParts(?array $parts): void { $this->parts = $parts; }
    public function getCheckedAt(): ?\DateTimeInterface { return $this->checkedAt; }
    public function setCheckedAt(?\DateTimeInterface $checkedAt): void { $this->checkedAt = $checkedAt; }
    public function getApprovedAt(): ?\DateTimeInterface { return $this->approvedAt; }
    public function setApprovedAt(?\DateTimeInterface $approvedAt): void { $this->approvedAt = $approvedAt; }
    public function getApprovedBy(): ?string { return $this->approvedBy; }
    public function setApprovedBy(?string $approvedBy): void { $this->approvedBy = $approvedBy; }
    public function getHandedOverAt(): ?\DateTimeInterface { return $this->handedOverAt; }
    public function setHandedOverAt(?\DateTimeInterface $handedOverAt): void { $this->handedOverAt = $handedOverAt; }
}
