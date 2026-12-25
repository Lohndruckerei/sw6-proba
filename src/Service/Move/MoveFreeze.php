<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Move;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * „Der Kunde merkt nichts“ (Ordo-Vertrag 1.52, 5.34.14): welche Positionen nach einem internen Verschieben eingefroren sind.
 * Ordos Lesedienst `ordo.move_info` nur über den Container, ohne Ordo-Klasse. Ohne Dienst bzw. bei Fehlern: nichts eingefroren.
 */
class MoveFreeze
{
    public const SERVICE_ID = 'ordo.move_info';

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Status, den der Kunde sieht; ohne Verschiebung ohne Anfrage an Ordo */
    public function customerStatus(ProbaArtworkEntity $artwork): string
    {
        $state = $artwork->getMoveState();

        return MoveRules::customerStatus($artwork->getStatus(), $state, MoveRules::active($state) && $this->isFrozen($artwork->getOrderLineItemId()));
    }

    public function isFrozen(string $lineItemId): bool
    {
        try {
            if (!$this->container->has(self::SERVICE_ID)) {
                return false;
            }
            $service = $this->container->get(self::SERVICE_ID);
            if (!\is_object($service) || !method_exists($service, 'forLineItems')) {
                return false;
            }
            $rows = $service->forLineItems([$lineItemId]);

            return \is_array($rows) && ($rows[$lineItemId]['frozen'] ?? false) === true;
        } catch (\Throwable $e) {
            $this->logger->warning('Proba: Einfrieren der Kundensicht nicht lesbar', ['lineItemId' => $lineItemId, 'exception' => $e->getMessage()]);

            return false;
        }
    }
}
