<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Workflow\ArtworkTriage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Einordnung ohne Tiefenprüfung (K3, Q7) gegen die Schnellprüfungen der Vertrags-Beispielfälle.
 */
final class ArtworkTriageTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../docs/contract/fixtures/upload/';

    /**
     * @return iterable<string, array{string|null, string, string}>
     */
    public static function cases(): iterable
    {
        yield 'kein Datencheck, alles ok' => ['none', 'pdf-ok', 'approved'];
        yield 'mit Datencheck' => ['check', 'pdf-ok', 'manual_review'];
        yield 'Übernahme offener Daten' => ['takeover', 'pdf-ok', 'in_work'];
        yield 'ohne Mensura' => [null, 'pdf-ok', 'manual_review'];
        yield 'Beschnitt fehlt' => ['none', 'pdf-ohne-beschnitt-rgb', 'manual_review'];
        yield 'Aufteilung offen' => ['none', 'pdf-3-seiten-30-stueck', 'manual_review'];
        yield 'Kontur unklar' => ['none', 'pdf-freiform-konturfarbe-unklar', 'manual_review'];
        yield 'Kontur fehlt' => ['none', 'pdf-freiform-ohne-kontur', 'manual_review'];
        yield 'Bild, Beschnitt ergänzt' => ['none', 'jpg-aufloesung-gering', 'manual_review'];
        yield 'EPS nicht prüfbar' => ['none', 'eps-ohne-vorschau', 'manual_review'];
        yield 'Rückseite fehlt' => ['none', 'pdf-4-4-nur-vorderseite', 'manual_review'];
    }

    #[DataProvider('cases')]
    public function testDecision(?string $checkOption, string $fixture, string $expected): void
    {
        $quickCheck = json_decode((string) file_get_contents(self::FIXTURES . $fixture . '.json'), true)['quickCheck'];
        self::assertSame($expected, ArtworkTriage::decide($checkOption, $quickCheck)['status']);
    }

    public function testConfirmedCustomerApprovalDoesNotBlock(): void
    {
        $quickCheck = json_decode((string) file_get_contents(self::FIXTURES . 'pdf-ok.json'), true)['quickCheck'];
        $quickCheck['results'][] = ['key' => 'color.space', 'status' => 'warning', 'message' => 'RGB', 'customerApproval' => true];
        self::assertSame('approved', ArtworkTriage::decide('none', $quickCheck)['status']);
        $quickCheck['results'][] = ['key' => 'format.ratio', 'status' => 'warning', 'message' => 'Verhältnis'];
        self::assertSame('manual_review', ArtworkTriage::decide('none', $quickCheck)['status']);
    }
}
