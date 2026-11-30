<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

/**
 * Bekannte Namen der Schneidkontur (PRUEFREGELN 2, „Konturfarbe erkennen“); im Prüfprofil erweiterbar.
 */
final class ContourNames
{
    public const DEFAULT = [
        'cutcontour', 'cutcontur', 'contour', 'kontur', 'konturschnitt', 'schnitt', 'schneidlinie', 'stanze',
        'stanzkontur', 'cut', 'thru-cut', 'cutline', 'plotter', 'perfcut', 'kisscut',
    ];

    private function __construct()
    {
    }
}
