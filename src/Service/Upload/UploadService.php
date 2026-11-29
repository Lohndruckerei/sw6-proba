<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadCollection;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Core\Content\Upload\UploadState;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\QuickCheck\QuickCheckService;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Upload vor der Bestellung in Teilstücken (KONZEPT U7, 3.1; Vertrag store-api.yaml):
 * anmelden → Teilstücke (beliebige Reihenfolge, wiederholbar) → abschließen (zusammensetzen + Schnellprüfung).
 *
 * Ablage im privaten Dateisystem unter `ld-proba/upload/{id}/`: Teilstücke als `chunk-{index}`, danach die
 * Datei als `file`. Ein Upload gehört dem Kontext-Token bzw. dem angemeldeten Kunden, in dem er angelegt wurde;
 * fremde Uploads verhalten sich wie nicht vorhanden (404).
 */
class UploadService
{
    private const DIR = 'ld-proba/upload/';

    /**
     * @param EntityRepository<ProbaUploadCollection> $uploadRepository
     */
    public function __construct(
        private readonly EntityRepository $uploadRepository,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly UploadOptions $options,
        private readonly QuickCheckService $quickCheck,
        private readonly LogWriter $log,
    ) {
    }

    /**
     * @param array<string, mixed> $payload {fileName, size, mimeType?, sha256?}
     *
     * @return array{uploadId: string, chunkSize: int, chunks: int}
     */
    public function start(array $payload, SalesChannelContext $context): array
    {
        $fileName = $payload['fileName'] ?? null;
        $size = $payload['size'] ?? null;
        if (!\is_string($fileName) || trim($fileName) === '' || mb_strlen($fileName) > 255) {
            throw UploadException::invalid('fileName');
        }
        if (!\is_int($size) || $size < 1) {
            throw UploadException::invalid('size');
        }
        $sha256 = $payload['sha256'] ?? null;
        if ($sha256 !== null && (!\is_string($sha256) || preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1)) {
            throw UploadException::invalid('sha256');
        }
        $mimeType = \is_string($payload['mimeType'] ?? null) ? mb_substr($payload['mimeType'], 0, 255) : null;

        $salesChannelId = $context->getSalesChannelId();
        $maxSize = $this->options->maxSize($salesChannelId);
        if ($size > $maxSize) {
            throw new UploadException(413, 'PROBA__FILE_TOO_LARGE', 'error.file_too_large', [
                'max' => self::formatBytes($maxSize),
                'mail' => $this->options->mail($salesChannelId),
            ], ['maxSize' => $maxSize, 'mail' => $this->options->mail($salesChannelId)]);
        }

        // Vorabprüfung an der Endung; die echte Prüfung folgt beim Abschluss am Inhalt
        $extension = strtolower(pathinfo($fileName, \PATHINFO_EXTENSION));
        if (!\in_array($extension, UploadOptions::allowedExtensions(), true)) {
            throw new UploadException(415, 'PROBA__FORMAT_NOT_ALLOWED', 'error.format_not_allowed', [
                'ext' => $extension,
                'list' => implode(', ', array_merge(...array_values(UploadOptions::FORMATS))),
            ]);
        }

        $id = Uuid::randomHex();
        $chunks = (int) ceil($size / UploadOptions::CHUNK_SIZE);
        $this->uploadRepository->create([[
            'id' => $id,
            'salesChannelId' => $salesChannelId,
            'contextToken' => $context->getToken(),
            'customerId' => $context->getCustomer()?->getId(),
            'fileName' => self::cleanFileName($fileName),
            'size' => $size,
            'mimeType' => $mimeType,
            'sha256' => $sha256,
            'state' => UploadState::UPLOADING,
            'chunkSize' => UploadOptions::CHUNK_SIZE,
            'chunkCount' => $chunks,
            'chunksReceived' => [],
            'expiresAt' => (new \DateTimeImmutable('+' . UploadOptions::EXPIRES_DAYS . ' days'))->format(\DATE_ATOM),
        ]], $context->getContext());

        return ['uploadId' => $id, 'chunkSize' => UploadOptions::CHUNK_SIZE, 'chunks' => $chunks];
    }

