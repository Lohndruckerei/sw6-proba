<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Workflow\ApprovalRules;
use PHPUnit\Framework\TestCase;

final class ChangedSinceApprovalTest extends TestCase
{
    public function testOnlyTheLastApprovedFileCounts(): void
    {
        $approval = static fn (?string $result, string $file, string $at): array => ['result' => $result, 'fileId' => $file, 'createdAt' => $at, 'decidedAt' => $at];
        $list = [$approval('approved', 'v1', '2026-01-01'), $approval('approved', 'v2', '2026-01-02'), $approval(null, 'v3', '2026-01-03')];

        self::assertNull(ApprovalRules::changedSinceApproval([], 'v1'));
        self::assertNull(ApprovalRules::changedSinceApproval($list, 'v2'));
        self::assertSame('v2', ApprovalRules::changedSinceApproval($list, 'v3')['fileId']);
    }
}
