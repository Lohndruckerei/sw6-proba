<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;

/**
 * Räumt auf, was nach dem Löschen einer Bestellung übrig bleibt: Die Datenbank löscht Artwork, Versionen, Checkliste
 * und Kundenfreigaben mit (Kaskade), aber nicht die Upload-Datensätze (lose verknüpft) und keine Dateien.
 * - Uploads, deren Version es nicht mehr gibt, samt Datei
 * - Ordner ld-proba/artwork/{artworkId}/ von Positionen, die es nicht mehr gibt
 * - Kundenfreigaben ohne Upload und ohne Version
 */
class OrphanCleaner
{
    private const UPLOAD_DIR = 'ld-proba/upload/';
    private const ARTWORK_DIR = 'ld-proba/artwork';

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{uploads: int, artworkDirs: int, acknowledgements: int}
     */
    public function run(): array
    {
        $uploads = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(u.`id`)) AS id, u.`storage_path` FROM `ld_proba_upload` u
               LEFT JOIN `ld_proba_artwork_file` f ON f.`id` = u.`artwork_file_id`
              WHERE u.`artwork_file_id` IS NOT NULL AND f.`id` IS NULL
              LIMIT 1000'
        );
        foreach ($uploads as $upload) {
            $this->delete(self::UPLOAD_DIR . $upload['id'], true);
            if (\is_string($upload['storage_path']) && $upload['storage_path'] !== '') {
                $this->delete($upload['storage_path'], false);
            }
            $this->connection->executeStatement('DELETE FROM `ld_proba_upload` WHERE `id` = UNHEX(?)', [$upload['id']]);
        }

        $dirs = 0;
        if ($this->privateFilesystem->directoryExists(self::ARTWORK_DIR)) {
            $ids = [];
            foreach ($this->privateFilesystem->listContents(self::ARTWORK_DIR) as $item) {
                if ($item->isDir() && preg_match('#/([0-9a-f]{32})$#', $item->path(), $m) === 1) {
                    $ids[] = $m[1];
                }
            }
            if ($ids !== []) {
                $existing = array_flip($this->connection->fetchFirstColumn(
                    'SELECT LOWER(HEX(`id`)) FROM `ld_proba_artwork` WHERE LOWER(HEX(`id`)) IN (?)',
                    [$ids],
                    [\Doctrine\DBAL\ArrayParameterType::STRING]
                ));
                foreach ($ids as $id) {
                    if (!isset($existing[$id])) {
                        $this->delete(self::ARTWORK_DIR . '/' . $id, true);
                        ++$dirs;
                    }
                }
            }
        }

        $acks = (int) $this->connection->executeStatement(
            'DELETE a FROM `ld_proba_acknowledgement` a
               LEFT JOIN `ld_proba_upload` u ON u.`id` = a.`upload_id`
              WHERE a.`artwork_file_id` IS NULL AND u.`id` IS NULL'
        );

        return ['uploads' => \count($uploads), 'artworkDirs' => $dirs, 'acknowledgements' => $acks];
    }

    private function delete(string $path, bool $directory): void
    {
        try {
            if ($directory) {
                $this->privateFilesystem->deleteDirectory($path);
            } elseif ($this->privateFilesystem->fileExists($path)) {
                $this->privateFilesystem->delete($path);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Proba: Aufräumen fehlgeschlagen', ['path' => $path, 'error' => $e->getMessage()]);
        }
    }
}
