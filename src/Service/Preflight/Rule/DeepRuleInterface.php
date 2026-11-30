<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Service\Preflight\PreflightContext;

/**
 * Eine Regel der Tiefenprüfung (PRUEFREGELN 3) mit festem Schlüssel.
 */
interface DeepRuleInterface
{
    public function key(): string;

    /**
     * Ergebnis (PreflightReport::result) oder null, wenn die Regel nichts beitragen kann und das Ergebnis der
     * Schnellprüfung stehen bleibt (z. B. `file.readable` ohne qpdf).
     *
     * @return array<string, mixed>|null
     */
    public function check(PreflightContext $context): ?array;
}
