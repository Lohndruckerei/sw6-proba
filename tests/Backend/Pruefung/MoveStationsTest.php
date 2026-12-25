<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Station\StationRules;
use PHPUnit\Framework\TestCase;

final class MoveStationsTest extends TestCase
{
    public function testOnlyInboxAndCheckStationsAreMoveTargets(): void
    {
        $byType = [
            'proba.inbox' => [['id' => 'i']], 'proba.check' => [['id' => 'c1'], ['id' => 'c2']],
            'proba.customer' => [['id' => 'k']], 'proba.release' => [['id' => 'r']],
            'list:ld.proba.workspace/pruefung' => [['id' => 'l'], ['id' => 'c1']],
        ];

        self::assertSame(['i', 'c1', 'c2', 'l'], StationRules::moveStations(static fn (string $type): array => $byType[$type] ?? []));
    }

    public function testMoveListsAreInboxAndCheck(): void
    {
        self::assertSame(['list:ld.proba.workspace/eingang', 'list:ld.proba.workspace/pruefung'], StationRules::moveListTypes());
    }

    public function testOnlyInboxAndCheckAcceptAMove(): void
    {
        self::assertTrue(StationRules::acceptsMoveType('proba.check'));
        self::assertTrue(StationRules::acceptsMoveType('list:ld.proba.workspace/eingang'));
        self::assertTrue(StationRules::acceptsMoveType('list:ld.proba.workspace/pruefung'));
        self::assertFalse(StationRules::acceptsMoveType('list:ld.proba.workspace/archiv'));
        self::assertFalse(StationRules::acceptsMoveType('proba.release'));
    }

    public function testPositionInCheckDoesNotMoveToCheckAgain(): void
    {
        $here = ['state' => 'artwork_check', 'onHold' => false];
        self::assertTrue(StationRules::liesInCheck('manual_review', $here));
        self::assertTrue(StationRules::liesInCheck('missing', ['state' => 'awaiting_artwork']));
        // angehalten (z. B. beim Kundenservice) oder schon weiter: zurückschieben bleibt möglich
        self::assertFalse(StationRules::liesInCheck('manual_review', ['state' => 'artwork_check', 'onHold' => true]));
        self::assertFalse(StationRules::liesInCheck('manual_review', ['state' => 'on_hold']));
        self::assertFalse(StationRules::liesInCheck('released', ['state' => 'released']));
        self::assertFalse(StationRules::liesInCheck('awaiting_approval', ['state' => 'awaiting_approval']));
    }
}
