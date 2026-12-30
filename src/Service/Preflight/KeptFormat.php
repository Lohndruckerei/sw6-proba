<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;

/**
 * „Angegebenes Format beibehalten“ (Bestätigung `format.size`, W-15): Der Kunde hat die Abweichung bewusst gewählt, die
 * Format-Punkte der Checkliste sind damit erledigt und halten die Freigabe nicht auf. Ergebnis und Meldung bleiben stehen.
 */
final class KeptFormat
{
    private const ACKNOWLEDGEMENT = 'format.size';
    private const COVERED = ['format.size', 'format.ratio'];

    private function __construct()
    {
    }

    /**
     * Gesamtstand einer Datei, wie der Kunde ihn sieht (Warenkorb, Bestellabschluss): Beibehaltene Format-Punkte
     * zählen als Hinweis. Das gespeicherte Prüfergebnis bleibt unverändert.
     *
     * @param array<string, mixed> $quickCheck
     * @param list<string>         $acknowledged
     */
    public static function customerStatus(array $quickCheck, array $acknowledged): string
    {
        $status = (string) ($quickCheck['status'] ?? CheckResult::NOT_CHECKED);
        $results = (array) ($quickCheck['results'] ?? []);
        if (!\in_array('format.size', array_column($results, 'key'), true)) {
            return $status;
        }
        $changed = false;
        $shown = [];
        foreach ($results as $result) {
            $covered = self::covers((string) ($result['key'] ?? ''), (string) ($result['status'] ?? ''), $acknowledged);
            $changed = $changed || $covered;
            $shown[] = $covered ? CheckResult::WARNING : (string) ($result['status'] ?? CheckResult::NOT_CHECKED);
        }

        return $changed ? CheckResult::worst($shown) : $status;
    }

    /**
     * @param list<string> $acknowledged Regelschlüssel der Bestätigungen dieser Datei(en)
     */
    public static function covers(string $ruleKey, string $result, array $acknowledged): bool
    {
        return \in_array($ruleKey, self::COVERED, true)
            && \in_array($result, [CheckResult::WARNING, CheckResult::ERROR], true)
            && \in_array(self::ACKNOWLEDGEMENT, $acknowledged, true);
    }
}
