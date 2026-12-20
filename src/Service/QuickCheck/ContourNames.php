<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

/**
 * Bekannte Namen der Schneidkontur (PRUEFREGELN 2, „Konturfarbe erkennen“); im Prüfprofil erweiterbar.
 */
final class ContourNames
{
    /** Benutzer 20.12. (F-1): CutContour und gängige; bei anderen Namen wählt der Kunde aus. Das Prüfprofil kann erweitern. */
    public const DEFAULT = ['cutcontour', 'cut', 'kontur', 'konturschnitt', 'stanzkontur'];

    private function __construct()
    {
    }
}
