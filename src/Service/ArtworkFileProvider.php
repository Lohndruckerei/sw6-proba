<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service;

use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Shopware\Core\Framework\Context;

/**
 * Dateien der freigegebenen und übergebenen Version einer Position (INTEGRATION.md 1, uebergabe.md 5.) für Opus und
 * den LieferLotse: `releasedFiles($lineItemId)` → `[{name, archiveFileId, path (privates Dateisystem), sha256,
 * pageCount, distribution, answers, preview, handoverId, versionId, versionNumber, target}]`; leer, solange nichts
 * übergeben ist. Andere Plugins holen den Dienst lose (`$container->has()`).
 */
class ArtworkFileProvider
{
    public function __construct(private readonly HandoverService $handovers)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function releasedFiles(string $lineItemId, ?Context $context = null): array
    {
        return $this->handovers->releasedFiles(strtolower($lineItemId), $context ?? Context::createDefaultContext());
    }
}
