<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Account\CustomerApprovalService;
use Lohndruckerei\Proba\Service\Account\CustomerScope;
use PHPUnit\Framework\TestCase;

/**
 * Eine Kundenprüfung für Kundenkonto und Partnerportal (INTEGRATION.md 3.1), Filter und Reihenfolge der Freigabeliste.
 */
final class CustomerScopeTest extends TestCase
{
    public function testIds(): void
    {
        $a = str_repeat('a', 32);
        self::assertSame([$a, str_repeat('b', 32)], CustomerScope::ids([$a, strtoupper($a), str_repeat('B', 32), 'kurz', null, 5, '']));
        self::assertSame([], CustomerScope::ids([]));
    }

    public function testStateFilter(): void
    {
        self::assertTrue(CustomerApprovalService::matches('open', 'open'));
        self::assertFalse(CustomerApprovalService::matches('approved', 'open'));
        self::assertTrue(CustomerApprovalService::matches('approved', 'decided'));
        self::assertTrue(CustomerApprovalService::matches('rejected', 'decided'));
        self::assertFalse(CustomerApprovalService::matches('expired', 'decided'));
        self::assertTrue(CustomerApprovalService::matches('expired', 'all'));
        self::assertFalse(CustomerApprovalService::matches('superseded', 'all'), 'überholte fehlen immer');
    }

    public function testOrder(): void
    {
        $rows = [
            ['state' => 'approved', 'expiresAt' => '2026-12-10T00:00:00+01:00', 'decidedAt' => '2026-12-01T09:00:00+01:00'],
            ['state' => 'open', 'expiresAt' => '2026-12-20T00:00:00+01:00', 'decidedAt' => null],
            ['state' => 'rejected', 'expiresAt' => '2026-12-11T00:00:00+01:00', 'decidedAt' => '2026-12-01T11:00:00+01:00'],
            ['state' => 'open', 'expiresAt' => '2026-12-05T00:00:00+01:00', 'decidedAt' => null],
        ];
        usort($rows, [CustomerApprovalService::class, 'compare']);
        self::assertSame(['open 05', 'open 20', 'rejected', 'approved'], array_map(
            static fn (array $r): string => $r['state'] === 'open' ? 'open ' . substr($r['expiresAt'], 8, 2) : $r['state'],
            $rows
        ));
    }
}
