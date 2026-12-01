<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover;

use Lohndruckerei\Proba\Service\Text\ProbaTexts;

/**
 * Druckdaten an der Lieferantenbestellung (uebergabe.md 1.7, Zeile „noch nicht gesendet“), ohne Shopware:
 * - nur Positionen, die schon per Klick an diesen Lieferanten übergeben sind (Link aktiv), bekommen Dateien
 * - Positionen mit Druckdaten ohne solche Übergabe bekommen den Hinweis „… folgen separat.“
 * - beim Senden werden die Übergaben über das Token im Link wiedergefunden
 */
final class OrderAttachmentRules
{
    private const TOKEN_PATTERN = '#/ld-proba/supplier-download/([A-Za-z0-9_-]{32,128})(?:/|\?|$)#';

    private function __construct()
    {
    }

    /**
     * Hängt die Übergabe an diese Bestellung? Gleicher Lieferant, nicht ersetzt, Link nutzbar.
     */
    public static function attachable(?string $handoverSupplierId, string $orderSupplierId, string $status, ?\DateTimeInterface $linkExpiresAt, ?\DateTimeInterface $now = null): bool
    {
        return $handoverSupplierId !== null
            && strtolower($handoverSupplierId) === strtolower($orderSupplierId)
            && HandoverRules::linkUsable($status, $linkExpiresAt, $now);
    }

    /**
     * Dateien für addArtworkFile(): je Datei der Übergabe der Link mit Dateiname (wie beim Versand).
     *
     * @param list<array<string, mixed>> $files
     *
     * @return list<array{name: string, url: string}>
     */
    public static function files(array $files, string $downloadUrl): array
    {
        $list = [];
        foreach ($files as $file) {
            $name = (string) ($file['name'] ?? '');
            if ($name !== '') {
                $list[] = ['name' => $name, 'url' => rtrim($downloadUrl, '/') . '/' . rawurlencode($name)];
            }
        }

        return $list;
    }

    public static function pendingLine(int $position, string $label): string
    {
        return ProbaTexts::get('handover.order_pending', 'de-DE', ['position' => $position > 0 ? $position : '?', 'label' => trim($label) !== '' ? trim($label) : '?']);
    }

    /**
     * Hinweise der Bestellung um Zeilen ergänzen; vorhandene Zeilen bleiben, nichts doppelt.
     *
     * @param list<string> $lines
     */
    public static function mergeNotes(?string $notes, array $lines): ?string
    {
        $existing = $notes !== null && trim($notes) !== '' ? rtrim($notes) : '';
        foreach ($lines as $line) {
            if ($line !== '' && !str_contains($existing, $line)) {
                $existing .= ($existing === '' ? '' : "\n") . $line;
            }
        }

        return $existing === '' ? $notes : $existing;
    }

    /**
     * Token aus einem Proba-Lieferanten-Link (für `lieferlotse.supplier_order.sent`).
     */
    public static function tokenFromUrl(mixed $url): ?string
    {
        if (!\is_string($url) || preg_match(self::TOKEN_PATTERN, $url, $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    /**
     * Tokens aller Proba-Links in artworkFiles der gesendeten Bestellung, ohne Doppelte.
     *
     * @return list<string>
     */
    public static function tokens(mixed $artworkFiles): array
    {
        if (!\is_array($artworkFiles)) {
            return [];
        }
        $tokens = [];
        foreach ($artworkFiles as $file) {
            $token = \is_array($file) ? self::tokenFromUrl($file['url'] ?? null) : null;
            if ($token !== null) {
                $tokens[$token] = true;
            }
        }

        return array_keys($tokens);
    }

    /**
     * Ersetzt diese Übergabe frühere Druckdaten beim selben Lieferanten (send(…, replacesPrevious), 0.15.0)?
     * Ja, wenn die Position schon einmal eine andere Version an diesen Lieferanten übergeben hat.
     *
     * @param list<array{supplierId: string|null, artworkFileId: string|null}> $earlier frühere (ersetzte) Übergaben
     */
    public static function replacesPrevious(array $earlier, string $supplierId, string $artworkFileId): bool
    {
        foreach ($earlier as $handover) {
            if ($handover['supplierId'] !== null && strtolower($handover['supplierId']) === strtolower($supplierId)
                && $handover['artworkFileId'] !== null && $handover['artworkFileId'] !== $artworkFileId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{supplierOrderNumber: string, sentAt: string}
     */
    public static function attachment(string $supplierOrderNumber, \DateTimeInterface $sentAt): array
    {
        return ['supplierOrderNumber' => $supplierOrderNumber, 'sentAt' => $sentAt->format(\DATE_ATOM)];
    }
}
