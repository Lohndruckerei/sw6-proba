<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Station;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Shopware\Core\Framework\Context;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, 5.16.4): Probas Kacheln für `ordo.home_tiles.collect`. Regeln in HomeTileRules.
 * Proba hört nur auf den Namen (Typ-Hinweis `object`, keine Ordo-Klasse) und liefert nur Kacheln, wenn die Startseite eigene Stationen
 * hat und der Benutzer `ld_proba.viewer` hat. **Eine** Abfrage für alle drei Kennzahlen und alle Stationen.
 */
class HomeTileService
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function collect(object $event): void
    {
        if (!method_exists($event, 'getStations') || !method_exists($event, 'addTile') || !method_exists($event, 'getContext')) {
            return;
        }
        $context = $event->getContext();
        if (!$context instanceof Context || !$context->isAllowed(HomeTileRules::PRIVILEGE)) {
            return;
        }
        // Ordo ab 1.32 (5.20): ★-Widgets der Datenprüfung für die Bibliothek und die Vorgabe der Startseite melden
        if (method_exists($event, 'addWidget')) {
            $locale = $this->userLocale(method_exists($event, 'getUserId') ? $event->getUserId() : null);
            foreach (HomeTileRules::widgets($locale) as $definition) {
                $event->addWidget($definition);
            }
            if (method_exists($event, 'isCatalog') && $event->isCatalog()) {
                return;
            }
        }
        $own = HomeTileRules::ownStations((array) $event->getStations());
        if ($own === []) {
            return;
        }
        $zone = method_exists($event, 'getTimeZone') && $event->getTimeZone() instanceof \DateTimeZone
            ? $event->getTimeZone() : new \DateTimeZone('Europe/Berlin');
        $today = (new \DateTimeImmutable('now', $zone))->format('Y-m-d');

        $tally = HomeTileRules::tally($this->rows(), $today, $own);
        foreach (HomeTileRules::tiles($tally) as ['tile' => $tile, 'section' => $section]) {
            $event->addTile($tile, null, $section);
        }
        foreach (HomeTileRules::stationTiles($own, $tally) as ['stationId' => $stationId, 'tile' => $tile]) {
            $event->addTile($tile, $stationId);
        }
    }

    /** Sprache des Admin-Benutzers (de-DE, sonst en-GB), damit die Bibliothek fertige Texte bekommt; Rückfall de-DE */
    private function userLocale(?string $userId): string
    {
        if ($userId === null || !preg_match('/^[0-9a-f]{32}$/i', $userId)) {
            return 'de-DE';
        }
        $code = $this->connection->fetchOne(
            'SELECT l.`code` FROM `user` u JOIN `locale` l ON l.`id` = u.`locale_id` WHERE u.`id` = :id',
            ['id' => hex2bin($userId)]
        );

        return \is_string($code) && $code !== '' ? $code : 'de-DE';
    }

    /** @return list<array<string, mixed>> offene Positionen der Datenprüfung (eine Abfrage) */
    private function rows(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT a.`status`, LOWER(HEX(a.`check_profile_id`)) AS checkProfileId, a.`payment_hold` AS paymentHold,
                    a.`external_request` AS externalRequest,
                    JSON_UNQUOTE(JSON_EXTRACT(oli.`payload`, \'$.ldDeliveryDate\')) AS due
               FROM `ld_proba_artwork` a
               JOIN `order_line_item` oli ON oli.`id` = a.`order_line_item_id` AND oli.`version_id` = a.`order_line_item_version_id`
              WHERE a.`status` IN (:statuses)
                 OR (a.`status` = :released AND (a.`payment_hold` IS NOT NULL OR a.`external_request` IS NOT NULL))',
            ['statuses' => HomeTileRules::activeStatuses(), 'released' => ArtworkStatus::RELEASED],
            ['statuses' => ArrayParameterType::STRING]
        );
    }
}
