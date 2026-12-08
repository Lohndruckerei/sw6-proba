<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Order;

use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Service\Preflight\ProcessRunner;
use Lohndruckerei\Proba\Service\Preflight\ToolLocator;
use Lohndruckerei\Proba\Service\QuickCheck\PartsCheck;
use Lohndruckerei\Proba\Service\QuickCheck\PartsPages;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Psr\Log\LoggerInterface;

/**
 * Mehrere Dateien je Position nach der Bestellung bzw. beim Anhängen (Store-API 0.9 (1), p25-1 a): die Teile a, b …
 * werden mit qpdf (`--empty --pages a.pdf b.pdf --`) zu **einem** PDF der Version zusammengeführt; die Originale
 * bleiben unter `<Pfad der Version>_<Teil>` erhalten (`ld_proba_artwork_file.parts`). Ohne qpdf oder bei einem Fehler
 * gibt merge() null zurück; die Version zeigt dann auf Teil a und der Mitarbeiter führt von Hand zusammen.
 */
class ArtworkPartsService
{
    private const TIMEOUT = 300;

    public function __construct(
        private readonly FilesystemOperator $privateFilesystem,
        private readonly ToolLocator $tools,
        private readonly ProcessRunner $runner,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Upload als einfache Werte für PartsCheck::combine().
     *
     * @return array<string, mixed>
     */
    public static function values(ProbaUploadEntity $upload): array
    {
        return [
            'uploadId' => $upload->getId(), 'fileName' => $upload->getFileName(), 'size' => $upload->getSize(),
            'mimeType' => $upload->getMimeType(), 'sha256' => $upload->getSha256(), 'type' => $upload->getType(),
            'pageCount' => $upload->getPageCount(), 'colorSpace' => $upload->getColorSpace(), 'analysis' => $upload->getAnalysis(),
            'quickCheck' => $upload->getQuickCheck() ?? [], 'quickCheckStatus' => $upload->getQuickCheckStatus(),
            'storagePath' => $upload->getStoragePath(),
        ];
    }

    /**
     * Werte der Version aus den Uploads in Reihenfolge der Teile; bei mehreren mit `parts` samt Ablage `<$path>_<Teil>`.
     *
     * @param list<ProbaUploadEntity> $uploads
     *
     * @return array<string, mixed>
     */
    public static function combine(array $uploads, string $path, string $locale = 'de-DE'): array
    {
        $t = static fn (string $key, array $params = []): string => ProbaTexts::get($key, $locale, array_map('strval', $params));
        // Seitenzahl über alle Teile (pages.* nur an Teil a), dann je Regel das schlechteste Ergebnis
        $values = PartsCheck::combine(PartsPages::recheck(array_map(self::values(...), array_values($uploads)), $locale), $t);
        if ($values['parts'] !== null) {
            $values['parts'] = array_map(static fn (array $p): array => ['storagePath' => $path . '_' . $p['key']] + $p, $values['parts']);
        }

        return $values;
    }

    /** Ablage eines Teils (Original) bzw. der Version bei einer Datei. */
    public static function pathOf(array $values, int $index, string $path): string
    {
        return $values['parts'] !== null ? (string) $values['parts'][$index]['storagePath'] : $path;
    }

    /**
     * Teile zu einem PDF unter `$target` zusammenführen.
     *
     * @param list<array<string, mixed>> $parts mit storagePath
     *
     * @return array{size: int, sha256: string}|null null = nicht möglich (kein qpdf, Fehler)
     */
    public function merge(array $parts, string $target): ?array
    {
        $qpdf = $this->tools->find(ToolLocator::QPDF);
        if ($qpdf === null) {
            $this->logger->warning('Proba: qpdf fehlt, Teile nicht zusammengeführt', ['target' => $target]);

            return null;
        }
        $temps = [];
        try {
            foreach ($parts as $part) {
                $tmp = tempnam(sys_get_temp_dir(), 'ld-proba-part-');
                if ($tmp === false) {
                    return null;
                }
                $temps[] = $tmp;
                $in = $this->privateFilesystem->readStream((string) $part['storagePath']);
                $out = fopen($tmp, 'wb');
                if ($out === false) {
                    return null;
                }
                stream_copy_to_stream($in, $out);
                fclose($out);
                \is_resource($in) && fclose($in);
            }
            $merged = tempnam(sys_get_temp_dir(), 'ld-proba-merged-');
            if ($merged === false) {
                return null;
            }
            $temps[] = $merged;
            $result = $this->runner->run(array_merge([$qpdf, '--empty', '--pages'], \array_slice($temps, 0, -1), ['--', $merged]), self::TIMEOUT);
            // qpdf: 0 = ok, 3 = mit Warnungen geschrieben
            if (!\in_array($result['exit'], [0, 3], true) || !is_file($merged) || filesize($merged) === 0) {
                $this->logger->error('Proba: Teile nicht zusammengeführt', ['target' => $target, 'exit' => $result['exit'], 'stderr' => mb_substr($result['stderr'], 0, 500)]);

                return null;
            }
            $stream = fopen($merged, 'rb');
            if ($stream === false) {
                return null;
            }
            $this->privateFilesystem->writeStream($target, $stream);
            \is_resource($stream) && fclose($stream);

            return ['size' => (int) filesize($merged), 'sha256' => (string) hash_file('sha256', $merged)];
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Teile nicht zusammengeführt', ['target' => $target, 'error' => $e->getMessage()]);

            return null;
        } finally {
            foreach ($temps as $tmp) {
                @unlink($tmp);
            }
        }
    }
}
