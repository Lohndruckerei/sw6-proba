<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Account\AccountRules;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use PHPUnit\Framework\TestCase;

/**
 * Versionshistorie im Kundenkonto (Store-API 0.9 (3)) gegen das Beispiel fixtures/account/versionen-mehrere-dateien.json.
 */
final class VersionHistoryTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../../../docs/contract/fixtures/account/versionen-mehrere-dateien.json';

    public function testMatchesContractExample(): void
    {
        $item = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR)['items'][0];
        $lineItemId = $item['orderLineItemId'];
        $parts = VersionParts::build([
            ['uploadId' => 'u1', 'fileName' => 'vorderseite.pdf', 'pageCount' => 1],
            ['uploadId' => 'u2', 'fileName' => 'rueckseite.pdf', 'pageCount' => 1],
        ]);
        $files = [
            ['id' => '0190d4e5f60718293a4b5c6d7e8fb091', 'versionNumber' => 1, 'fileName' => 'alu-schild.pdf', 'parts' => null,
                'uploadedAt' => '2026-12-05T17:40:00+01:00', 'source' => 'customer', 'status' => 'superseded', 'approvedAt' => null, 'approvedBy' => null, 'proof' => false],
            ['id' => '0190d4e5f60718293a4b5c6d7e8fb092', 'versionNumber' => 2, 'fileName' => 'vorderseite.pdf', 'parts' => $parts,
                'uploadedAt' => '2026-12-06T10:15:00+01:00', 'source' => 'customer', 'status' => 'current', 'approvedAt' => '2026-12-06T11:02:00+01:00', 'approvedBy' => 'customer', 'proof' => true],
        ];

        $versions = AccountRules::versions($files, '0190d4e5f60718293a4b5c6d7e8fb092', '270001 - 1', '0190d4e5f60718293a4b5c6d7e8fb092',
            '/store-api/ld-proba/account/line-item/' . $lineItemId . '/approval/file');

        self::assertSame($item['versions'], $versions);
        self::assertSame($item['currentFile']['parts'], VersionParts::customerView($parts, '270001 - 1', 2));
    }

    public function testStatesAndHiddenStaffDrafts(): void
    {
        $file = static fn (string $id, int $n, string $status, string $source = 'customer', ?string $approvedAt = null, bool $proof = false): array => [
            'id' => $id, 'versionNumber' => $n, 'fileName' => $id . '.pdf', 'parts' => null, 'uploadedAt' => null, 'source' => $source,
            'status' => $status, 'approvedAt' => $approvedAt, 'approvedBy' => null, 'proof' => $proof];
        $versions = AccountRules::versions([
            $file('v1', 1, 'superseded'),
            $file('v2', 2, 'superseded', 'staff'),                 // verworfener Zwischenstand: fehlt
            $file('v3', 3, 'superseded', 'staff', null, true),     // mit Korrekturabzug: bleibt
            $file('v4', 4, 'current'),
            $file('v5', 5, 'rejected'),                            // Datentausch abgelehnt
            $file('v6', 6, 'requested'),
        ], 'v4', '270001 - 2', null, null);

        self::assertSame(['v6', 'v5', 'v4', 'v3', 'v1'], array_column($versions, 'versionId'));
        self::assertSame(['requested', 'declined', 'current', 'replaced', 'replaced'], array_column($versions, 'state'));
        self::assertSame('270001 - 2-6', $versions[0]['internalName']);
        self::assertSame('270001 - 2', $versions[4]['internalName']);
        self::assertSame([null], array_values(array_unique(array_column($versions, 'proofUrl'))));
    }
}
