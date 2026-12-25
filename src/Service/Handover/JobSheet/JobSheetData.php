<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover\JobSheet;

use Lohndruckerei\Proba\Service\Naming\ArtworkNaming;

use Lohndruckerei\Proba\Service\Handover\HandoverRules;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;

/**
 * Inhalt des Auftragsblatts (uebergabe.md 4.1) ohne Shopware: aus einfachen Arrays wird `ldProba` für die Vorlage
 * `@LdProba/documents/job_sheet.html.twig`. Texte in der Sprache der Bestellung (ProbaTexts `sheet.*`).
 *
 * Bei Lieferanten zusätzlich Liefertermin und Versandart; bei intern nicht (Opus-Laufzettel, Q30).
 */
final class JobSheetData
{
    private const CUT = ['rectangular' => 'sheet.cut.rectangular', 'freeform' => 'sheet.cut.freeform', 'trim' => 'sheet.cut.trim', 'roll' => 'sheet.cut.roll'];
    private const CHECK = ['none' => 'sheet.check.none', 'check' => 'sheet.check.check', 'takeover' => 'sheet.check.takeover'];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>       $order    {number, date, customerName, company, deliveryDate, shippingMethod}
     * @param array<string, mixed>       $lineItem {position, label, quantity, options: array<string, scalar>}
     * @param array<string, mixed>       $artwork  {target (Sollwerte), cutContourColor}
     * @param array<string, mixed>       $version  {number, fileName, pageCount, pageList, distribution, answers}
     * @param list<array<string, mixed>> $checkItems {ruleKey, result, done, doneBy, note}
     * @param list<array<string, mixed>> $acknowledgements {ruleKey, wording, acknowledgedAt, source}
     * @param array<string, mixed>       $handover {target, supplierName}
     *
     * @return array<string, mixed>
     */
    public static function build(array $order, array $lineItem, array $artwork, array $version, array $checkItems, array $acknowledgements, array $handover, string $locale): array
    {
        $t = static fn (string $key, array $p = []): string => ProbaTexts::get($key, $locale, $p);
        $target = \is_array($artwork['target'] ?? null) ? $artwork['target'] : [];
        $supplier = ($handover['target'] ?? null) === HandoverRules::TARGET_SUPPLIER;

        $configuration = [];
        $add = static function (string $label, mixed $value) use (&$configuration): void {
            if ($value !== null && $value !== '') {
                $configuration[] = ['label' => $label, 'value' => (string) $value];
            }
        };
        if (isset($target['widthMm'], $target['heightMm'])) {
            $add($t('sheet.format'), self::number($target['widthMm']) . ' × ' . self::number($target['heightMm']) . ' mm');
        }
        $add($t('sheet.material'), $lineItem['material'] ?? null);
        $add($t('sheet.motifs'), $target['motifs'] ?? null);
        $add($t('sheet.per_motif'), $target['perMotif'] ?? null);
        $add($t('sheet.sides'), isset($target['sides']) ? $t((int) $target['sides'] === 2 ? 'sheet.sides.double' : 'sheet.sides.single') : null);
        $add($t('sheet.cut'), isset(self::CUT[$target['cutType'] ?? '']) ? $t(self::CUT[$target['cutType']]) : ($target['cutType'] ?? null));
        $add($t('sheet.check_option'), isset(self::CHECK[$target['checkOption'] ?? '']) ? $t(self::CHECK[$target['checkOption']]) : null);
        // G-12: lesbare Optionen (Gruppe: Wert)
        $shown = [];
        foreach ((array) ($lineItem['optionRows'] ?? []) as $row) {
            $group = (string) ($row['group'] ?? '');
            // Schnitt und Datencheck stehen schon in eigener Zeile (aus der Sollwerten der Akte)
            $duplicate = ($group === 'schnitt' && isset($target['cutType'])) || ($group === 'datencheck' && isset($target['checkOption']));
            if (\is_array($row) && !$duplicate && !self::confidential((string) ($row['group'] ?? $row['label'] ?? ''))) {
                $add((string) $row['label'], $row['value']);
            }
            $shown[(string) ($row['group'] ?? '')] = true;
        }
        foreach ((array) ($lineItem['options'] ?? []) as $key => $value) {
            if (isset($shown[(string) $key])) {
                continue; // schon lesbar aufgeführt
            }
            // Das Blatt geht an Lieferanten: nie Preise, Einkauf, Marge oder Kosten (EK/Marge nur mit ld_mensura.purchase)
            if (\is_scalar($value) && !self::confidential((string) $key)) {
                $add((string) $key, \is_bool($value) ? ($value ? '✓' : '–') : $value);
            }
        }

        $pages = [];
        foreach ((array) ($version['pageList'] ?? []) as $page) {
            if (!\is_array($page)) {
                continue;
            }
            $bleed = \is_array($page['bleedMm'] ?? null) ? $page['bleedMm'] : [];
            $pages[] = [
                'page' => (int) ($page['page'] ?? 0),
                'trim' => isset($page['trimMm']['width'], $page['trimMm']['height']) ? self::number($page['trimMm']['width']) . ' × ' . self::number($page['trimMm']['height']) . ' mm' : '–',
                'bleed' => $bleed !== [] ? self::number(min(array_map('floatval', $bleed))) . ' mm' : '–',
            ];
        }

        $distribution = [];
        foreach ((array) ($version['distribution'] ?? []) as $row) {
            if (\is_array($row) && isset($row['page'], $row['quantity'])) {
                $distribution[] = ['page' => (int) $row['page'], 'quantity' => (int) $row['quantity']];
            }
        }
        $answers = [];
        foreach ((array) ($version['answers'] ?? []) as $row) {
            if (\is_array($row) && isset($row['key'], $row['answer'])) {
                $key = $row['key'] . '.' . $row['answer']; // z. B. pages.sides.back_same
                $text = $t($key);
                $answers[] = ['question' => $t('rule.' . $row['key']), 'answer' => $text === $key ? (string) $row['answer'] : $text];
            }
        }

        $checklist = [];
        foreach ($checkItems as $item) {
            $rule = $t('rule.' . ($item['ruleKey'] ?? ''));
            $checklist[] = [
                'label' => $rule === 'rule.' . ($item['ruleKey'] ?? '') ? (string) ($item['ruleKey'] ?? '') : $rule,
                'result' => $t('sheet.result.' . ($item['result'] ?? 'not_checked')),
                'status' => (string) ($item['result'] ?? 'not_checked'),
                'done' => (bool) ($item['done'] ?? false),
                'doneBy' => isset($item['doneBy']) && $item['doneBy'] !== '' ? (string) $item['doneBy'] : null,
                'note' => isset($item['note']) && $item['note'] !== '' ? (string) $item['note'] : null,
            ];
        }

        $acks = [];
        foreach ($acknowledgements as $ack) {
            $rule = $t('rule.' . ($ack['ruleKey'] ?? ''));
            $acks[] = [
                'label' => $rule,
                'wording' => (string) ($ack['wording'] ?? ''),
                'at' => self::date($ack['acknowledgedAt'] ?? null, $locale, true),
                'source' => $t('sheet.source.' . ($ack['source'] ?? 'shop')),
            ];
        }

        return [
            'title' => $t('sheet.title'),
            'labels' => self::labels($locale),
            'order' => [
                'number' => (string) ($order['number'] ?? ''),
                'date' => self::date($order['date'] ?? null, $locale, false),
                'customer' => trim((string) ($order['company'] ?? '') . ((($order['company'] ?? '') !== '' && ($order['customerName'] ?? '') !== '') ? ' – ' : '') . (string) ($order['customerName'] ?? '')),
            ],
            'position' => [
                'number' => (int) ($lineItem['position'] ?? 0),
                'label' => (string) ($lineItem['label'] ?? ''),
                'quantity' => (int) ($lineItem['quantity'] ?? ($target['quantity'] ?? 0)),
            ],
            'configuration' => $configuration,
            'version' => [
                'number' => (int) ($version['number'] ?? 1),
                'fileName' => (string) ($version['fileName'] ?? ''),
                'pageCount' => (int) ($version['pageCount'] ?? \count($pages)),
            ],
            'pages' => $pages,
            'distribution' => $distribution,
            'answers' => $answers,
            'cutContourColor' => isset($artwork['cutContourColor']) && $artwork['cutContourColor'] !== '' ? (string) $artwork['cutContourColor'] : null,
            'checklist' => $checklist,
            'acknowledgements' => $acks,
            'destination' => $supplier
                ? $t('sheet.destination.supplier', ['name' => (string) ($handover['supplierName'] ?? '?')])
                : $t('sheet.destination.internal'),
            'supplier' => $supplier ? [
                'deliveryDate' => self::date($order['deliveryDate'] ?? null, $locale, false) ?? '–',
                'shippingMethod' => isset($order['shippingMethod']) && $order['shippingMethod'] !== '' ? (string) $order['shippingMethod'] : '–',
            ] : null,
        ];
    }

