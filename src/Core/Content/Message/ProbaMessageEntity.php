<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Message;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaMessageEntity extends Entity
{
    use EntityIdTrait;

    protected string $artworkId;
    protected ?string $artworkFileId = null;
    protected string $direction;
    protected string $kind;
    protected string $text;
    protected ?array $blockKeys = null;
    protected bool $notifyCustomer = false;
    protected ?string $linkTokenHash = null;
    protected ?\DateTimeInterface $linkExpiresAt = null;
    protected ?\DateTimeInterface $linkUsedAt = null;
    protected ?string $userId = null;
    protected ?string $customerId = null;
    protected ?string $authorName = null;
    protected ?ProbaArtworkEntity $artwork = null;

    public function getArtworkId(): string { return $this->artworkId; }
    public function setArtworkId(string $artworkId): void { $this->artworkId = $artworkId; }
    public function getArtworkFileId(): ?string { return $this->artworkFileId; }
    public function setArtworkFileId(?string $artworkFileId): void { $this->artworkFileId = $artworkFileId; }
    public function getDirection(): string { return $this->direction; }
    public function setDirection(string $direction): void { $this->direction = $direction; }
    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): void { $this->kind = $kind; }
    public function getText(): string { return $this->text; }
    public function setText(string $text): void { $this->text = $text; }
    public function getBlockKeys(): ?array { return $this->blockKeys; }
    public function setBlockKeys(?array $blockKeys): void { $this->blockKeys = $blockKeys; }
    public function getNotifyCustomer(): bool { return $this->notifyCustomer; }
    public function setNotifyCustomer(bool $notifyCustomer): void { $this->notifyCustomer = $notifyCustomer; }
    public function getLinkTokenHash(): ?string { return $this->linkTokenHash; }
    public function setLinkTokenHash(?string $linkTokenHash): void { $this->linkTokenHash = $linkTokenHash; }
    public function getLinkExpiresAt(): ?\DateTimeInterface { return $this->linkExpiresAt; }
    public function setLinkExpiresAt(?\DateTimeInterface $linkExpiresAt): void { $this->linkExpiresAt = $linkExpiresAt; }
    public function getLinkUsedAt(): ?\DateTimeInterface { return $this->linkUsedAt; }
    public function setLinkUsedAt(?\DateTimeInterface $linkUsedAt): void { $this->linkUsedAt = $linkUsedAt; }
    public function getUserId(): ?string { return $this->userId; }
    public function setUserId(?string $userId): void { $this->userId = $userId; }
    public function getCustomerId(): ?string { return $this->customerId; }
    public function setCustomerId(?string $customerId): void { $this->customerId = $customerId; }
    public function getAuthorName(): ?string { return $this->authorName; }
    public function setAuthorName(?string $authorName): void { $this->authorName = $authorName; }
    public function getArtwork(): ?ProbaArtworkEntity { return $this->artwork; }
    public function setArtwork(?ProbaArtworkEntity $artwork): void { $this->artwork = $artwork; }
}
