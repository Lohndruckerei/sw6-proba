<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\MessageBlock\Aggregate\MessageBlockTranslation;

use Lohndruckerei\Proba\Core\Content\MessageBlock\ProbaMessageBlockEntity;
use Shopware\Core\Framework\DataAbstractionLayer\TranslationEntity;

class ProbaMessageBlockTranslationEntity extends TranslationEntity
{
    protected string $ldProbaMessageBlockId;
    protected ?string $name = null;
    protected ?string $text = null;
    protected ?ProbaMessageBlockEntity $ldProbaMessageBlock = null;

    public function getLdProbaMessageBlockId(): string { return $this->ldProbaMessageBlockId; }
    public function setLdProbaMessageBlockId(string $id): void { $this->ldProbaMessageBlockId = $id; }
    public function getName(): ?string { return $this->name; }
    public function setName(?string $name): void { $this->name = $name; }
    public function getText(): ?string { return $this->text; }
    public function setText(?string $text): void { $this->text = $text; }
    public function getLdProbaMessageBlock(): ?ProbaMessageBlockEntity { return $this->ldProbaMessageBlock; }
    public function setLdProbaMessageBlock(?ProbaMessageBlockEntity $block): void { $this->ldProbaMessageBlock = $block; }
}
