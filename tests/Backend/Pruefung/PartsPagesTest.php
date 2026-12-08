<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\QuickCheck\PartsPages;
use PHPUnit\Framework\TestCase;

/**
 * Seitenfrage bei mehreren Teilen (p25-1 a): aus den Gesamtseiten über alle Teile, Antwort zählt nur an Teil a
 * (uploadIds[0]); eine Datei wie bisher.
 */
final class PartsPagesTest extends TestCase
{
    private const A = '0190d4e5f60718293a4b5c6d7e8f0001';
    private const B = '0190d4e5f60718293a4b5c6d7e8f0002';
    private const C = '0190d4e5f60718293a4b5c6d7e8f0003';

    /** Seitenstand je Datei, wie die Schnellprüfung ihn je Upload ablegt (4/4, ein Motiv: erwartet 2 Seiten) */
    private static function file(string $id, int $pageCount, int $motifs = 1): array
    {
        $expected = $motifs * 2;
        $asks = $pageCount < $expected || $pageCount % 2 === 1;

        return ['uploadId' => $id, 'pageCount' => $pageCount, 'pages' => [
            'total' => $pageCount, 'sides' => 2, 'motifs' => $motifs, 'expected' => $expected, 'mode' => $asks ? 'ask' : 'match',
            'question' => $asks ? ['key' => 'pages.sides', 'text' => 'Rückseite fehlt?', 'answers' => [['key' => 'back_blank'], ['key' => 'back_same'], ['key' => 'upload_more']]] : null,
        ]];
    }

    public function testFrontAndBackAsTwoPartsAskNothing(): void
    {
        self::assertNull(PartsPages::question([self::file(self::A, 1), self::file(self::B, 1)]), '4/4: Vorder- und Rückseite als zwei Teile mit je 1 Seite');
        self::assertFalse(PartsPages::open(null, []));
        self::assertNull(PartsPages::question([self::file(self::A, 2, 2), self::file(self::B, 2, 2)]), 'zwei Motive, je Teil VS+RS');
    }

    public function testOddTotalAsksAtPartA(): void
    {
        $question = PartsPages::question([self::file(self::A, 1), self::file(self::B, 2)]);
        self::assertNotNull($question, '4/4 mit 1 + 2 Seiten: 3 Seiten, ungerade');
        self::assertSame(self::A, $question['uploadId'], 'Frage an Teil a');
        self::assertSame('pages.sides', $question['question']['key']);
        self::assertNotNull(PartsPages::question([self::file(self::A, 2), self::file(self::B, 1)]), 'Teil a ohne eigene Frage: Wortlaut von Teil b');

        self::assertTrue(PartsPages::open($question, []));
        self::assertFalse(PartsPages::open($question, [['uploadId' => self::A, 'key' => 'pages.sides', 'answer' => 'back_blank']]), 'Antwort an Teil a');
        self::assertTrue(PartsPages::open($question, [['uploadId' => self::B, 'key' => 'pages.sides', 'answer' => 'back_blank']]), 'Antwort an Teil b zählt nicht (z. B. nach dem Umsortieren)');
        self::assertTrue(PartsPages::open($question, [['uploadId' => self::C, 'key' => 'pages.sides', 'answer' => 'back_blank']]), 'fremder Upload zählt nicht');

        self::assertTrue(PartsPages::validAnswer($question, ['uploadId' => self::A, 'key' => 'pages.sides', 'answer' => 'back_same']));
        self::assertFalse(PartsPages::validAnswer($question, ['uploadId' => self::B, 'key' => 'pages.sides', 'answer' => 'back_same']), 'an Teil b: 422');
        self::assertFalse(PartsPages::validAnswer($question, ['uploadId' => self::A, 'key' => 'pages.sides', 'answer' => 'egal']));
        self::assertFalse(PartsPages::validAnswer($question, ['uploadId' => self::A, 'key' => 'pages.count', 'answer' => 'back_same']));
        self::assertFalse(PartsPages::validAnswer(null, ['uploadId' => self::A, 'key' => 'pages.sides', 'answer' => 'back_same']), 'keine Frage: keine Antwort');

        $three = PartsPages::question([self::file(self::A, 1), self::file(self::B, 1), self::file(self::C, 1)]);
        self::assertSame(self::A, $three['uploadId'] ?? null, '4/4 mit drei 1-seitigen Teilen: Frage an Teil a');

        $rows = [['uploadId' => self::A, 'key' => 'pages.sides', 'answer' => 'back_blank'], ['uploadId' => self::B, 'key' => 'pages.sides', 'answer' => 'back_same'], 'kaputt'];
        self::assertSame([$rows[0]], PartsPages::keep($rows, [self::A, self::B]), 'bei der Bestellung nur die Antwort an Teil a');
        self::assertSame([$rows[1]], PartsPages::keep($rows, [self::B]), 'eine Datei: ihre Antwort');
    }

