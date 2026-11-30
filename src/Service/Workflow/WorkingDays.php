<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

/**
 * Werktage für Erinnerungen (Q16): Mo–Fr ohne die Feiertage aus der Proba-Einstellung „Feiertage“.
 * Je Zeile ein Datum: „24.12.2026“ bzw. „2026-12-24“ (einmalig) oder „25.12.“ bzw. „12-25“ (jedes Jahr).
 */
final class WorkingDays
{
    /** @var array<string, true> einmalige Feiertage (Y-m-d) */
    private array $dates = [];

    /** @var array<string, true> jährliche Feiertage (m-d) */
    private array $yearly = [];

    /** @var list<string> nicht lesbare Zeilen */
    private array $invalid = [];

    public function __construct(string $holidays)
    {
        foreach (preg_split('/[\r\n,;]+/', $holidays) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $token = trim((string) preg_replace('/\s.*$/u', '', $line)); // Bezeichnung nach dem Datum erlaubt
            if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $token, $m) === 1 && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                $this->dates[\sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])] = true;
            } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $token, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $this->dates[$token] = true;
            } elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.$/', $token, $m) === 1 && checkdate((int) $m[2], (int) $m[1], 2000)) {
                $this->yearly[\sprintf('%02d-%02d', $m[2], $m[1])] = true;
            } elseif (preg_match('/^(\d{2})-(\d{2})$/', $token, $m) === 1 && checkdate((int) $m[1], (int) $m[2], 2000)) {
                $this->yearly[$token] = true;
            } else {
                $this->invalid[] = $line;
            }
        }
    }

    public function isWorkingDay(\DateTimeInterface $day): bool
    {
        if ((int) $day->format('N') > 5) {
            return false;
        }

        return !isset($this->dates[$day->format('Y-m-d')]) && !isset($this->yearly[$day->format('m-d')]);
    }

    /**
     * @return list<string>
     */
    public function invalidLines(): array
    {
        return $this->invalid;
    }
}
