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
     * @param list<string> $acknowledged Regelschlüssel der Bestätigungen dieser Datei(en)
     */
    public static function covers(string $ruleKey, string $result, array $acknowledged): bool
    {
        return \in_array($ruleKey, self::COVERED, true)
            && \in_array($result, [CheckResult::WARNING, CheckResult::ERROR], true)
            && \in_array(self::ACKNOWLEDGEMENT, $acknowledged, true);
    }
}
