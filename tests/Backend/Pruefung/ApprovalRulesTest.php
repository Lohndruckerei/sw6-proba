<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Service\Workflow\ApprovalRules;
use PHPUnit\Framework\TestCase;

/**
 * Druckfreigabe des Korrekturabzugs (Store-API 0.5.1): Zustand, Wortlaut und Hash gegen die Vertrags-Beispiele,
 * Hinweise, Checkliste, Prüfung der Entscheidung, Status nach „Ändern“ (Q25).
 */
final class ApprovalRulesTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../docs/contract/fixtures/approval/';

    public function testStatePrecedence(): void
    {
        $future = new \DateTimeImmutable('+1 day');
        $past = new \DateTimeImmutable('-1 day');
        $open = ArtworkStatus::AWAITING_APPROVAL;

        self::assertSame('open', ApprovalRules::state(null, null, $future, $open, 'f1', 'f1'));
        self::assertSame('expired', ApprovalRules::state(null, null, $past, $open, 'f1', 'f1'));
        self::assertSame('approved', ApprovalRules::state('approved', null, $past, ArtworkStatus::APPROVED, 'f1', 'f1'));
        self::assertSame('rejected', ApprovalRules::state('rejected', null, $future, ArtworkStatus::MANUAL_REVIEW, 'f2', 'f1'), 'entschieden vor überholt');
        self::assertSame('superseded', ApprovalRules::state(null, new \DateTimeImmutable(), $future, $open, 'f1', 'f1'), 'neuer Korrekturabzug');
        self::assertSame('superseded', ApprovalRules::state(null, null, $past, $open, 'f2', 'f1'), 'neue Version, überholt vor abgelaufen');
        self::assertSame('superseded', ApprovalRules::state(null, null, $future, ArtworkStatus::MANUAL_REVIEW, 'f1', 'f1'), 'Mitarbeiter hat den Stand geändert');
    }

    public function testApprovalTextMatchesContractFixtures(): void
    {
        $checked = 0;
        foreach (glob(self::FIXTURES . '*.json') ?: [] as $path) {
            $fixture = json_decode((string) file_get_contents($path), true, 512, \JSON_THROW_ON_ERROR);
            $text = ApprovalRules::approvalText((int) $fixture['proof']['version'], 'de-DE');
            self::assertSame($fixture['approvalText']['text'], $text['text'], basename($path));
            self::assertSame($fixture['approvalText']['hash'], $text['hash'], basename($path));
            self::assertSame(hash('sha256', $fixture['approvalText']['text']), $fixture['approvalText']['hash'], basename($path) . ': Hash-Regel');
            ++$checked;
        }
        self::assertGreaterThanOrEqual(6, $checked);

        $en = ApprovalRules::approvalText(2, 'en-GB');
        self::assertStringContainsString('version 2', $en['text']);
        self::assertSame(hash('sha256', $en['text']), $en['hash']);
    }

    public function testAcknowledgementsLikeFixture(): void
    {
        $quickCheck = ['results' => [
            ['key' => 'format.size', 'status' => 'ok', 'message' => 'Format passt.'],
            ['key' => 'image.resolution', 'status' => 'warning', 'customerApproval' => true, 'message' => 'Die Auflösung ist mit 30 dpi gering, das Bild wirkt aus der Nähe unscharf.'],
            ['key' => 'color.space', 'status' => 'warning', 'customerApproval' => true, 'message' => 'Die Datei ist in RGB angelegt. Farben können im Druck matter wirken als am Bildschirm.'],
            ['key' => 'pages.sides', 'status' => 'warning', 'customerApproval' => true, 'message' => 'x'],
        ]];
        $fixture = json_decode((string) file_get_contents(self::FIXTURES . 'offen-mit-hinweis.json'), true, 512, \JSON_THROW_ON_ERROR);

        $acks = ApprovalRules::acknowledgements($quickCheck, ['pages.sides'], 'de-DE');
        self::assertSame($fixture['acknowledgements'], $acks);
        self::assertSame([], ApprovalRules::acknowledgements($quickCheck, ['pages.sides', 'image.resolution', 'color.space'], 'de-DE'));

        $generic = ApprovalRules::acknowledgements(['results' => [['key' => 'pages.sides', 'status' => 'warning', 'customerApproval' => true, 'message' => 'm']]], [], 'de-DE');
        self::assertSame('Ich habe den Hinweis „Vorder- und Rückseite“ gelesen und möchte so drucken.', $generic[0]['text']);
    }

    public function testChecksInCustomerLanguage(): void
    {
        $checks = ApprovalRules::checks(['results' => [
            ['key' => 'format.size', 'status' => 'ok', 'message' => 'passt'],
            ['key' => 'color.space', 'status' => 'warning', 'message' => 'RGB'],
            ['key' => 'cut.contour', 'status' => 'not_checked', 'message' => 'später'],
            ['key' => 'bleed.present', 'status' => 'error', 'message' => 'fehlt'],
        ]], 'de-DE');

        self::assertSame([
            ['label' => 'Endformat', 'status' => 'ok', 'text' => null],
            ['label' => 'Farbraum', 'status' => 'warning', 'text' => 'RGB'],
            ['label' => 'Beschnitt', 'status' => 'warning', 'text' => 'fehlt'],
        ], $checks);
    }

    public function testValidateDecision(): void
    {
        $hash = str_repeat('a', 64);
        self::assertSame('PROBA__DECISION_INVALID', ApprovalRules::validate(['decision' => 'maybe'], $hash, [], true)[1]);
        self::assertSame('PROBA__APPROVAL_TEXT_CHANGED', ApprovalRules::validate(['decision' => 'approve', 'approvalTextHash' => str_repeat('b', 64)], $hash, [], true)[1]);
        $missing = ApprovalRules::validate(['decision' => 'approve', 'approvalTextHash' => $hash, 'acknowledgements' => [['key' => 'color.space']]], $hash, ['color.space', 'image.resolution'], true);
        self::assertSame([422, 'PROBA__APPROVAL_MISSING', 'link.approval_missing', ['keys' => ['image.resolution']]], $missing);
        self::assertNull(ApprovalRules::validate(['decision' => 'approve', 'approvalTextHash' => $hash, 'acknowledgements' => [['key' => 'color.space']]], $hash, ['color.space'], true));

        self::assertSame('PROBA__COMMENT_REQUIRED', ApprovalRules::validate(['decision' => 'reject', 'comment' => '  '], $hash, [], true)[1]);
        self::assertNull(ApprovalRules::validate(['decision' => 'reject', 'comment' => 'Logo größer'], $hash, [], true));
        self::assertNull(ApprovalRules::validate(['decision' => 'reject', 'uploadId' => 'u1'], $hash, [], true));
        self::assertSame('PROBA__UPLOAD_NOT_ALLOWED', ApprovalRules::validate(['decision' => 'reject', 'uploadId' => 'u1', 'comment' => 'x'], $hash, [], false)[1]);
    }

    public function testStatusAfterDecline(): void
    {
        self::assertSame(ArtworkStatus::IN_WORK, ApprovalRules::statusAfterDecline(CheckOption::TAKEOVER));
        self::assertSame(ArtworkStatus::MANUAL_REVIEW, ApprovalRules::statusAfterDecline(CheckOption::CHECK));
        self::assertSame(ArtworkStatus::MANUAL_REVIEW, ApprovalRules::statusAfterDecline(null));
    }
}
