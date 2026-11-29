<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Log;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaLogEntity extends Entity
{
    use EntityIdTrait;

    protected ?string $artworkId = null;
    protected ?string $artworkFileId = null;
    protected ?string $uploadId = null;
    protected string $action;
    protected ?array $oldValue = null;
    protected ?array $newValue = null;
    protected ?string $reason = null;
    protected string $actorType;
    protected ?string $userId = null;
    protected ?string $customerId = null;
    protected ?string $actorName = null;
    protected ?ProbaArtworkEntity $artwork = null;

    public function getArtworkId(): ?string { return $this->artworkId; }
    public function setArtworkId(?string $artworkId): void { $this->artworkId = $artworkId; }
    public function getArtworkFileId(): ?string { return $this->artworkFileId; }
    public function setArtworkFileId(?string $artworkFileId): void { $this->artworkFileId = $artworkFileId; }
    public function getUploadId(): ?string { return $this->uploadId; }
    public function setUploadId(?string $uploadId): void { $this->uploadId = $uploadId; }
    public function getAction(): string { return $this->action; }
    public function setAction(string $action): void { $this->action = $action; }
    public function getOldValue(): ?array { return $this->oldValue; }
    public function setOldValue(?array $oldValue): void { $this->oldValue = $oldValue; }
    public function getNewValue(): ?array { return $this->newValue; }
    public function setNewValue(?array $newValue): void { $this->newValue = $newValue; }
    public function getReason(): ?string { return $this->reason; }
    public function setReason(?string $reason): void { $this->reason = $reason; }
    public function getActorType(): string { return $this->actorType; }
    public function setActorType(string $actorType): void { $this->actorType = $actorType; }
    public function getUserId(): ?string { return $this->userId; }
    public function setUserId(?string $userId): void { $this->userId = $userId; }
    public function getCustomerId(): ?string { return $this->customerId; }
    public function setCustomerId(?string $customerId): void { $this->customerId = $customerId; }
    public function getActorName(): ?string { return $this->actorName; }
    public function setActorName(?string $actorName): void { $this->actorName = $actorName; }
    public function getArtwork(): ?ProbaArtworkEntity { return $this->artwork; }
    public function setArtwork(?ProbaArtworkEntity $artwork): void { $this->artwork = $artwork; }
}
