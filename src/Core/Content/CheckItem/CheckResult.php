<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckItem;

/**
 * Ergebnis je Regel (PRUEFREGELN 1). Gilt für Schnellprüfung, Prüfbericht und Checkliste.
 */
final class CheckResult
{
    public const OK = 'ok';
    /** geht, aber Hinweis (ggf. mit Kundenfreigabe) */
    public const WARNING = 'warning';
    /** so nicht druckbar */
    public const ERROR = 'error';
    /** Werkzeug kann es nicht prüfen → Mitarbeiter */
    public const NOT_CHECKED = 'not_checked';
    /** im Prüfprofil aus */
    public const SKIPPED = 'skipped';

    public const ALL = [self::OK, self::WARNING, self::ERROR, self::NOT_CHECKED, self::SKIPPED];

    /** Rangfolge für das Gesamtergebnis: höher = schlechter. */
    private const RANK = [
        self::SKIPPED => 0,
        self::OK => 1,
        self::NOT_CHECKED => 2,
        self::WARNING => 3,
        self::ERROR => 4,
    ];

    private function __construct()
    {
    }

    /**
     * Schlechtestes Einzelergebnis (Vertrag: quickCheck.status). Ohne Ergebnisse: skipped.
     *
     * @param iterable<string> $results
     */
    public static function worst(iterable $results): string
    {
        $worst = self::SKIPPED;
        foreach ($results as $result) {
            if ((self::RANK[$result] ?? 0) > self::RANK[$worst]) {
                $worst = $result;
            }
        }

        return $worst;
    }
}
