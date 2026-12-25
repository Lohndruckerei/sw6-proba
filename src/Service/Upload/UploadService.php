<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadCollection;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Core\Content\Upload\UploadState;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Lohndruckerei\Proba\Service\QuickCheck\PagesCheck;
use Lohndruckerei\Proba\Service\QuickCheck\QuickCheckService;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Upload vor der Bestellung in Teilstücken (KONZEPT U7, 3.1; Vertrag store-api.yaml):
 * anmelden → Teilstücke (beliebige Reihenfolge, wiederholbar) → abschließen (zusammensetzen + Schnellprüfung).
 *
 * Ablage im privaten Dateisystem unter `ld-proba/upload/{id}/`: Teilstücke als `chunk-{index}`, danach die
 * Datei als `file`. Mitarbeiter-Uploads laufen im System-Scope (Rechte prüft der Aufrufer). Ein Upload gehört dem Kontext-Token bzw. dem angemeldeten Kunden, in dem er angelegt wurde;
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
        private readonly TargetResolver $targets,
        private readonly CheckProfileResolver $profiles,
        private readonly PagesCheck $pagesCheck,
    ) {
    }

    /**
     * @param array<string, mixed> $payload {fileName, size, mimeType?, sha256?}
     *
     * @return array{uploadId: string, chunkSize: int, chunks: int}
     */
    public function start(array $payload, SalesChannelContext $context): array
    {
        return $this->create($payload, $context->getSalesChannelId(), $context->getToken(), $context->getCustomer()?->getId(), $context->getContext(), UploadOptions::EXPIRES_DAYS);
    }

    /**
     * Upload durch einen Mitarbeiter (Arbeitsplatz, Vertrag admin-api): gehört dem Benutzer, ohne Verkaufskanal,
     * läuft nach 2 Tagen ab, wenn er keiner Position zugeordnet wird.
     *
     * @param array<string, mixed> $payload {fileName, size, sha256?}
     *
     * @return array{uploadId: string, chunkSize: int, chunks: int}
     */
    public function startStaff(array $payload, Context $context): array
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): array => $this->startStaffScoped($payload, $scoped));
    }

    private function startStaffScoped(array $payload, Context $context): array
    {
        return $this->create($payload, null, self::staffToken($context), null, $context, 2);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{uploadId: string, chunkSize: int, chunks: int}
     */
    private function create(array $payload, ?string $salesChannelId, string $owner, ?string $customerId, Context $context, int $expiresDays): array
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
            'contextToken' => $owner,
            'customerId' => $customerId,
            'fileName' => self::cleanFileName($fileName),
            'size' => $size,
            'mimeType' => $mimeType,
            'sha256' => $sha256,
            'state' => UploadState::UPLOADING,
            'chunkSize' => UploadOptions::CHUNK_SIZE,
            'chunkCount' => $chunks,
            'chunksReceived' => [],
            'expiresAt' => (new \DateTimeImmutable('+' . $expiresDays . ' days'))->format(\DATE_ATOM),
        ]], $context);

        return ['uploadId' => $id, 'chunkSize' => UploadOptions::CHUNK_SIZE, 'chunks' => $chunks];
    }

    /**
     * @param resource $body Rohdaten des Teilstücks
     *
     * @return array{received: int, missing: list<int>}
     */
    public function chunk(string $uploadId, int $index, $body, SalesChannelContext $context): array
    {
        return $this->writeChunk($this->load($uploadId, $context), $index, $body);
    }

    /**
     * @param resource $body
     *
     * @return array{received: int, missing: list<int>}
     */
    public function chunkStaff(string $uploadId, int $index, $body, Context $context): array
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): array => $this->chunkStaffScoped($uploadId, $index, $body, $scoped));
    }

    private function chunkStaffScoped(string $uploadId, int $index, $body, Context $context): array
    {
        return $this->writeChunk($this->loadStaff($uploadId, $context), $index, $body);
    }

    /**
     * @param resource $body
     *
     * @return array{received: int, missing: list<int>}
     */
    private function writeChunk(ProbaUploadEntity $upload, int $index, $body): array
    {
        $uploadId = $upload->getId();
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
     * @param array<string, mixed> $rawTarget Vertrag Target (lineItemId bzw. productId + configuration), leer = ohne Sollwerte
     */
    public function complete(string $uploadId, array $rawTarget, SalesChannelContext $context): ProbaUploadEntity
    {
        $upload = $this->load($uploadId, $context);
        if ($upload->getState() === UploadState::CHECKED) {
            return $upload; // wiederholter Aufruf: gleiches Ergebnis
        }
        $this->assertComplete($upload);
        $target = $this->targets->resolve($rawTarget, $context);
        $profile = $this->profiles->resolve($target, $context->getContext());
        $check = $this->finish($upload, $target, $profile, $context->getLanguageInfo()->localeCode, $context->getContext());
        $this->log->customer($context, ['uploadId' => $uploadId], 'upload.checked', null, [
            'fileName' => $upload->getFileName(), 'type' => $check['type'], 'quickCheck' => $check['quickCheck']['status'],
        ]);

        return $this->load($uploadId, $context);
    }

    /**
     * Mitarbeiter-Upload abschließen und gegen die Sollwerte der Position prüfen (Sollwerte vom Aufrufer).
     *
     * @param array<string, mixed>|null $target
     */
    public function completeStaff(string $uploadId, ?array $target, string $locale, Context $context): ProbaUploadEntity
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): ProbaUploadEntity => $this->completeStaffScoped($uploadId, $target, $locale, $scoped));
    }

    private function completeStaffScoped(string $uploadId, ?array $target, string $locale, Context $context): ProbaUploadEntity
    {
        $upload = $this->loadStaff($uploadId, $context);
        if ($upload->getState() !== UploadState::CHECKED) {
            $this->assertComplete($upload);
            $this->finish($upload, $target, $this->profiles->resolve($target, $context), $locale, $context);
        }

        return $this->loadStaff($uploadId, $context);
    }

    /**
     * Upload eines Mitarbeiters; nur der Benutzer, der ihn angemeldet hat.
     */
    public function loadStaff(string $uploadId, Context $context): ProbaUploadEntity
    {
        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $scoped): ProbaUploadEntity => $this->loadStaffScoped($uploadId, $scoped));
    }

    private function loadStaffScoped(string $uploadId, Context $context): ProbaUploadEntity
    {
        if (!Uuid::isValid($uploadId)) {
            throw UploadException::notFound();
        }
        $upload = $this->uploadRepository->search(new Criteria([$uploadId]), $context)->getEntities()->first();
        if (!$upload instanceof ProbaUploadEntity || $upload->getContextToken() !== self::staffToken($context)) {
            throw UploadException::notFound();
        }

        return $upload;
    }

    private function assertComplete(ProbaUploadEntity $upload): void
    {
        if ($upload->getState() !== UploadState::UPLOADING) {
            throw new UploadException(409, 'PROBA__UPLOAD_STATE', 'error.upload_state', ['state' => $upload->getState()]);
        }
        $missing = $this->missing($upload, $this->receivedChunks($upload));
        if ($missing !== []) {
            throw new UploadException(422, 'PROBA__CHUNKS_MISSING', 'error.chunks_missing', [], ['missing' => $missing]);
        }
    }

    /**
     * Zusammensetzen, Prüfsumme, Schnellprüfung, ablegen.
     *
     * @param array<string, mixed>|null $target
     * @param array<string, mixed>      $profile
     *
     * @return array<string, mixed> Ergebnis der Schnellprüfung (type, quickCheck, analysis …)
     */
    private function finish(ProbaUploadEntity $upload, ?array $target, array $profile, string $locale, Context $context): array
    {
        $uploadId = $upload->getId();
        $path = $this->assemble($upload);
        try {
            $sha256 = hash_file('sha256', $path);
            if ($upload->getSha256() !== null && $upload->getSha256() !== $sha256) {
                $this->discardChunks($uploadId);
                $this->uploadRepository->update([['id' => $uploadId, 'state' => UploadState::FAILED]], $context);
                throw new UploadException(422, 'PROBA__CHECKSUM_MISMATCH', 'error.checksum_mismatch');
            }

            $this->uploadRepository->update([['id' => $uploadId, 'state' => UploadState::CHECKING]], $context);
            $read = $this->quickCheck->read($path, $upload->getFileName());
            $check = $this->quickCheck->evaluate($read['type'], $read['raw'], $target, $profile, $locale, $uploadId);
            $check['type'] = $read['type'];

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

        $this->uploadRepository->update([[
            'id' => $uploadId,
            'state' => UploadState::CHECKED,
            'type' => $check['type'],
            'mimeType' => FileMime::resolve($check['type'], $upload->getMimeType()),
            'sha256' => $sha256,
            'storagePath' => $storagePath,
            'chunksReceived' => range(0, $upload->getChunkCount() - 1),
            'pageCount' => $check['pageCount'],
            'colorSpace' => $check['colorSpace'],
            'analysis' => $check['analysis'],
            'quickCheck' => $check['quickCheck'],
            'quickCheckStatus' => $check['quickCheck']['status'],
        ]], $context);

        return $check;
    }

    private static function staffToken(Context $context): string
    {
        $source = $context->getSource();

        return 'staff:' . ($source instanceof \Shopware\Core\Framework\Api\Context\AdminApiSource ? (string) $source->getUserId() : 'system');
    }

    /**
     * Schnellprüfung mehrerer Uploads mit neuen Sollwerten wiederholen (Konfigurator: Format, Schnitt oder Menge
     * geändert). Nutzt die gespeicherten Kopfdaten, liest die Dateien nicht erneut. Seiten zählen über alle Uploads.
     *
     * @param array<string, mixed> $payload {uploadIds, target}
     *
     * @return array<string, mixed> Vertrag quick-check.schema.json
     */
    public function quickCheck(array $payload, SalesChannelContext $context): array
    {
        $ids = $payload['uploadIds'] ?? null;
        if (!\is_array($ids) || $ids === [] || \count($ids) > 50) {
            throw UploadException::invalid('uploadIds');
        }
        if (!\is_array($payload['target'] ?? null)) {
            throw UploadException::invalid('target');
        }
        $target = $this->targets->resolve($payload['target'], $context);
        $profile = $this->profiles->resolve($target, $context->getContext());
        $locale = $context->getLanguageInfo()->localeCode;
        // `persist: false` (Änderungsmodus): nur rechnen; die Position behält ihr Ergebnis, bis die Änderung übernommen ist
        $persist = ($payload['persist'] ?? true) !== false;

        $uploads = [];
        $files = [];
        $statuses = [];
        foreach (array_values(array_unique($ids)) as $id) {
            $upload = $this->load((string) $id, $context);
            if ($upload->getState() !== UploadState::CHECKED) {
                throw new UploadException(409, 'PROBA__UPLOAD_STATE', 'error.upload_state', ['state' => $upload->getState()]);
            }
            $raw = $upload->getAnalysis()['raw'] ?? [];
            $check = $this->quickCheck->evaluate($upload->getType() ?? 'other', $raw, $target, $profile, $locale, $upload->getId());
            if ($persist) {
                $this->update($upload, [
                    'analysis' => $check['analysis'],
                    'quickCheck' => $check['quickCheck'],
                    'quickCheckStatus' => $check['quickCheck']['status'],
                ], $context);
            }

            // Seiten werden über alle Uploads bewertet, nicht je Datei
            $results = array_values(array_filter($check['quickCheck']['results'], static fn (array $r): bool => !str_starts_with($r['key'], 'pages.')));
            $status = ($check['quickCheck']['skipped'] ?? false) ? CheckResult::SKIPPED : CheckResult::worst(array_column($results, 'status'));
            $uploads[] = ['uploadId' => $upload->getId(), 'status' => $status, 'results' => $results];
            $statuses[] = $status;
            $files[] = ['uploadId' => $upload->getId(), 'pageCount' => max(1, (int) ($upload->getPageCount() ?? 1))];
        }

        $response = ['status' => CheckResult::SKIPPED, 'uploads' => $uploads];
        if ($target !== null) {
            [$pages, $pagesResult] = $this->pagesCheck->check($files, $target, $locale);
            $response['pages'] = $pages;
            if ($pagesResult !== null) {
                $statuses[] = $pagesResult['status'];
            }
        }
        $response['status'] = CheckResult::worst($statuses);

        return $response;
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
     * Nicht bestellte Uploads nach Ablauf löschen (KONZEPT 3.1: nach 30 Tagen), samt Dateien und Teilstücken.
     * Bestellte Uploads (artworkFileId gesetzt) bleiben als Verweis der Version erhalten.
     *
     * @return int Anzahl gelöschter Uploads
     */
    public function deleteExpired(Context $context, ?\DateTimeInterface $now = null, int $limit = 500): int
    {
        $now ??= new \DateTimeImmutable();
        $criteria = (new Criteria())
            ->addFilter(new RangeFilter('expiresAt', [RangeFilter::LT => $now->format('Y-m-d H:i:s.v')]))
            ->addFilter(new EqualsFilter('artworkFileId', null))
            ->setLimit($limit);
        $ids = $this->uploadRepository->searchIds($criteria, $context)->getIds();
        foreach ($ids as $id) {
            try {
                $this->privateFilesystem->deleteDirectory(self::DIR . $id);
            } catch (\Throwable) {
                // Ordner fehlt schon – Datensatz trotzdem löschen
            }
        }
        if ($ids !== []) {
            $this->uploadRepository->delete(array_map(static fn ($id): array => ['id' => $id], array_values($ids)), $context);
        }

        return \count($ids);
    }

    /**
     * Mehrere Uploads auf einmal; fremde oder gelöschte fehlen im Ergebnis.
     *
     * @param list<string> $uploadIds
     *
     * @return array<string, ProbaUploadEntity>
     */
    public function loadMany(array $uploadIds, SalesChannelContext $context): array
    {
        $uploadIds = array_values(array_filter($uploadIds, static fn (string $id): bool => Uuid::isValid($id)));
        if ($uploadIds === []) {
            return [];
        }
        $criteria = (new Criteria($uploadIds))->addFilter(new EqualsFilter('salesChannelId', $context->getSalesChannelId()));
        $customerId = $context->getCustomer()?->getId();
        $result = [];
        foreach ($this->uploadRepository->search($criteria, $context->getContext())->getEntities() as $upload) {
            $ownToken = $upload->getContextToken() !== null && hash_equals($upload->getContextToken(), $context->getToken());
            if ($ownToken || ($customerId !== null && $upload->getCustomerId() === $customerId)) {
                $result[$upload->getId()] = $upload;
            }
        }

        return $result;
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
