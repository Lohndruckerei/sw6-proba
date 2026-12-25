<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Handover\JobSheet\JobSheetData;
use PHPUnit\Framework\TestCase;

/**
 * Inhalt des Auftragsblatts (uebergabe.md 4.1): Konfiguration, Seiten, Aufteilung, Antworten, Checkliste,
 * Kundenfreigaben; Liefertermin und Versandart nur bei Lieferanten.
 */
final class JobSheetDataTest extends TestCase
{
    public function testSupplierSheetInGerman(): void
    {
        $d = $this->build('supplier', 'de-DE');

        self::assertSame('Auftragsblatt Druckdaten', $d['title']);
        self::assertSame(['number' => '10064', 'date' => '30.11.2026', 'customer' => 'Beispiel GmbH – Anna Beispiel'], $d['order']);
        self::assertSame(['number' => 2, 'label' => 'Flyer A5', 'quantity' => 20], $d['position']);
        self::assertSame([
            ['label' => 'Endformat', 'value' => '148 × 210 mm'],
            ['label' => 'Motive', 'value' => '2'],
            ['label' => 'Stück je Motiv', 'value' => '10'],
            ['label' => 'Seiten je Motiv', 'value' => 'beidseitig'],
            ['label' => 'Schnitt', 'value' => 'Konturschnitt'],
            ['label' => 'Daten', 'value' => 'Mit Datenprüfung'],
            ['label' => 'farbigkeit', 'value' => '4-4'],
        ], $d['configuration']);
        self::assertSame([['page' => 1, 'trim' => '148 × 210 mm', 'bleed' => '2 mm'], ['page' => 2, 'trim' => '148 × 210 mm', 'bleed' => '1,5 mm']], $d['pages']);
        self::assertSame([['page' => 1, 'quantity' => 10], ['page' => 3, 'quantity' => 10]], $d['distribution']);
        self::assertSame([['question' => 'Vorder- und Rückseite', 'answer' => 'Rückseite gleich wie Vorderseite']], $d['answers']);
        self::assertSame('CutContour', $d['cutContourColor']);
        self::assertSame(['label' => 'Beschnitt', 'result' => 'Fehler', 'status' => 'error', 'done' => true, 'doneBy' => 'Jana Muster', 'note' => 'ergänzt'], $d['checklist'][1]);
        self::assertSame(['label' => 'Farbraum', 'wording' => 'RGB ok', 'at' => '29.11.2026 10:15', 'source' => 'Link'], $d['acknowledgements'][0]);
        self::assertSame('Lieferant: Druckerei Beispiel', $d['destination']);
        self::assertSame(['deliveryDate' => '04.12.2026', 'shippingMethod' => 'DHL Paket'], $d['supplier']);
        self::assertSame('Aufteilung je Seite', $d['labels']['distribution']);
    }

    public function testInternalSheetInEnglishHasNoDeliveryData(): void
    {
        $d = $this->build('opus', 'en-GB');
        self::assertSame('Job sheet artwork', $d['title']);
        self::assertSame('Internal production', $d['destination']);
        self::assertNull($d['supplier'], 'intern: Termin und Versand stehen auf dem Opus-Laufzettel');
        self::assertSame('2026-11-30', $d['order']['date']);
        self::assertSame('double-sided', $d['configuration'][3]['value']);
    }

    public function testStoredUtcTimesArePrintedInGermanTime(): void
    {
        $d = JobSheetData::build(['number' => '10064', 'date' => '2026-12-31T23:16:00+00:00'], [], [], [], [], [
            ['ruleKey' => 'color.space', 'wording' => 'RGB ok', 'acknowledgedAt' => '2026-07-01T08:15:00+00:00', 'source' => 'link'],
        ], ['target' => 'opus'], 'de-DE');

        self::assertSame('01.01.2027', $d['order']['date']);
        self::assertSame('01.07.2026 10:15', $d['acknowledgements'][0]['at']);
    }

