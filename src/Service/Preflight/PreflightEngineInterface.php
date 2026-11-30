<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

/**
 * Austauschbares Werkzeug der Tiefenprüfung (KONZEPT T1, E3). Heute die freien Werkzeuge (Ghostscript, qpdf,
 * pdfcpu) mit PHP als Rückfall; später z. B. callas pdfToolbox oder PitStop Server mit derselben Schnittstelle.
 *
 * Ergebnis je Regel wie in der Schnellprüfung (PRUEFREGELN 1): `ok`, `warning`, `error`, `not_checked`, `skipped`.
 * Was das Werkzeug nicht prüfen kann, ist `not_checked` und landet in der Checkliste des Mitarbeiters.
 */
interface PreflightEngineInterface
{
    /** Kurzname für Prüfbericht und Protokoll, z. B. `open-tools` */
    public function name(): string;

    /** Dateityp aus der Erkennung (`pdf`, `ai`, `jpg` …) */
    public function supports(string $type): bool;

    public function check(PreflightRequest $request): PreflightReport;
}
