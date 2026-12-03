<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Workflow\ApprovalRules;
use Lohndruckerei\Proba\Service\Workflow\CustomerServiceRules;
use PHPUnit\Framework\TestCase;

/**
 * Kundenservice-Fälle (Admin-API 0.5): welche Position wann ein Fall ist und wann nicht mehr.
 */
final class CustomerServiceRulesTest extends TestCase
{
    public function testMissingDataAfterThreeReminders(): void
    {
        $stopped = new \DateTimeImmutable('2026-12-03T09:00:00+01:00');
        self::assertSame(['reason' => 'reminders_exhausted', 'since' => '2026-12-03T09:00:00+01:00'],
            CustomerServiceRules::reason(ArtworkStatus::MISSING, $stopped, null, null, null));
        self::assertSame('reminders_exhausted', CustomerServiceRules::reason(ArtworkStatus::EXTERNAL_PENDING, $stopped, null, null, null)['reason']);
        self::assertNull(CustomerServiceRules::reason(ArtworkStatus::MISSING, null, null, null, null), 'neu gestartet');
        self::assertNull(CustomerServiceRules::reason(ArtworkStatus::MANUAL_REVIEW, $stopped, null, null, null), 'Daten eingegangen');
    }

    public function testApprovalCases(): void
    {
        $stopped = new \DateTimeImmutable('2026-12-04T09:00:00+01:00');
        $expires = new \DateTimeImmutable('2026-12-14T10:00:00+01:00');
        $wait = ArtworkStatus::AWAITING_APPROVAL;

        self::assertSame('approval_reminders_exhausted', CustomerServiceRules::reason($wait, null, ApprovalRules::STATE_OPEN, $stopped, $expires)['reason']);
        self::assertNull(CustomerServiceRules::reason($wait, null, ApprovalRules::STATE_OPEN, null, $expires), 'Erinnerungen laufen noch bzw. neu gestartet');
        self::assertSame(['reason' => 'approval_expired', 'since' => '2026-12-14T10:00:00+01:00'],
            CustomerServiceRules::reason($wait, null, ApprovalRules::STATE_EXPIRED, $stopped, $expires), 'abgelaufen geht vor');
        self::assertNull(CustomerServiceRules::reason(ArtworkStatus::APPROVED, null, ApprovalRules::STATE_APPROVED, $stopped, $expires), 'freigegeben');
        self::assertNull(CustomerServiceRules::reason($wait, null, ApprovalRules::STATE_SUPERSEDED, $stopped, $expires), 'neuer Link raus');
        self::assertNull(CustomerServiceRules::reason($wait, null, null, null, null));
    }

    /** Q47: mit Ordo legt Ordo für beide „nach drei Erinnerungen“ eine Aufgabe an, der abgelaufene Link bleibt in Proba */
    public function testWithOrdoOnlyExpiredLinkRemains(): void
    {
        $stopped = new \DateTimeImmutable('2026-12-04T09:00:00+01:00');
        $expires = new \DateTimeImmutable('2026-12-14T10:00:00+01:00');
        $wait = ArtworkStatus::AWAITING_APPROVAL;

        self::assertNull(CustomerServiceRules::reason(ArtworkStatus::MISSING, $stopped, null, null, null, true), 'fehlende Daten: Ordo-Aufgabe');
        self::assertNull(CustomerServiceRules::reason(ArtworkStatus::EXTERNAL_PENDING, $stopped, null, null, null, true));
        self::assertNull(CustomerServiceRules::reason($wait, null, ApprovalRules::STATE_OPEN, $stopped, $expires, true), 'Druckfreigabe: Ordo-Aufgabe');
        self::assertSame(['reason' => 'approval_expired', 'since' => '2026-12-14T10:00:00+01:00'],
            CustomerServiceRules::reason($wait, null, ApprovalRules::STATE_EXPIRED, $stopped, $expires, true), 'Link abgelaufen bleibt');
        self::assertNull(CustomerServiceRules::reason(ArtworkStatus::MISSING, null, null, null, null, true));
        // ohne Ordo unverändert (Q34)
        self::assertSame('reminders_exhausted', CustomerServiceRules::reason(ArtworkStatus::MISSING, $stopped, null, null, null, false)['reason']);
    }

    public function testCountsAndTexts(): void
    {
        self::assertSame(['total' => 0, 'missingData' => 0, 'approval' => 0, 'approvalExpired' => 0, 'light' => 'green', 'handledByOrdo' => false], CustomerServiceRules::counts([]));
        self::assertSame(['total' => 3, 'missingData' => 2, 'approval' => 0, 'approvalExpired' => 1, 'light' => 'red', 'handledByOrdo' => false],
            CustomerServiceRules::counts(['reminders_exhausted', 'approval_expired', 'reminders_exhausted']));
        self::assertSame(['total' => 1, 'missingData' => 0, 'approval' => 0, 'approvalExpired' => 1, 'light' => 'red', 'handledByOrdo' => true],
            CustomerServiceRules::counts(['approval_expired'], true));
        self::assertSame('next.cs.approval_expired', CustomerServiceRules::nextActionKey('approval_expired'));
    }
}
