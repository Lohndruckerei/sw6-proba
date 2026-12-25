<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Move\MoveFreeze;
use Lohndruckerei\Proba\Service\Move\MoveRules;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovedEvent;
use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Volltest 2, V-4: Gibt der Kunde den Korrekturabzug frei (Link, Konto, Portal), geht die Akte in einem Schritt an die Produktion,
 * wenn das Ziel eindeutig ist (wie „Weiter an Produktion“ in der Akte, G-6): Ziel bekannt, keine Wahl, höchstens eine aktive
 * Schnittstelle, keine übernommenen Daten (`reuse`). Sonst bleibt die Akte freigegeben und Dora übergibt wie bisher. Ein Fehler
 * hält die Kundenfreigabe nie auf.
 */
class CustomerApprovalReleaseSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly HandoverService $handovers,
        private readonly ArtworkWorkflowService $workflow,
        private readonly LoggerInterface $logger,
        private readonly MoveFreeze $freeze,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ArtworkApprovedEvent::EVENT_NAME => ['onApproved', -200]];
    }

    public function onApproved(ArtworkApprovedEvent $event): void
    {
        $values = $event->getArtwork();
        if (($values['source'] ?? null) !== 'customer' || !\is_string($values['id'] ?? null)) {
            return;
        }
        $context = $event->getContext();
        try {
            $destination = $this->handovers->destination($values['id'], $context);
            $interfaces = array_filter((array) ($destination['interfaces'] ?? []), static fn ($entry): bool => (bool) ($entry['active'] ?? false));
            if ($destination === null || ($destination['target'] ?? null) === null || ($destination['chooseable'] ?? false) || \count($interfaces) > 1) {
                return;
            }
            $artwork = $this->workflow->load($values['id'], $context);
            if (ReuseRules::view($artwork->getReuse()) !== null) {
                return;
            }
            // intern angehalten (Ordo 5.34.14): die Freigabe ist gespeichert und sichtbar, übergeben wird von Hand
            if (MoveRules::active($artwork->getMoveState()) || $this->freeze->isFrozen($artwork->getOrderLineItemId())) {
                return;
            }
            $interfaceId = $interfaces !== [] ? (string) (array_values($interfaces)[0]['id'] ?? '') : '';
            $this->handovers->release($values['id'], $artwork->getCurrentFileId(), null, $interfaceId !== '' ? $interfaceId : null, null, $context);
        } catch (\Throwable $e) {
            $this->logger->warning('Automatische Übergabe nach Kundenfreigabe nicht möglich: ' . $e->getMessage(), ['artworkId' => $values['id']]);
        }
    }
}
