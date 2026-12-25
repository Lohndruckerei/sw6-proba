<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Artwork;

use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileCollection;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\Log\ProbaLogCollection;
use Lohndruckerei\Proba\Core\Content\Message\ProbaMessageCollection;
use Lohndruckerei\Proba\Core\Content\Approval\ProbaApprovalCollection;
use Lohndruckerei\Proba\Core\Content\Handover\ProbaHandoverCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaArtworkEntity extends Entity
{
    use EntityIdTrait;

    protected string $orderId;
    protected string $orderVersionId;
    protected string $orderLineItemId;
    protected string $orderLineItemVersionId;
    protected ?string $baseNumber = null;
    protected string $status;
    protected ?string $delivery = null;
    protected ?string $externalChannel = null;
    protected ?string $externalNote = null;
    protected ?string $checkOption = null;
    protected ?string $checkProfileId = null;
    protected ?string $currentFileId = null;
    protected ?string $cutContourColor = null;
    protected ?array $target = null;

    /** @var array<string, mixed>|null */
    protected ?array $reuse = null;

    /** @var array<string, mixed>|null */
    protected ?array $productionReturn = null;

    /** @var array<string, mixed>|null Anfrage an die Datenprüfung von außen (Ordo 1.22, 5.13.5), letzte */
    protected ?array $externalRequest = null;

    /** @var array<string, mixed>|null In die Datenprüfung verschoben (Ordo 1.52, 5.34), letzte Verschiebung */
    protected ?array $moveState = null;

    /** @var array<string, mixed>|null */
    protected ?array $paymentHold = null;
    protected ?\DateTimeInterface $receivedAt = null;
    protected int $reminderCount = 0;
    protected ?\DateTimeInterface $lastReminderAt = null;
    protected ?\DateTimeInterface $remindersStoppedAt = null;
    protected ?OrderEntity $order = null;
    protected ?OrderLineItemEntity $orderLineItem = null;
    protected ?ProbaArtworkFileEntity $currentFile = null;
    protected ?ProbaArtworkFileCollection $files = null;
    protected ?ProbaLogCollection $logs = null;
    protected ?ProbaMessageCollection $messages = null;
    protected ?ProbaApprovalCollection $approvals = null;
    protected ?ProbaHandoverCollection $handovers = null;

    public function getOrderId(): string { return $this->orderId; }
    public function setOrderId(string $orderId): void { $this->orderId = $orderId; }
    public function getOrderVersionId(): string { return $this->orderVersionId; }
    public function setOrderVersionId(string $orderVersionId): void { $this->orderVersionId = $orderVersionId; }
    public function getOrderLineItemId(): string { return $this->orderLineItemId; }
    public function setOrderLineItemId(string $orderLineItemId): void { $this->orderLineItemId = $orderLineItemId; }
    public function getOrderLineItemVersionId(): string { return $this->orderLineItemVersionId; }
    public function setOrderLineItemVersionId(string $orderLineItemVersionId): void { $this->orderLineItemVersionId = $orderLineItemVersionId; }
    public function getBaseNumber(): ?string { return $this->baseNumber; }
    public function setBaseNumber(?string $baseNumber): void { $this->baseNumber = $baseNumber; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function getDelivery(): ?string { return $this->delivery; }
    public function setDelivery(?string $delivery): void { $this->delivery = $delivery; }
    public function getExternalChannel(): ?string { return $this->externalChannel; }
    public function setExternalChannel(?string $externalChannel): void { $this->externalChannel = $externalChannel; }
    public function getExternalNote(): ?string { return $this->externalNote; }
    public function setExternalNote(?string $externalNote): void { $this->externalNote = $externalNote; }
    public function getCheckOption(): ?string { return $this->checkOption; }
    public function setCheckOption(?string $checkOption): void { $this->checkOption = $checkOption; }
    public function getCheckProfileId(): ?string { return $this->checkProfileId; }
    public function setCheckProfileId(?string $checkProfileId): void { $this->checkProfileId = $checkProfileId; }
    public function getCurrentFileId(): ?string { return $this->currentFileId; }
    public function setCurrentFileId(?string $currentFileId): void { $this->currentFileId = $currentFileId; }
    public function getCutContourColor(): ?string { return $this->cutContourColor; }
    public function setCutContourColor(?string $cutContourColor): void { $this->cutContourColor = $cutContourColor; }
    public function getTarget(): ?array { return $this->target; }
    public function setTarget(?array $target): void { $this->target = $target; }

    /**
     * @return array<string, mixed>|null
     */
    public function getReuse(): ?array
    {
        return $this->reuse;
    }

    /**
     * @param array<string, mixed>|null $reuse
     */
    public function setReuse(?array $reuse): void
    {
        $this->reuse = $reuse;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getProductionReturn(): ?array
    {
        return $this->productionReturn;
    }

    /**
     * @param array<string, mixed>|null $productionReturn
     */
    public function setProductionReturn(?array $productionReturn): void
    {
        $this->productionReturn = $productionReturn;
    }

    /**
     * Anfrage an die Datenprüfung (Ordo 1.22, 5.13.5): {requestId, state open|accepted|declined, reason, fromStep, actor, …} oder null.
     *
     * @return array<string, mixed>|null
     */
    public function getExternalRequest(): ?array
    {
        return $this->externalRequest;
    }

    /**
     * @param array<string, mixed>|null $externalRequest
     */
    public function setExternalRequest(?array $externalRequest): void
    {
        $this->externalRequest = $externalRequest;
    }

    /**
     * Zahlungstor (Q51): {since, reason, eventIds?} oder null. Gesperrt nur, solange `since` gesetzt ist.
     *
     * @return array<string, mixed>|null
     */
    public function getPaymentHold(): ?array
    {
        return $this->paymentHold;
    }

    /**
     * @param array<string, mixed>|null $paymentHold
     */
    public function setPaymentHold(?array $paymentHold): void
    {
        $this->paymentHold = $paymentHold;
    }
    public function getReceivedAt(): ?\DateTimeInterface { return $this->receivedAt; }
    public function setReceivedAt(?\DateTimeInterface $receivedAt): void { $this->receivedAt = $receivedAt; }
    public function getReminderCount(): int { return $this->reminderCount; }
    public function setReminderCount(int $reminderCount): void { $this->reminderCount = $reminderCount; }
    public function getLastReminderAt(): ?\DateTimeInterface { return $this->lastReminderAt; }
    public function setLastReminderAt(?\DateTimeInterface $lastReminderAt): void { $this->lastReminderAt = $lastReminderAt; }
    public function getRemindersStoppedAt(): ?\DateTimeInterface { return $this->remindersStoppedAt; }
    public function setRemindersStoppedAt(?\DateTimeInterface $remindersStoppedAt): void { $this->remindersStoppedAt = $remindersStoppedAt; }
    public function getOrder(): ?OrderEntity { return $this->order; }
    public function setOrder(?OrderEntity $order): void { $this->order = $order; }
    public function getOrderLineItem(): ?OrderLineItemEntity { return $this->orderLineItem; }
    public function setOrderLineItem(?OrderLineItemEntity $orderLineItem): void { $this->orderLineItem = $orderLineItem; }
    public function getCurrentFile(): ?ProbaArtworkFileEntity { return $this->currentFile; }
    public function setCurrentFile(?ProbaArtworkFileEntity $currentFile): void { $this->currentFile = $currentFile; }
    public function getFiles(): ?ProbaArtworkFileCollection { return $this->files; }
    public function setFiles(?ProbaArtworkFileCollection $files): void { $this->files = $files; }
    public function getLogs(): ?ProbaLogCollection { return $this->logs; }
    public function setLogs(?ProbaLogCollection $logs): void { $this->logs = $logs; }
    public function getMessages(): ?ProbaMessageCollection { return $this->messages; }
    public function setMessages(?ProbaMessageCollection $messages): void { $this->messages = $messages; }
    public function getApprovals(): ?ProbaApprovalCollection { return $this->approvals; }
    public function setApprovals(?ProbaApprovalCollection $approvals): void { $this->approvals = $approvals; }
    public function getHandovers(): ?ProbaHandoverCollection { return $this->handovers; }
    public function setHandovers(?ProbaHandoverCollection $handovers): void { $this->handovers = $handovers; }

    /**
     * @return array<string, mixed>|null
     */
    public function getMoveState(): ?array
    {
        return $this->moveState;
    }

    /**
     * @param array<string, mixed>|null $moveState
     */
    public function setMoveState(?array $moveState): void
    {
        $this->moveState = $moveState;
    }
}
