<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Proba – Druckdaten-Upload, Prüfung, Korrekturabzug und Freigabe.
 *
 * Konzept: docs/KONZEPT.md · Schnittstellen: docs/INTEGRATION.md · Entwicklung: docs/ENTWICKLUNG.md
 */
class LdProba extends Plugin
{
    /**
     * Tabellen des Plugins, abhängige zuerst. Mit jeder neuen Migration ergänzen.
     */
    public const TABLES = [
        'ld_proba_message_block_translation',
        'ld_proba_message_block',
        'ld_proba_message',
        'ld_proba_check_item',
        'ld_proba_acknowledgement',
        'ld_proba_check_profile',
        'ld_proba_log',
        'ld_proba_artwork_file',
        'ld_proba_artwork',
        'ld_proba_upload',
    ];

    /**
     * Ohne „Daten behalten“ werden alle Tabellen des Plugins entfernt.
     */
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }
}
