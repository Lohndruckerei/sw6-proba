<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckItem;

use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaCheckItemEntity extends Entity
{
    use EntityIdTrait;

    protected string $artworkFileId;
    protected string $ruleKey;
    protected string $result;
    protected string $origin;
    protected bool $manual = false;
    protected ?string $message = null;
    protected ?array $value = null;
    protected ?array $expected = null;
    protected bool $done = false;
    protected ?string $doneByUserId = null;
    protected ?\DateTimeInterface $doneAt = null;
    protected ?string $note = null;
    protected int $position = 0;
    protected ?ProbaArtworkFileEntity $artworkFile = null;

    public function getArtworkFileId(): string { return $this->artworkFileId; }
    public function setArtworkFileId(string $artworkFileId): void { $this->artworkFileId = $artworkFileId; }
    public function getRuleKey(): string { return $this->ruleKey; }
    public function setRuleKey(string $ruleKey): void { $this->ruleKey = $ruleKey; }
    public function getResult(): string { return $this->result; }
    public function setResult(string $result): void { $this->result = $result; }
    public function getOrigin(): string { return $this->origin; }
    public function setOrigin(string $origin): void { $this->origin = $origin; }
    public function getManual(): bool { return $this->manual; }
    public function setManual(bool $manual): void { $this->manual = $manual; }
    public function getMessage(): ?string { return $this->message; }
    public function setMessage(?string $message): void { $this->message = $message; }
    public function getValue(): ?array { return $this->value; }
    public function setValue(?array $value): void { $this->value = $value; }
    public function getExpected(): ?array { return $this->expected; }
    public function setExpected(?array $expected): void { $this->expected = $expected; }
    public function getDone(): bool { return $this->done; }
    public function setDone(bool $done): void { $this->done = $done; }
    public function getDoneByUserId(): ?string { return $this->doneByUserId; }
    public function setDoneByUserId(?string $doneByUserId): void { $this->doneByUserId = $doneByUserId; }
    public function getDoneAt(): ?\DateTimeInterface { return $this->doneAt; }
    public function setDoneAt(?\DateTimeInterface $doneAt): void { $this->doneAt = $doneAt; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): void { $this->note = $note; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): void { $this->position = $position; }
    public function getArtworkFile(): ?ProbaArtworkFileEntity { return $this->artworkFile; }
    public function setArtworkFile(?ProbaArtworkFileEntity $artworkFile): void { $this->artworkFile = $artworkFile; }
}
