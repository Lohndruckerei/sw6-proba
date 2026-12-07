<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Naming;

/**
 * Dateinamen nach dem gemeinsamen Nummernschema Stand 2 (fragenkatalog/VORSCHLAG-NUMMERNSCHEMA.md, Store-API 0.9 (2),
 * Admin-API 0.13, Übergabe 1.8): `[ART_]<Grundnummer>[-Version][_Teil]`.
 *
 * - Grundnummer `baseNumber` = Bestellnummer + „ - “ + Positionsnummer (Ordo F27: `order_line_item.position` der obersten
 *   Position, bei einer Kindposition die des obersten Elternteils; leer oder < 1 → nur die Bestellnummer).
 * - Version erst ab 2 (`-2`, ohne Leerzeichen, o25-1 b), Teil `_a`, `_b` … nur bei mehreren Dateien (p25-1 a).
 * - Proba vergibt nur das Präfix `FG_` (Freigabedatei, nie mit Zähler); andere Präfixe erkennt Proba am Muster.
 * - Der Kunde sieht nie den internen Namen, sondern weiter `fileName` (p24-1 b).
 *
 * Reines PHP ohne Shopware, damit die Backend-Tests ohne Kernel laufen. Proba bildet die Namen beim Abruf; nur die
 * Grundnummer wird an der Akte gespeichert (Auswertungen, Suche).
 */
final class ArtworkNaming
{
    public const SEPARATOR = ' - ';
    public const KIND_PROOF = 'FG';
    public const JOB_SHEET_SUFFIX = '_Auftragsblatt';
    /** Präfix nach dem Muster (2–6 Großbuchstaben, optional Zähler ab 2, dann `_`). */
    public const PREFIX_PATTERN = '/^([A-Z]{2,6})([2-9]|[1-9][0-9]+)?_/';
    private const MAX_DEPTH = 5;
    private const FORBIDDEN = ['/', '\\', ':', '*', '?', '"', '<', '>', '|'];

    /** Positionsnummer aus `order_line_item.position`; leer oder < 1 → null. */
    public static function positionIndex(mixed $position): ?int
    {
        if (!is_numeric($position)) {
            return null;
        }
        $position = (int) $position;

        return $position >= 1 ? $position : null;
    }

    /**
     * Positionsnummer einer Bestellposition aus den Positionen derselben Bestellung (Kindposition → oberster Elternteil).
     *
     * @param array<string, array{parentId: ?string, position: mixed}> $lineItems je ID
     */
    public static function topPosition(string $lineItemId, array $lineItems): ?int
    {
        $id = $lineItemId;
        for ($depth = 0; $depth <= self::MAX_DEPTH; ++$depth) {
            $row = $lineItems[$id] ?? null;
            if ($row === null) {
                return null;
            }
            if ($row['parentId'] === null || $row['parentId'] === '') {
                return self::positionIndex($row['position']);
            }
            $id = (string) $row['parentId'];
        }

        return null;
    }

    /** „270001 - 1“; ohne Positionsnummer nur die Bestellnummer, ohne Bestellnummer null. */
    public static function baseNumber(?string $orderNumber, ?int $position): ?string
    {
        $orderNumber = $orderNumber !== null ? trim($orderNumber) : '';
        if ($orderNumber === '') {
            return null;
        }

        return $position !== null && $position >= 1 ? $orderNumber . self::SEPARATOR . $position : $orderNumber;
    }

    /** Teil a, b, c … aus der Reihenfolge (0 = a); mehr als 26 Teile gibt es nicht (maxFiles). */
    public static function partKey(int $index): string
    {
        return \chr(\ord('a') + max(0, min(25, $index)));
    }

    /** Reihenfolge aus dem Teil (a = 0) oder null. */
    public static function partIndex(?string $key): ?int
    {
        return $key !== null && preg_match('/^[a-z]$/', $key) === 1 ? \ord($key) - \ord('a') : null;
    }

    /**
     * `[FG_]<baseNumber>[-Version][_Teil]`, z. B. „270001 - 1-2_a“. Version 1 (bzw. < 1) steht nicht im Namen.
     */
    public static function internalName(string $baseNumber, ?int $version = null, ?string $part = null, ?string $kind = null): string
    {
        $name = ($kind !== null && $kind !== '' ? $kind . '_' : '') . $baseNumber;
        if ($version !== null && $version >= 2) {
            $name .= '-' . $version;
        }
        if ($part !== null && preg_match('/^[a-z]$/', $part) === 1) {
            $name .= '_' . $part;
        }

        return $name;
    }

    /**
     * Getrennte Felder für Ereignisse und APIs (Übergabe 1.8 Abschnitt 7): niemand muss Namen zerlegen.
     *
     * @return array{internalName: string, baseNumber: string, kind: ?string, version: ?int, part: ?string}
     */
    public static function fields(string $baseNumber, ?int $version, ?string $part = null, ?string $kind = null): array
    {
        return [
            'internalName' => self::internalName($baseNumber, $version, $part, $kind),
            'baseNumber' => $baseNumber,
            'kind' => $kind !== null && $kind !== '' ? $kind : null,
            'version' => $version,
            'part' => $part !== null && preg_match('/^[a-z]$/', $part) === 1 ? $part : null,
        ];
    }