    /**
     * Dateiname im Paket ab Übergabe 1.8: `<baseNumber>_Auftragsblatt.pdf` (bis 1.7 {Bestellnummer}_{Position}_auftragsblatt.pdf)
     */
    public static function fileName(string $baseNumber): string
    {
        return ArtworkNaming::jobSheetFileName($baseNumber !== '' ? $baseNumber : 'proba');
    }

    /**
     * @return array<string, string>
     */
    public static function labels(string $locale): array
    {
        $keys = ['order', 'order_date', 'customer', 'position', 'quantity', 'configuration', 'version', 'file', 'pages', 'page',
            'trim', 'bleed', 'distribution', 'pieces', 'answers', 'contour', 'checklist', 'result', 'done_by', 'note',
            'acknowledgements', 'acknowledged_at', 'source', 'destination', 'delivery_date', 'shipping_method', 'none'];
        $labels = [];
        foreach ($keys as $key) {
            $labels[$key] = ProbaTexts::get('sheet.label.' . $key, $locale);
        }

        return $labels;
    }

    /**
     * Vertrauliche Angaben (Preise, Einkauf, Marge, Kosten), die nie auf das Auftragsblatt dürfen.
     */
    public static function confidential(string $key): bool
    {
        return preg_match('/price|preis|purchase|einkauf|\bek\b|^ek|ek$|marg|cost|kosten|netto|brutto|total|surcharge|aufschlag|rabatt|discount/i', $key) === 1;
    }

    private static function number(mixed $value): string
    {
        $n = (float) $value;

        return fmod($n, 1.0) === 0.0 ? (string) (int) $n : rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',');
    }

    private static function date(mixed $value, string $locale, bool $withTime): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            // Zeitpunkte stehen in UTC, gedruckt wird deutsche Zeit
            $date = (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Berlin'));
        } catch (\Exception) {
            return null;
        }
        $de = ProbaTexts::language($locale) === 'de';

        return $date->format(($de ? 'd.m.Y' : 'Y-m-d') . ($withTime ? ' H:i' : ''));
    }
}
