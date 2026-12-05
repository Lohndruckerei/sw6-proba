<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;

/**
 * Einordnung neuer Druckdaten ohne Tiefenprüfung (KONZEPT 3.8, K3, Q7):
 * - Übernahme offener Daten → in_work (Mitarbeiter bearbeitet)
 * - Mit Datencheck → manual_review (Mitarbeiter sichtet immer)
 * - Kein Datencheck → approved (automatisch freigegeben), wenn Format und Beschnitt ok sind und die Schnellprüfung
 *   sonst nichts beanstandet; Hinweise mit Kundenfreigabe (RGB, geringe Auflösung) hat der Kunde bestätigt und
 *   zählen nicht. Sonst manual_review. Die Übergabe an Produktion bzw. Lieferant bleibt ein Klick (Q7, Q15).
 * - Ohne Mensura (keine Daten-Option) → manual_review
 * - Bohrungen weichen von der Bestellung ab (hole.count_mismatch, hole.diameter_mismatch; i8-5 a) → manual_review:
 *   Die Zahl aus der Datei gilt, der Mitarbeiter schickt einen Korrekturabzug zur Freigabe
 */
final class ArtworkTriage
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>|null $quickCheck Schnellprüfung der Version
     * @param list<string>              $deviations Abweichungen der Bohrungen gegen die Bestellung (ContourCheck::deviations)
     *
     * @return array{status: string, reason: string}
     */
    public static function decide(?string $checkOption, ?array $quickCheck, array $deviations = []): array
    {
        if ($checkOption === CheckOption::TAKEOVER) {
            return ['status' => ArtworkStatus::IN_WORK, 'reason' => 'Übernahme offener Daten: Mitarbeiter bearbeitet'];
        }
        if ($deviations !== []) {
            return ['status' => ArtworkStatus::MANUAL_REVIEW, 'reason' => 'Bohrungen weichen von der Bestellung ab (' . implode(', ', $deviations) . '): Korrekturabzug zur Freigabe'];
        }
        if ($checkOption === CheckOption::CHECK) {
            return ['status' => ArtworkStatus::MANUAL_REVIEW, 'reason' => 'Mit Datencheck: Mitarbeiter sichtet immer'];
        }
        if ($checkOption !== CheckOption::NONE) {
            return ['status' => ArtworkStatus::MANUAL_REVIEW, 'reason' => 'Ohne Daten-Option: Mitarbeiter sichtet'];
        }

        $results = [];
        foreach ($quickCheck['results'] ?? [] as $result) {
            if (\is_array($result) && isset($result['key'])) {
                $results[(string) $result['key']] = $result;
            }
        }
        $formatOk = ($results['format.size']['status'] ?? null) === CheckResult::OK
            || (!isset($results['format.size']) && ($results['format.ratio']['status'] ?? null) === CheckResult::OK);
        if (!$formatOk) {
            return ['status' => ArtworkStatus::MANUAL_REVIEW, 'reason' => 'Kein Datencheck, aber Format nicht sicher in Ordnung'];
        }
        if (($results['bleed.present']['status'] ?? null) !== CheckResult::OK) {
            return ['status' => ArtworkStatus::MANUAL_REVIEW, 'reason' => 'Kein Datencheck, aber Beschnitt nicht sicher in Ordnung'];
        }
        foreach ($results as $key => $result) {
            $status = $result['status'] ?? CheckResult::NOT_CHECKED;
            if ($status === CheckResult::OK || $status === CheckResult::SKIPPED) {
                continue;
            }
            if ($status === CheckResult::WARNING && ($result['customerApproval'] ?? false)) {
                continue; // vom Kunden bestätigt (Bestellen ist ohne Bestätigung gesperrt)
            }

            return ['status' => ArtworkStatus::MANUAL_REVIEW, 'reason' => 'Kein Datencheck, aber Schnellprüfung beanstandet ' . $key];
        }

        return ['status' => ArtworkStatus::APPROVED, 'reason' => 'Kein Datencheck: Format und Beschnitt in Ordnung, automatisch freigegeben'];
    }
}