    /**
     * Ergänzung für ein Ereignis `proba.artwork.*`: immer `baseNumber`, bei einer Version (`versionNumber`) auch
     * `internalName`, `kind`, `version`, `part` (ArtworkNumberSubscriber).
     *
     * @param array<string, mixed> $artwork Werte des Ereignisses
     *
     * @return array<string, mixed>
     */
    public static function eventValues(array $artwork, ?string $baseNumber): array
    {
        $values = ['baseNumber' => $baseNumber];
        $version = $artwork['versionNumber'] ?? null;
        if ($baseNumber !== null && (\is_int($version) || (\is_string($version) && ctype_digit($version)))) {
            $values += self::fields($baseNumber, (int) $version);
        }

        return $values;
    }

    /** Dateiname mit Endung; verbotene Zeichen (`/ \ : * ? " < > |`) fallen weg. */
    public static function fileName(string $name, ?string $extension): string
    {
        $name = trim(str_replace(self::FORBIDDEN, '', $name));
        $name = $name !== '' ? $name : 'datei';
        $extension = $extension !== null ? strtolower(trim(str_replace(self::FORBIDDEN, '', ltrim($extension, '.')))) : '';

        return $extension !== '' ? $name . '.' . $extension : $name;
    }

    /** Endung aus einem Dateinamen bzw. Typ (pdf, jpg …), sonst null. */
    public static function extension(?string $fileName, ?string $type = null): ?string
    {
        $ext = $fileName !== null ? strtolower((string) pathinfo($fileName, \PATHINFO_EXTENSION)) : '';
        if ($ext === '' && $type !== null && preg_match('/^[a-z0-9]{2,5}$/', $type) === 1 && $type !== 'other') {
            $ext = $type;
        }

        return $ext !== '' ? $ext : null;
    }

    /** Freigabedatei (Korrekturabzug) zur Version: `FG_<baseNumber>[-Version].pdf`. */
    public static function proofFileName(string $baseNumber, ?int $version): string
    {
        return self::fileName(self::internalName($baseNumber, $version, null, self::KIND_PROOF), 'pdf');
    }

    /** Auftragsblatt einer Übergabe: `<baseNumber>_Auftragsblatt.pdf` (Übergabe 1.8). */
    public static function jobSheetFileName(string $baseNumber): string
    {
        return self::fileName($baseNumber . self::JOB_SHEET_SUFFIX, 'pdf');
    }

    /** Druckdatei einer Übergabe: `<baseNumber>[_Teil].<Endung>`; Version und Präfix stehen nicht drin (p24-2 a). */
    public static function handoverFileName(string $baseNumber, ?string $part, ?string $extension): string
    {
        return self::fileName(self::internalName($baseNumber, null, $part), $extension);
    }

    /**
     * Suchbegriff zerlegen wie Ordo `PositionNumber::parse` (Nummernschema Stand 2): Präfix `ART[n]_`, `_Teil`, `-Version`
     * fallen weg. Liefert die Kandidaten als Grundnummer („270001 - 1“); die ganze Eingabe gilt zuerst als Bestellnummer
     * ohne Position.
     *
     * @return list<array{orderNumber: string, position: ?int, baseNumber: string}>
     */
    public static function searchCandidates(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        $candidates = [];
        $add = static function (string $orderNumber, ?int $position) use (&$candidates): void {
            $orderNumber = trim($orderNumber);
            if ($orderNumber === '') {
                return;
            }
            $base = (string) self::baseNumber($orderNumber, $position);
            foreach ($candidates as $candidate) {
                if ($candidate['baseNumber'] === $base) {
                    return;
                }
            }
            $candidates[] = ['orderNumber' => $orderNumber, 'position' => $position, 'baseNumber' => $base];
        };
        $add($term, null);
        $rest = $term;
        $stripped = false;
        if (preg_match('/^[A-Z]{2,6}(?:[2-9]|[1-9][0-9]+)?_(.+)$/iu', $rest, $m) === 1) {
            $rest = trim($m[1]);
            $stripped = true;
        }
        if (preg_match('/^(.*\d)_[a-z]{1,3}$/u', $rest, $m) === 1) {
            $rest = $m[1];
            $stripped = true;
        }
        if (preg_match('/^(.*?\S)(?:\s+[-–]\s*|[-–]\s+)(\d{1,4})(?:-\d{1,3})?$/u', $rest, $m) === 1) {
            $add($m[1], (int) $m[2]);
        } elseif (preg_match('/^(.*\S)[-–](\d{1,4})$/u', $rest, $m) === 1) {
            $add($m[1], (int) $m[2]);
            if (preg_match('/^(.*\S)[-–](\d{1,4})$/u', $m[1], $v) === 1) {
                $add($v[1], (int) $v[2]); // „270001-1-2“: zweite Lesart mit Version
            }
        } elseif (preg_match('/^(\d+)\s+(\d{1,4})$/u', $rest, $m) === 1) {
            $add($m[1], (int) $m[2]); // „270001 1“
        } elseif ($stripped) {
            $add($rest, null);
        }

        return $candidates;
    }
}