    public function testNoPricesOrPurchaseDataOnTheSheet(): void
    {
        $d = JobSheetData::build([], ['options' => [
            'farbigkeit' => '4-4', 'purchasePrice' => 12.5, 'ekTotal' => 99, 'margin' => '30', 'unitPrice' => 3, 'Einkaufspreis' => 1,
            'materialCost' => 7, 'ek' => 2, 'surcharge' => 1, 'schnitt' => 'kontur',
        ]], [], [], [], [], ['target' => 'supplier'], 'de-DE');

        self::assertSame(['farbigkeit', 'schnitt'], array_column($d['configuration'], 'label'));
        $json = (string) json_encode($d);
        foreach (['purchase', 'Einkauf', 'margin', 'Price', 'Cost', '12.5', '99'] as $needle) {
            self::assertStringNotContainsStringIgnoringCase($needle, $json);
        }
        self::assertFalse(JobSheetData::confidential('werkstoff'));
        self::assertFalse(JobSheetData::confidential('ecken'));
    }

    public function testEmptyValuesAndFileName(): void
    {
        $d = JobSheetData::build([], [], [], [], [], [], ['target' => 'supplier'], 'de-DE');
        self::assertSame([], $d['configuration']);
        self::assertSame(['deliveryDate' => '–', 'shippingMethod' => '–'], $d['supplier']);
        self::assertNull($d['cutContourColor']);
        self::assertSame('10064 - 2_Auftragsblatt.pdf', JobSheetData::fileName('10064 - 2'));
        self::assertSame('A1 - 1_Auftragsblatt.pdf', JobSheetData::fileName('A/1 - 1'));
    }

    /**
     * @return array<string, mixed>
     */
    /** G-12: Material und lesbare Optionen statt technischer Schlüssel; Preise bleiben draußen */
    public function testMaterialAndReadableOptions(): void
    {
        $d = JobSheetData::build([], [
            'material' => 'Aluverbund 3 mm',
            'options' => ['farbigkeit' => '4-0', 'bohrung' => 'nein'],
            'optionRows' => [
                ['label' => 'Farbigkeit', 'value' => '4/0 einseitig', 'group' => 'farbigkeit'],
                ['label' => 'Lochbohrungen', 'value' => 'keine Bohrung', 'group' => 'bohrung'],
            ],
        ], [], [], [], [], ['target' => 'supplier'], 'de-DE');

        self::assertSame([
            ['label' => 'Material', 'value' => 'Aluverbund 3 mm'],
            ['label' => 'Farbigkeit', 'value' => '4/0 einseitig'],
            ['label' => 'Lochbohrungen', 'value' => 'keine Bohrung'],
        ], $d['configuration'], 'keine doppelten technischen Schlüssel');
    }

    private function build(string $target, string $locale): array
    {
        return JobSheetData::build(
            ['number' => '10064', 'date' => '2026-11-30T09:00:00+01:00', 'customerName' => 'Anna Beispiel', 'company' => 'Beispiel GmbH',
                'deliveryDate' => '2026-12-04T00:00:00+01:00', 'shippingMethod' => 'DHL Paket'],
            ['position' => 2, 'label' => 'Flyer A5', 'quantity' => 20, 'options' => ['farbigkeit' => '4-4', 'liste' => ['x']]],
            ['target' => ['widthMm' => 148, 'heightMm' => 210, 'motifs' => 2, 'perMotif' => 10, 'sides' => 2, 'cutType' => 'freeform', 'checkOption' => 'check'],
                'cutContourColor' => 'CutContour'],
            ['number' => 2, 'fileName' => 'flyer.pdf', 'pageCount' => 4,
                'pageList' => [['page' => 1, 'trimMm' => ['width' => 148, 'height' => 210], 'bleedMm' => ['top' => 2, 'right' => 2, 'bottom' => 2, 'left' => 2]],
                    ['page' => 2, 'trimMm' => ['width' => 148.0, 'height' => 210.0], 'bleedMm' => ['top' => 2, 'right' => 1.5, 'bottom' => 2, 'left' => 2]]],
                'distribution' => [['uploadId' => 'u', 'page' => 1, 'quantity' => 10], ['page' => 3, 'quantity' => 10]],
                'answers' => [['key' => 'pages.sides', 'answer' => 'back_same']]],
            [['ruleKey' => 'format.size', 'result' => 'ok', 'done' => true], ['ruleKey' => 'bleed.present', 'result' => 'error', 'done' => true, 'doneBy' => 'Jana Muster', 'note' => 'ergänzt']],
            [['ruleKey' => 'color.space', 'wording' => 'RGB ok', 'acknowledgedAt' => '2026-11-29T10:15:00+01:00', 'source' => 'link']],
            ['target' => $target, 'supplierName' => 'Druckerei Beispiel'],
            $locale,
        );
    }
}