    /**
     * @param resource $body Rohdaten des Teilstücks
     *
     * @return array{received: int, missing: list<int>}
     */
    public function chunk(string $uploadId, int $index, $body, SalesChannelContext $context): array
    {
        $upload = $this->load($uploadId, $context);
        if ($upload->getState() !== UploadState::UPLOADING) {
            throw new UploadException(409, 'PROBA__UPLOAD_STATE', 'error.upload_state', ['state' => $upload->getState()]);
        }
        if ($index < 0 || $index >= $upload->getChunkCount()) {
            throw new UploadException(422, 'PROBA__CHUNK_INVALID', 'error.chunk_invalid', ['index' => $index], ['index' => $index]);
        }

        // Jedes Teilstück hat genau chunkSize Bytes, das letzte den Rest
        $expected = $index === $upload->getChunkCount() - 1
            ? $upload->getSize() - $upload->getChunkSize() * ($upload->getChunkCount() - 1)
            : $upload->getChunkSize();

        $temp = fopen('php://temp/maxmemory:' . (6 * 1024 * 1024), 'w+b');
        if ($temp === false) {
            throw new \RuntimeException('Temporärer Speicher nicht verfügbar');
        }
        try {
            $length = stream_copy_to_stream($body, $temp, $expected + 1);
            if ($length !== $expected) {
                throw new UploadException(422, 'PROBA__CHUNK_INVALID', 'error.chunk_invalid', ['index' => $index], [
                    'index' => $index, 'expectedBytes' => $expected, 'receivedBytes' => (int) $length,
                ]);
            }
            rewind($temp);
            $this->privateFilesystem->writeStream(self::DIR . $uploadId . '/chunk-' . $index, $temp);
        } finally {
            fclose($temp);
        }

        $received = $this->receivedChunks($upload);

        return ['received' => \count($received), 'missing' => $this->missing($upload, $received)];
    }

    /**
     * @param array<string, mixed>|null $target aufgelöste Sollwerte (ab Schritt 4)
     */
    public function complete(string $uploadId, ?array $target, SalesChannelContext $context): ProbaUploadEntity
    {
        $upload = $this->load($uploadId, $context);
        if ($upload->getState() === UploadState::CHECKED) {
            return $upload; // wiederholter Aufruf: gleiches Ergebnis
        }
        if ($upload->getState() !== UploadState::UPLOADING) {
            throw new UploadException(409, 'PROBA__UPLOAD_STATE', 'error.upload_state', ['state' => $upload->getState()]);
        }

        $received = $this->receivedChunks($upload);
        $missing = $this->missing($upload, $received);
        if ($missing !== []) {
            throw new UploadException(422, 'PROBA__CHUNKS_MISSING', 'error.chunks_missing', [], ['missing' => $missing]);
        }

        $path = $this->assemble($upload);
        try {
            $sha256 = hash_file('sha256', $path);
            if ($upload->getSha256() !== null && $upload->getSha256() !== $sha256) {
                $this->discardChunks($uploadId);
                $this->update($upload, ['state' => UploadState::FAILED], $context);
                throw new UploadException(422, 'PROBA__CHECKSUM_MISMATCH', 'error.checksum_mismatch');
            }

            $this->update($upload, ['state' => UploadState::CHECKING], $context);
            $check = $this->quickCheck->check($path, $upload->getFileName(), $target, $context->getLanguageInfo()->localeCode);

            $storagePath = self::DIR . $uploadId . '/file';
            $stream = fopen($path, 'rb');
            if ($stream === false) {
                throw new UploadException(422, 'PROBA__FILE_UNREADABLE', 'error.file_unreadable');
            }
            try {
                $this->privateFilesystem->writeStream($storagePath, $stream);
            } finally {
                if (\is_resource($stream)) {
                    fclose($stream);
                }
            }
        } finally {
            @unlink($path);
        }
        $this->discardChunks($uploadId);

        $status = $check['quickCheck']['status'];
        $this->update($upload, [
            'state' => UploadState::CHECKED,
            'type' => $check['type'],
            'sha256' => $sha256,
            'storagePath' => $storagePath,
            'chunksReceived' => range(0, $upload->getChunkCount() - 1),
            'pageCount' => $check['analysis']['pageCount'] ?? null,
            'colorSpace' => $check['analysis']['colorSpace'] ?? null,
            'analysis' => $check['analysis'],
            'quickCheck' => $check['quickCheck'],
            'quickCheckStatus' => $status,
        ], $context);
        $this->log->customer($context, ['uploadId' => $uploadId], 'upload.checked', null, [
            'fileName' => $upload->getFileName(), 'type' => $check['type'], 'quickCheck' => $status,
        ]);

        return $this->load($uploadId, $context);
    }

    public function get(string $uploadId, SalesChannelContext $context): ProbaUploadEntity
    {
        return $this->load($uploadId, $context);
    }

