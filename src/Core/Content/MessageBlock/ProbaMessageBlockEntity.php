<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\MessageBlock;

use Lohndruckerei\Proba\Core\Content\MessageBlock\Aggregate\MessageBlockTranslation\ProbaMessageBlockTranslationCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProbaMessageBlockEntity extends Entity
{
    use EntityIdTrait;

    protected string $key;
    protected ?string $ruleKey = null;
    protected int $position = 0;
    protected bool $active = true;
    protected ?string $name = null;
    protected ?string $text = null;
    protected ?ProbaMessageBlockTranslationCollection $translations = null;

    public function getKey(): string { return $this->key; }
    public function setKey(string $key): void { $this->key = $key; }
    public function getRuleKey(): ?string { return $this->ruleKey; }
    public function setRuleKey(?string $ruleKey): void { $this->ruleKey = $ruleKey; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): void { $this->position = $position; }
    public function getActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function getName(): ?string { return $this->name; }
    public function setName(?string $name): void { $this->name = $name; }
    public function getText(): ?string { return $this->text; }
    public function setText(?string $text): void { $this->text = $text; }
    public function getTranslations(): ?ProbaMessageBlockTranslationCollection { return $this->translations; }
    public function setTranslations(?ProbaMessageBlockTranslationCollection $translations): void { $this->translations = $translations; }
}
