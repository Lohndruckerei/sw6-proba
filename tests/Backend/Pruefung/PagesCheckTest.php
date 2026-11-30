<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\QuickCheck\PagesCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Seiten gegen Motive, Seiten je Motiv und Stückzahl (KONZEPT 2.3, M1–M5).
 */
final class PagesCheckTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int, int, int, string, string|null, list<int>}>
     */
    public static function cases(): iterable
    {
        // Seiten, Motive, Stück je Motiv, Menge, Seiten je Motiv → Modus, Regel/Status, Aufteilung
        yield '1 Seite, 1 Motiv' => [1, 1, 5, 5, 1, 'match', 'pages.count:ok', [5]];
        yield '3 Seiten, 3 Motive' => [3, 3, 10, 30, 1, 'match', 'pages.count:ok', [10, 10, 10]];
        yield '3 Seiten, 30 Stück' => [3, 1, 30, 30, 1, 'even', 'pages.count:warning', [10, 10, 10]];
        yield '3 Seiten, 7 Stück' => [3, 1, 7, 7, 1, 'manual', 'pages.count:warning', []];
        yield '1 Seite, 3 Motive' => [1, 3, 5, 15, 1, 'single', 'pages.count:warning', [15]];
        yield '4/4, 1 Seite' => [1, 1, 500, 500, 2, 'ask', 'pages.sides:warning', []];
        yield '4/4, 2 Seiten (VS+RS)' => [2, 1, 500, 500, 2, 'match', 'pages.count:ok', [500]];
        yield '4/4, 4 Seiten, 2 Motive' => [4, 2, 250, 500, 2, 'match', 'pages.count:ok', [250, 250]];
        yield '4/4, 3 Seiten' => [3, 1, 10, 10, 2, 'ask', 'pages.sides:warning', []];
        yield '4/4, 4 Seiten bei 1 Motiv' => [4, 1, 10, 10, 2, 'even', 'pages.count:warning', [5, 5]];
    }

    /**
     * @param list<int> $suggestion
     */
    #[DataProvider('cases')]
    public function testModes(int $pages, int $motifs, int $perMotif, int $quantity, int $sides, string $mode, ?string $rule, array $suggestion): void
    {
        [$result, $check] = (new PagesCheck())->check(
            [['uploadId' => str_repeat('a', 32), 'pageCount' => $pages]],
            ['motifs' => $motifs, 'perMotif' => $perMotif, 'quantity' => $quantity, 'sides' => $sides],
            'de-DE'
        );
        self::assertSame($mode, $result['mode']);
        self::assertSame($rule, $check === null ? null : $check['key'] . ':' . $check['status']);
        self::assertSame($suggestion, array_column($result['suggestion'], 'quantity'));
        if ($sides === 2 && $result['suggestion'] !== []) {
            self::assertSame(array_values(array_filter(range(1, $pages), static fn (int $p): bool => $p % 2 === 1)), array_column($result['suggestion'], 'page'), 'nur Vorderseiten');
            self::assertSame($quantity, array_sum(array_column($result['suggestion'], 'quantity')), 'Summe = Stückzahl');
        }
        if ($mode === 'ask') {
            self::assertSame(['back_blank', 'back_same', 'upload_more'], array_column($result['question']['answers'], 'key'));
        }
    }

    public function testCountsPagesOverAllFiles(): void
    {
        [$result] = (new PagesCheck())->check(
            [['uploadId' => str_repeat('a', 32), 'pageCount' => 2], ['uploadId' => str_repeat('b', 32), 'pageCount' => 1]],
            ['motifs' => 3, 'perMotif' => 4, 'quantity' => 12, 'sides' => 1],
            'de-DE'
        );
        self::assertSame(['match', 3], [$result['mode'], $result['total']]);
        self::assertSame([str_repeat('a', 32), str_repeat('a', 32), str_repeat('b', 32)], array_column($result['suggestion'], 'uploadId'));
    }
}
