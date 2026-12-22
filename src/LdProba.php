<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Controller\Admin\ProbaAcl;
use Lohndruckerei\Proba\Service\Rights\SetupViewPrivileges;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;

/**
 * Proba – Druckdaten-Upload, Prüfung, Korrekturabzug und Freigabe.
 *
 * Konzept: docs/KONZEPT.md · Schnittstellen: docs/INTEGRATION.md · Entwicklung: docs/ENTWICKLUNG.md
 */
class LdProba extends Plugin
{
    /**
     * Tabellen des Plugins, abhängige zuerst (Fremdschlüssel). Mit jeder neuen Migration ergänzen.
     */
    public const TABLES = [
        'ld_proba_message_block_translation',
        'ld_proba_message_block',
        'ld_proba_message',
        'ld_proba_check_item',
        'ld_proba_acknowledgement',
        'ld_proba_check_profile',
        'ld_proba_approval',
        'ld_proba_handover',
        'ld_proba_log',
        'ld_proba_artwork_file',
        'ld_proba_artwork',
        'ld_proba_upload',
    ];

    /** Dokumenttyp des Auftragsblatts (Migration 1795500600, Vertrag Übergabe 4.1). */
    public const JOB_SHEET_DOCUMENT_TYPE = 'ld_proba_job_sheet';

    /** Nummernkreis-Typ des Auftragsblatts (Vorgabe AB-{n}). */
    public const JOB_SHEET_NUMBER_RANGE_TYPE = 'document_ld_proba_job_sheet';

    public function postInstall(InstallContext $installContext): void
    {
        parent::postInstall($installContext);
        $this->completeSetupViewPrivileges();
    }

    public function postUpdate(UpdateContext $updateContext): void
    {
        parent::postUpdate($updateContext);
        $this->completeSetupViewPrivileges();
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->completeSetupViewPrivileges();
    }

    /**
     * Ohne „Daten behalten“ werden alle Tabellen des Plugins entfernt, dazu Dokumenttyp und Nummernkreis des
     * Auftragsblatts, solange keine Dokumente daran hängen (erzeugte Auftragsblätter bleiben sonst erhalten), und die
     * Rollenvorschläge aus ProbaAcl::ROLES, solange sie keinem Benutzer und keiner Integration zugeordnet sind.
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

        $this->removeJobSheetDocumentType($connection);
        $this->removeSuggestedRoles($connection);
    }

    /**
     * Rollen, die Migration1795550000ProbaRole angelegt hat (Name aus ProbaAcl::ROLES). Eine Rolle, die noch einem
     * Benutzer oder einer Integration zugeordnet ist, bleibt stehen (nur Log-Eintrag); ihre ld_proba.*-Rechte sind ohne
     * Plugin wirkungslos. Rollen mit anderem Namen fasst die Deinstallation nie an.
     */
    private function removeSuggestedRoles(Connection $connection): void
    {
        foreach (array_keys(ProbaAcl::ROLES) as $name) {
            $roleIds = $connection->fetchFirstColumn('SELECT `id` FROM `acl_role` WHERE `name` = :name', ['name' => $name]);
            foreach ($roleIds as $roleId) {
                $users = (int) $connection->fetchOne('SELECT COUNT(*) FROM `acl_user_role` WHERE `acl_role_id` = :id', ['id' => $roleId]);
                $integrations = (int) $connection->fetchOne('SELECT COUNT(*) FROM `integration_role` WHERE `acl_role_id` = :id', ['id' => $roleId]);
                if ($users > 0 || $integrations > 0) {
                    $this->logInfo(sprintf(
                        'LdProba: Rolle „%s“ bleibt bestehen, sie ist noch %d Benutzer(n) und %d Integration(en) zugeordnet.',
                        $name,
                        $users,
                        $integrations
                    ));

                    continue;
                }
                $connection->executeStatement('DELETE FROM `acl_role` WHERE `id` = :id', ['id' => $roleId]);
            }
        }
    }

    /**
     * Leserechte hinter `ld_proba.setup_view` auch im eigenen Lebenszyklus für alle Rollen (Ordo-Vertrag 1.50.3, 5.29.2 Punkt 7):
     * Wirft in der acl_role.written-Kette ein fremder Subscriber, läuft unserer nicht mehr. Bricht den Plugin-Vorgang nie ab.
     */
    private function completeSetupViewPrivileges(): void
    {
        $logger = null;
        try {
            if ($this->container->has('logger')) {
                $service = $this->container->get('logger');
                $logger = $service instanceof LoggerInterface ? $service : null;
            }
            /** @var Connection $connection */
            $connection = $this->container->get(Connection::class);
            SetupViewPrivileges::complete($connection, null, $logger);
        } catch (\Throwable $e) {
            $logger?->error('Proba: Leserechte zu ld_proba.setup_view konnten nicht ergänzt werden: ' . $e->getMessage());
        }
    }

    private function logInfo(string $message): void
    {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            if ($logger instanceof LoggerInterface) {
                $logger->info($message);
            }
        }
    }

    private function removeJobSheetDocumentType(Connection $connection): void
    {
        $typeId = $connection->fetchOne(
            'SELECT `id` FROM `document_type` WHERE `technical_name` = :name',
            ['name' => self::JOB_SHEET_DOCUMENT_TYPE]
        );

        if ($typeId !== false) {
            $documents = (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM `document` WHERE `document_type_id` = :id',
                ['id' => $typeId]
            );
            if ($documents > 0) {
                // Es gibt Auftragsblätter an Bestellungen: Typ, Einstellungen und Nummernkreis bleiben stehen.
                return;
            }

            $connection->executeStatement(
                'DELETE FROM `document_base_config_sales_channel` WHERE `document_type_id` = :id',
                ['id' => $typeId]
            );
            $connection->executeStatement(
                'DELETE FROM `document_base_config` WHERE `document_type_id` = :id',
                ['id' => $typeId]
            );
            $connection->executeStatement(
                'DELETE FROM `document_type_translation` WHERE `document_type_id` = :id',
                ['id' => $typeId]
            );
            $connection->executeStatement('DELETE FROM `document_type` WHERE `id` = :id', ['id' => $typeId]);
        }

        $rangeTypeId = $connection->fetchOne(
            'SELECT `id` FROM `number_range_type` WHERE `technical_name` = :name',
            ['name' => self::JOB_SHEET_NUMBER_RANGE_TYPE]
        );
        if ($rangeTypeId === false) {
            return;
        }

        $rangeIds = $connection->fetchFirstColumn(
            'SELECT `id` FROM `number_range` WHERE `type_id` = :id',
            ['id' => $rangeTypeId]
        );
        foreach ($rangeIds as $rangeId) {
            foreach (['number_range_state', 'number_range_sales_channel', 'number_range_translation'] as $table) {
                $connection->executeStatement(
                    'DELETE FROM `' . $table . '` WHERE `number_range_id` = :id',
                    ['id' => $rangeId]
                );
            }
            $connection->executeStatement('DELETE FROM `number_range` WHERE `id` = :id', ['id' => $rangeId]);
        }

        $connection->executeStatement(
            'DELETE FROM `number_range_sales_channel` WHERE `number_range_type_id` = :id',
            ['id' => $rangeTypeId]
        );
        $connection->executeStatement(
            'DELETE FROM `number_range_type_translation` WHERE `number_range_type_id` = :id',
            ['id' => $rangeTypeId]
        );
        $connection->executeStatement('DELETE FROM `number_range_type` WHERE `id` = :id', ['id' => $rangeTypeId]);
    }
}
