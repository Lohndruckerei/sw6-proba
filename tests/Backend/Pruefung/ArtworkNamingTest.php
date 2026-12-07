<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Naming\ArtworkNaming;
use PHPUnit\Framework\TestCase;

/**
 * Nummernschema Stand 2 (Store-API 0.9 (2), Admin-API 0.13, Übergabe 1.8): Grundnummer, interner Name, Dateinamen,
 * Suche und die Felder in den Ereignissen.
 */
final class ArtworkNamingTest extends TestCase
{
    public function testBaseNumberFromOrderNumberAndTopLevelPosition(): void
    {
        self::assertSame('270001 - 1', ArtworkNaming::baseNumber('270001', 1));
        self::assertSame('270001', ArtworkNaming::baseNumber('270001', null), 'ohne Position nur die Bestellnummer');
        self::assertNull(ArtworkNaming::baseNumber('', 1));
        self::assertNull(ArtworkNaming::positionIndex(0));
        self::assertNull(ArtworkNaming::positionIndex(null));
        self::assertSame(3, ArtworkNaming::positionIndex('3'));

        $items = [
            'a' => ['parentId' => null, 'position' => 1],
            'b' => ['parentId' => null, 'position' => 2],
            'c' => ['parentId' => 'b', 'position' => 1], // Kindposition: oberster Elternteil zählt
            'd' => ['parentId' => 'c', 'position' => 7],
        ];
        self::assertSame(1, ArtworkNaming::topPosition('a', $items));
        self::assertSame(2, ArtworkNaming::topPosition('c', $items));
        self::assertSame(2, ArtworkNaming::topPosition('d', $items));
        self::assertNull(ArtworkNaming::topPosition('x', $items));
    }

    public function testInternalNameVersionFromTwoPartOnlyWithSeveralFiles(): void
    {
        self::assertSame('270001 - 1', ArtworkNaming::internalName('270001 - 1', 1));
        self::assertSame('270001 - 1-2', ArtworkNaming::internalName('270001 - 1', 2));
        self::assertSame('270001 - 1-2_a', ArtworkNaming::internalName('270001 - 1', 2, 'a'));
        self::assertSame('270001 - 1_b', ArtworkNaming::internalName('270001 - 1', 1, 'b'));
        self::assertSame('FG_270001 - 1-2', ArtworkNaming::internalName('270001 - 1', 2, null, 'FG'));
        self::assertSame('a', ArtworkNaming::partKey(0));
        self::assertSame('d', ArtworkNaming::partKey(3));
        self::assertSame(1, ArtworkNaming::partIndex('b'));
        self::assertNull(ArtworkNaming::partIndex('B'));
    }

    public function testFileNames(): void
    {
        self::assertSame('FG_270001 - 1.pdf', ArtworkNaming::proofFileName('270001 - 1', 1));
        self::assertSame('FG_270001 - 1-3.pdf', ArtworkNaming::proofFileName('270001 - 1', 3));
        self::assertSame('270001 - 1_Auftragsblatt.pdf', ArtworkNaming::jobSheetFileName('270001 - 1'));
        self::assertSame('270001 - 1.pdf', ArtworkNaming::handoverFileName('270001 - 1', null, 'PDF'));
        self::assertSame('270001 - 1_b.pdf', ArtworkNaming::handoverFileName('270001 - 1', 'b', 'pdf'));
        self::assertSame('AB12 - 1.tif', ArtworkNaming::fileName('A/B:1*2 - 1', 'tif'), 'verbotene Zeichen fallen weg');
        self::assertSame('pdf', ArtworkNaming::extension('Mein Logo.PDF'));
        self::assertSame('jpg', ArtworkNaming::extension('ohne-endung', 'jpg'));
        self::assertNull(ArtworkNaming::extension('ohne-endung', 'other'));
    }

    public function testFieldsForEvents(): void
    {
        self::assertSame(
            ['internalName' => 'FG_270001 - 1-2', 'baseNumber' => '270001 - 1', 'kind' => 'FG', 'version' => 2, 'part' => null],
            ArtworkNaming::fields('270001 - 1', 2, null, 'FG'),
        );
        self::assertSame(
            ['baseNumber' => '270001 - 1', 'internalName' => '270001 - 1-3', 'kind' => null, 'version' => 3, 'part' => null],
            ArtworkNaming::eventValues(['id' => 'x', 'versionNumber' => 3], '270001 - 1'),
        );
        self::assertSame(['baseNumber' => '270001 - 1'], ArtworkNaming::eventValues(['id' => 'x'], '270001 - 1'));
        self::assertSame(['baseNumber' => null], ArtworkNaming::eventValues(['versionNumber' => 2], null));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function terms(): iterable
    {
        yield 'mit Leerzeichen' => ['270001 - 1', ['270001 - 1', '270001 - 1']];
        yield 'ohne Leerzeichen' => ['270001-1', ['270001-1', '270001 - 1']];
        yield 'nur Leerzeichen' => ['270001 1', ['270001 1', '270001 - 1']];
        yield 'mit Präfix und Version' => ['FG_270001 - 1-2', ['FG_270001 - 1-2', '270001 - 1']];
        yield 'mit Version und Teil' => ['270001 - 1-2_a', ['270001 - 1-2_a', '270001 - 1']];
        yield 'zwei Lesarten' => ['270001-1-2', ['270001-1-2', '270001-1 - 2', '270001 - 1']];
        yield 'Präfix ohne Position' => ['REKLA2_270001', ['REKLA2_270001', '270001']];
        yield 'nur Bestellnummer' => ['270001', ['270001']];
    }

    /**
     * @param list<string> $expected Grundnummern der Kandidaten
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('terms')]
    public function testSearchFindsBaseNumberWithAndWithoutSpacesPrefixVersion(string $term, array $expected): void
    {
        $bases = array_column(ArtworkNaming::searchCandidates($term), 'baseNumber');
        self::assertSame(array_values(array_unique($expected)), $bases);
    }
}
