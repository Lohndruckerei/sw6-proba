<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;

/**
 * Regel des Katalogs, die noch nicht automatisch geprüft wird (z. B. `color.total_ink` mit Ghostscript). Sie steht
 * als `not_checked` in der Checkliste, damit der Mitarbeiter sie sichtet (PRUEFREGELN 3). Der Wert sagt, ob das
 * nötige Werkzeug schon da ist.
 */
final class PendingToolRule implements DeepRuleInterface
{
    public function __construct(
        private readonly string $key,
        private readonly string $tool,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function check(PreflightContext $context): ?array
    {
        $available = $context->tools->find($this->tool) !== null;

        return PreflightReport::result(
            $this->key,
            CheckResult::NOT_CHECKED,
            $context->text($available ? 'deep.pending' : 'deep.tool_missing', ['tool' => $this->tool]),
            ['tool' => $this->tool, 'available' => $available],
        );
    }
}