    public function delete(string $uploadId, SalesChannelContext $context): void
    {
        $upload = $this->load($uploadId, $context);
        if ($upload->getArtworkFileId() !== null) {
            throw new UploadException(409, 'PROBA__UPLOAD_LOCKED', 'error.upload_locked');
        }

        $this->privateFilesystem->deleteDirectory(self::DIR . $uploadId);
        $this->uploadRepository->delete([['id' => $uploadId]], $context->getContext());
        $this->log->customer($context, ['uploadId' => $uploadId], 'upload.deleted', ['fileName' => $upload->getFileName()]);
    }

    /**
     * Originaldatei zum Anzeigen (pdf.js, JPG, PNG).
     *
     * @return array{stream: resource, upload: ProbaUploadEntity}
     */
    public function readFile(string $uploadId, SalesChannelContext $context): array
    {
        $upload = $this->load($uploadId, $context);
        if ($upload->getState() !== UploadState::CHECKED || $upload->getStoragePath() === null) {
            throw UploadException::notFound();
        }

        return ['stream' => $this->privateFilesystem->readStream($upload->getStoragePath()), 'upload' => $upload];
    }

    /**
     * Gehört der Upload zu diesem Kontext? Gleicher Verkaufskanal und gleicher Kontext-Token oder gleicher Kunde.
     */
    public function load(string $uploadId, SalesChannelContext $context): ProbaUploadEntity
    {
        if (!Uuid::isValid($uploadId)) {
            throw UploadException::notFound();
        }
        $criteria = (new Criteria([$uploadId]))
            ->addFilter(new EqualsFilter('salesChannelId', $context->getSalesChannelId()));
        $upload = $this->uploadRepository->search($criteria, $context->getContext())->getEntities()->first();
        if (!$upload instanceof ProbaUploadEntity) {
            throw UploadException::notFound();
        }

        $customerId = $context->getCustomer()?->getId();
        $ownToken = $upload->getContextToken() !== null && hash_equals($upload->getContextToken(), $context->getToken());
        $ownCustomer = $customerId !== null && $upload->getCustomerId() === $customerId;
        if (!$ownToken && !$ownCustomer) {
            throw UploadException::notFound();
        }

        return $upload;
    }

    /**
     * Setzt die Teilstücke in einer temporären Datei zusammen.
     */
    private function assemble(ProbaUploadEntity $upload): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ld-proba-');
        $out = $path === false ? false : fopen($path, 'wb');
        if ($path === false || $out === false) {
            throw new \RuntimeException('Temporäre Datei nicht verfügbar');
        }
        try {
            for ($i = 0; $i < $upload->getChunkCount(); ++$i) {
                $in = $this->privateFilesystem->readStream(self::DIR . $upload->getId() . '/chunk-' . $i);
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
        } finally {
            fclose($out);
        }

        if (filesize($path) !== $upload->getSize()) {
            @unlink($path);
            throw new UploadException(422, 'PROBA__CHUNK_INVALID', 'error.chunk_invalid', ['index' => '?']);
        }

        return $path;
    }

    /**
     * Angekommene Teilstücke aus der Ablage (nicht aus der Datenbank, damit parallele Teilstücke sich nicht
     * gegenseitig überschreiben).
     *
     * @return list<int>
     */
    private function receivedChunks(ProbaUploadEntity $upload): array
    {
        $dir = self::DIR . $upload->getId();
        if (!$this->privateFilesystem->directoryExists($dir)) {
            return [];
        }
        $received = [];
        foreach ($this->privateFilesystem->listContents($dir) as $item) {
            if ($item->isFile() && preg_match('#/chunk-(\d+)$#', $item->path(), $match) === 1) {
                $received[] = (int) $match[1];
            }
        }
        sort($received);

        return $received;
    }

    /**
     * @param list<int> $received
     *
     * @return list<int>
     */
    private function missing(ProbaUploadEntity $upload, array $received): array
    {
        return array_values(array_diff(range(0, $upload->getChunkCount() - 1), $received));
    }

    private function discardChunks(string $uploadId): void
    {
        foreach ($this->privateFilesystem->listContents(self::DIR . $uploadId) as $item) {
            if ($item->isFile() && str_contains($item->path(), '/chunk-')) {
                $this->privateFilesystem->delete($item->path());
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function update(ProbaUploadEntity $upload, array $data, SalesChannelContext $context): void
    {
        $this->uploadRepository->update([['id' => $upload->getId()] + $data], $context->getContext());
    }

    private static function cleanFileName(string $fileName): string
    {
        $name = basename(str_replace('\\', '/', $fileName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? $name;

        return mb_substr(trim($name), 0, 255) ?: 'datei';
    }

    private static function formatBytes(int $bytes): string
    {
        return $bytes >= 1073741824 ? round($bytes / 1073741824, 1) . ' GB' : round($bytes / 1048576) . ' MB';
    }
}
