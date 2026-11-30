<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Workflow\StatusChange;
use PHPUnit\Framework\TestCase;

/**
 * Ereignis proba.artwork.status_changed (Wunsch Ordo): Inhalt, wann es ein Wechsel ist, und dass kein Status an
 * ArtworkWorkflowService::setStatus() vorbei geschrieben wird (sonst fehlte das Ereignis).
 */
final class StatusChangeTest extends TestCase
{
    public function testValuesForUserChange(): void
    {
        $values = StatusChange::values('a1', 'l1', 'o1', ArtworkStatus::QUESTION, ArtworkStatus::MANUAL_REVIEW, 'Rückfrage an den Kunden', 'u1', null, 'Banner');

        self::assertSame([
            'id' => 'a1', 'lineItemId' => 'l1', 'lineItemLabel' => 'Banner', 'orderId' => 'o1',
            'status' => 'question', 'previousStatus' => 'manual_review', 'reason' => 'Rückfrage an den Kunden',
            'actor' => 'u1', 'actorType' => 'user',
        ], $values);
    }

    public function testInitialStatusBySystemOrCustomer(): void
    {
        $system = StatusChange::values('a1', 'l1', 'o1', ArtworkStatus::MISSING, null, null, null);
        self::assertNull($system['previousStatus']);
        self::assertSame(['system', 'system'], [$system['actor'], $system['actorType']]);

        $customer = StatusChange::values('a1', 'l1', 'o1', ArtworkStatus::APPROVED, null, str_repeat('x', 1200), null, 'c1');
        self::assertSame(['system', 'customer'], [$customer['actor'], $customer['actorType']]);
        self::assertSame(1000, mb_strlen($customer['reason']));
    }

    public function testOnlyRealChangesCount(): void
    {
        self::assertTrue(StatusChange::isChange(null, ArtworkStatus::MISSING));
        self::assertTrue(StatusChange::isChange(ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::APPROVED));
        self::assertFalse(StatusChange::isChange(ArtworkStatus::MANUAL_REVIEW, ArtworkStatus::MANUAL_REVIEW));
    }

    /**
     * Status von ld_proba_artwork wird nur in setStatus() geändert und beim Anlegen gesetzt (mit announceInitialStatus).
     */
    public function testNoStatusWriteBypassesSetStatus(): void
    {
        $src = \dirname(__DIR__, 3) . '/src';
        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            $relative = substr($file->getPathname(), \strlen($src) + 1);
            // Update der Position mit Status (nicht Version: artworkFileRepository)
            if (preg_match_all('/artworkRepository->update\(\[\[[^\]]*\'status\'\s*=>/s', $code, $m) > 0) {
                $offenders[$relative] = \count($m[0]);
            }
            // rohes SQL auf ld_proba_artwork.status
            if (preg_match('/UPDATE\s+`?ld_proba_artwork`?\s+SET[^;]*\bstatus\b/i', $code) === 1) {
                $offenders[$relative . ' (SQL)'] = 1;
            }
        }

        self::assertSame(['Service/Workflow/ArtworkWorkflowService.php' => 1], $offenders);

        $order = (string) file_get_contents($src . '/Service/Order/OrderArtworkService.php');
        self::assertStringContainsString('announceInitialStatus(', $order, 'erster Status beim Anlegen braucht das Ereignis');
    }
}
