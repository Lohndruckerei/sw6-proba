<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Workflow\WorkingDays;
use PHPUnit\Framework\TestCase;

/**
 * Werktage für Erinnerungen: Mo–Fr ohne Feiertage aus der Einstellung (Q16).
 */
final class WorkingDaysTest extends TestCase
{
    public function testWeekdaysAndHolidays(): void
    {
        $days = new WorkingDays("01.01. Neujahr\n03.10. Tag der Deutschen Einheit\n2026-12-24\n24.12.2027 Heiligabend\n12-31\n# Kommentar\n\nQuatsch");
        $is = static fn (string $d): bool => $days->isWorkingDay(new \DateTimeImmutable($d));

        self::assertTrue($is('2026-12-01'), 'Dienstag');
        self::assertFalse($is('2026-12-05'), 'Samstag');
        self::assertFalse($is('2026-12-06'), 'Sonntag');
        self::assertFalse($is('2026-12-24'), 'einmalig (ISO)');
        self::assertFalse($is('2027-12-24'), 'einmalig (deutsch)');
        self::assertTrue($is('2025-12-24'), 'einmalig gilt nur im angegebenen Jahr');
        self::assertFalse($is('2026-10-03') || $is('2029-10-03'), 'jährlich (deutsch)');
        self::assertFalse($is('2026-12-31'), 'jährlich (ISO)');
        self::assertFalse($is('2027-01-01'), 'Neujahr');
        self::assertSame(['Quatsch'], $days->invalidLines());
    }

    public function testEmptySettingMeansMondayToFriday(): void
    {
        $days = new WorkingDays('');
        self::assertTrue($days->isWorkingDay(new \DateTimeImmutable('2026-12-25')));
        self::assertFalse($days->isWorkingDay(new \DateTimeImmutable('2026-12-26')));
    }
}