    public function testSingleFileUnchanged(): void
    {
        $question = PartsPages::question([self::file(self::A, 1)]);
        self::assertSame(self::A, $question['uploadId']);
        self::assertNull(PartsPages::question([self::file(self::A, 2)]));
        self::assertNull(PartsPages::question([]));
        self::assertTrue(PartsPages::asks(2, 1, 2));
        self::assertFalse(PartsPages::asks(1, 1, 1), 'einseitig fragt nie');
    }

    public function testCartViewQuestionOnlyAtPartA(): void
    {
        $view = static fn (array $f): array => ['id' => $f['uploadId'], 'pages' => $f['pages']];
        $files = [self::file(self::A, 1), self::file(self::B, 1)];
        $uploads = PartsPages::viewUploads(array_map($view, $files), PartsPages::question($files));
        self::assertSame([null, null], array_column(array_column($uploads, 'pages'), 'question'), 'keine Frage an den Teilen');
        self::assertSame(['match', 'match'], array_column(array_column($uploads, 'pages'), 'mode'));

        $files = [self::file(self::A, 1), self::file(self::B, 2)];
        $uploads = PartsPages::viewUploads(array_map($view, $files), PartsPages::question($files));
        self::assertSame('pages.sides', $uploads[0]['pages']['question']['key']);
        self::assertNull($uploads[1]['pages']['question']);

        $one = [$view(self::file(self::A, 1))];
        self::assertSame($one, PartsPages::viewUploads($one, null), 'eine Datei unverändert');
    }

    /** Teil wie im Warenkorb bzw. bei der Bestellung: je Datei geprüft, also mit pages.sides je Teil */
    private static function checked(string $id, int $pageCount): array
    {
        $file = self::file($id, $pageCount);
        $results = [['key' => 'file.type', 'status' => CheckResult::OK]];
        if ($file['pages']['question'] !== null) {
            $results[] = ['key' => 'pages.sides', 'status' => CheckResult::WARNING, 'message' => 'Sie haben beidseitigen Druck gewählt, die Datei hat aber nur 1 Seite.'];
        }
        $file['pages']['quantity'] = 10;
        $file['pages']['perMotif'] = 10;

        return ['uploadId' => $id, 'pageCount' => $pageCount, 'analysis' => ['pages' => $file['pages']],
            'quickCheck' => ['status' => CheckResult::worst(array_column($results, 'status')), 'results' => $results], 'quickCheckStatus' => CheckResult::worst(array_column($results, 'status'))];
    }

    public function testPageResultsOverAllPartsOnlyAtPartA(): void
    {
        $keys = static fn (array $f): array => array_column($f['quickCheck']['results'], 'key');
        $parts = PartsPages::recheck([self::checked(self::A, 1), self::checked(self::B, 1)], 'de-DE');
        self::assertNotContains('pages.sides', $keys($parts[0]), '4/4 Vorder- und Rückseite: keine Seitenwarnung an a');
        self::assertNotContains('pages.sides', $keys($parts[1]), '… und nicht an b');
        self::assertContains('pages.count', $keys($parts[0]), 'Ergebnis über alle Teile an a (2 Seiten passen)');
        self::assertSame([CheckResult::OK, CheckResult::OK], [$parts[0]['quickCheck']['status'], $parts[1]['quickCheck']['status']], 'Status neu: ok');
        self::assertSame([CheckResult::OK, CheckResult::OK], array_column($parts, 'quickCheckStatus'));
        self::assertSame([2, null, null], [$parts[0]['analysis']['pages']['total'], $parts[0]['analysis']['pages']['question'], $parts[1]['analysis']['pages']['question']]);

        $parts = PartsPages::recheck([self::checked(self::A, 1), self::checked(self::B, 1), self::checked(self::C, 1)], 'de-DE');
        self::assertContains('pages.sides', $keys($parts[0]), 'drei Seiten bei 4/4: Warnung über alle Teile an a');
        self::assertSame(CheckResult::WARNING, $parts[0]['quickCheck']['status']);
        self::assertSame([[], []], [array_intersect(['pages.sides', 'pages.count'], $keys($parts[1])), array_intersect(['pages.sides', 'pages.count'], $keys($parts[2]))], 'an b und c keine Seitenergebnisse');
        self::assertSame([CheckResult::OK, CheckResult::OK], [$parts[1]['quickCheck']['status'], $parts[2]['quickCheck']['status']]);
        self::assertSame('pages.sides', $parts[0]['analysis']['pages']['question']['key']);

        $one = [self::checked(self::A, 1)];
        self::assertSame($one, PartsPages::recheck($one, 'de-DE'), 'eine Datei unverändert');
    }
}
