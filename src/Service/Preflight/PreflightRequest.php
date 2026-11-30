<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

/**
 * Was die Tiefenprüfung über eine Version weiß: lokale Datei, Typ, Daten-Option, wirksames Prüfprofil
 * (CheckProfileResolver::resolve), Kopfdaten aus der Schnellprüfung und die gewählte Konturfarbe.
 */
final class PreflightRequest
{
    /**
     * @param array<string, mixed>      $profile  wirksame Vorgaben (rules, contourNames, bleedMm …)
     * @param array<string, mixed>|null $analysis Kopfdaten der Schnellprüfung (pageCount, spotColors …)
     */
    public function __construct(
        public readonly string $path,
        public readonly string $type,
        public readonly ?string $checkOption = null,
        public readonly array $profile = [],
        public readonly ?array $analysis = null,
        public readonly ?string $cutContourColor = null,
    ) {
    }

    /**
     * Einstellung einer Regel im Prüfprofil: `enabled` (bool), `severity` (`warning`/`error`), `threshold`.
     *
     * @return array<string, mixed>
     */
    public function rule(string $key): array
    {
        $rule = $this->profile['rules'][$key] ?? null;

        return \is_array($rule) ? $rule : [];
    }
}
