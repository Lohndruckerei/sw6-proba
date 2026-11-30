<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckProfile;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaCheckProfileEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;
    protected ?string $description = null;
    protected bool $active = true;
    protected bool $isDefault = false;
    protected ?string $calculationId = null;
    protected ?string $materialId = null;
    protected ?string $checkOption = null;
    protected ?float $bleedMm = null;
    protected ?float $safetyMm = null;
    protected bool $alwaysManual = false;
    protected ?int $minDpi = null;
    protected ?int $warnDpi = null;
    protected ?array $contourNames = null;
    protected ?array $rules = null;
    protected ?array $manualItems = null;

    public function getName(): string { return $this->name; }
    public function setName(string $name): void { $this->name = $name; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): void { $this->description = $description; }
    public function getActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function getIsDefault(): bool { return $this->isDefault; }
    public function setIsDefault(bool $isDefault): void { $this->isDefault = $isDefault; }
    public function getCalculationId(): ?string { return $this->calculationId; }
    public function setCalculationId(?string $calculationId): void { $this->calculationId = $calculationId; }
    public function getMaterialId(): ?string { return $this->materialId; }
    public function setMaterialId(?string $materialId): void { $this->materialId = $materialId; }
    public function getCheckOption(): ?string { return $this->checkOption; }
    public function setCheckOption(?string $checkOption): void { $this->checkOption = $checkOption; }
    public function getBleedMm(): ?float { return $this->bleedMm; }
    public function setBleedMm(?float $bleedMm): void { $this->bleedMm = $bleedMm; }
    public function getSafetyMm(): ?float { return $this->safetyMm; }
    public function setSafetyMm(?float $safetyMm): void { $this->safetyMm = $safetyMm; }
    public function getAlwaysManual(): bool { return $this->alwaysManual; }
    public function setAlwaysManual(bool $alwaysManual): void { $this->alwaysManual = $alwaysManual; }
    public function getMinDpi(): ?int { return $this->minDpi; }
    public function setMinDpi(?int $minDpi): void { $this->minDpi = $minDpi; }
    public function getWarnDpi(): ?int { return $this->warnDpi; }
    public function setWarnDpi(?int $warnDpi): void { $this->warnDpi = $warnDpi; }
    public function getContourNames(): ?array { return $this->contourNames; }
    public function setContourNames(?array $contourNames): void { $this->contourNames = $contourNames; }
    public function getRules(): ?array { return $this->rules; }
    public function setRules(?array $rules): void { $this->rules = $rules; }
    public function getManualItems(): ?array { return $this->manualItems; }
    public function setManualItems(?array $manualItems): void { $this->manualItems = $manualItems; }
}
