<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Service\Move\MoveRules;
use PHPUnit\Framework\TestCase;

final class MoveRulesTest extends TestCase
{
    public function testFurtherPositionsStartANewReviewRound(): void
    {
        self::assertSame(ArtworkStatus::MANUAL_REVIEW, MoveRules::statusAfterMove(ArtworkStatus::RELEASED, CheckOption::CHECK));
        self::assertSame(ArtworkStatus::IN_WORK, MoveRules::statusAfterMove(ArtworkStatus::APPROVED, CheckOption::TAKEOVER));
        self::assertSame(ArtworkStatus::MISSING, MoveRules::statusAfterMove(ArtworkStatus::MISSING, null), 'fehlende Daten bleiben fehlend');
        self::assertSame(ArtworkStatus::CHECKING, MoveRules::statusAfterMove(ArtworkStatus::CHECKING, null));
    }

    public function testLabelWithAndWithoutReason(): void
    {
        $state = MoveRules::record(['moveId' => 'm1', 'fromWorkspaceName' => 'Produktion', 'userName' => 'Sepp'], ArtworkStatus::RELEASED, ArtworkStatus::MANUAL_REVIEW, 'v1', '2026-12-25T10:00:00+01:00');
        self::assertSame('von Produktion, Sepp', MoveRules::label($state));
        $state = ['reason' => 'Material fehlt', 'text' => 'Folie 3 mm'] + $state;
        self::assertSame('von Produktion, Sepp: Material fehlt – Folie 3 mm', MoveRules::label($state));
        self::assertNull(MoveRules::label(['undoneAt' => 'x'] + $state));
        self::assertNull(MoveRules::label(null));
    }

    public function testCustomerSeesThePreviousStatusOnlyWhileFrozenAndActive(): void
    {
        $state = MoveRules::record(['moveId' => 'm1'], ArtworkStatus::RELEASED, ArtworkStatus::MANUAL_REVIEW, 'v1', 'now');
        self::assertSame(ArtworkStatus::RELEASED, MoveRules::customerStatus(ArtworkStatus::MANUAL_REVIEW, $state, true));
        self::assertSame(ArtworkStatus::MANUAL_REVIEW, MoveRules::customerStatus(ArtworkStatus::MANUAL_REVIEW, $state, false));
        self::assertSame(ArtworkStatus::APPROVED, MoveRules::customerStatus(ArtworkStatus::APPROVED, ['closedAt' => 'x'] + $state, true));
        self::assertSame(ArtworkStatus::APPROVED, MoveRules::customerStatus(ArtworkStatus::APPROVED, null, true));
    }

    public function testUndoOnlyWhileNothingHappened(): void
    {
        $state = MoveRules::record(['moveId' => 'm1'], ArtworkStatus::RELEASED, ArtworkStatus::MANUAL_REVIEW, 'v1', 'now');
        self::assertNull(MoveRules::undoError($state, 'm1', ArtworkStatus::MANUAL_REVIEW, 'v1'));
        self::assertNotNull(MoveRules::undoError($state, 'm2', ArtworkStatus::MANUAL_REVIEW, 'v1'), 'andere Verschiebung');
        self::assertNotNull(MoveRules::undoError($state, 'm1', ArtworkStatus::APPROVED, 'v1'), 'inzwischen geprüft');
        self::assertNotNull(MoveRules::undoError($state, 'm1', ArtworkStatus::MANUAL_REVIEW, 'v2'), 'neue Datei');
        self::assertNotNull(MoveRules::undoError(['undoneAt' => 'x'] + $state, 'm1', ArtworkStatus::MANUAL_REVIEW, 'v1'));
    }
}
