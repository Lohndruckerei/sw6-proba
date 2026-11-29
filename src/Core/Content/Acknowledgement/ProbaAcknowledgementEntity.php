<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Acknowledgement;

use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaAcknowledgementEntity extends Entity
{
    use EntityIdTrait;

    protected ?string $uploadId = null;
    protected ?string $artworkFileId = null;
    protected string $ruleKey;
    protected string $wording;
    protected string $source;
    protected ?string $customerId = null;
    protected ?string $ipAddress = null;
    protected \DateTimeInterface $acknowledgedAt;
    protected ?ProbaArtworkFileEntity $artworkFile = null;

    public function getUploadId(): ?string { return $this->uploadId; }
    public function setUploadId(?string $uploadId): void { $this->uploadId = $uploadId; }
    public function getArtworkFileId(): ?string { return $this->artworkFileId; }
    public function setArtworkFileId(?string $artworkFileId): void { $this->artworkFileId = $artworkFileId; }
    public function getRuleKey(): string { return $this->ruleKey; }
    public function setRuleKey(string $ruleKey): void { $this->ruleKey = $ruleKey; }
    public function getWording(): string { return $this->wording; }
    public function setWording(string $wording): void { $this->wording = $wording; }
    public function getSource(): string { return $this->source; }
    public function setSource(string $source): void { $this->source = $source; }
    public function getCustomerId(): ?string { return $this->customerId; }
    public function setCustomerId(?string $customerId): void { $this->customerId = $customerId; }
    public function getIpAddress(): ?string { return $this->ipAddress; }
    public function setIpAddress(?string $ipAddress): void { $this->ipAddress = $ipAddress; }
    public function getAcknowledgedAt(): \DateTimeInterface { return $this->acknowledgedAt; }
    public function setAcknowledgedAt(\DateTimeInterface $acknowledgedAt): void { $this->acknowledgedAt = $acknowledgedAt; }
    public function getArtworkFile(): ?ProbaArtworkFileEntity { return $this->artworkFile; }
    public function setArtworkFile(?ProbaArtworkFileEntity $artworkFile): void { $this->artworkFile = $artworkFile; }
}
