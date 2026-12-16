<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Cancel;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

/**
 * Schließt Akten, deren Position oder Bestellung storniert wurde (CancelRules). Läuft im System-Scope und über den
 * einzigen Weg für Statuswechsel (`ArtworkWorkflowService::setStatus`): Protokoll mit Grund und Ereignis
 * `proba.artwork.status_changed`. Fehler an einer Akte halten die anderen und den Auslöser nie auf.
 */
class ArtworkCancelService
{
    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return int Anzahl der geschlossenen Akten */
    public function cancelLineItem(string $lineItemId, Context $context): int
    {
        return $this->cancel(new EqualsFilter('orderLineItemId', $lineItemId), CancelRules::REASON_POSITION, $context);
    }

    /** @return int Anzahl der geschlossenen Akten */
    public function cancelOrder(string $orderId, Context $context): int
    {
        return $this->cancel(new EqualsFilter('orderId', $orderId), CancelRules::REASON_ORDER, $context);
    }

    private function cancel(EqualsFilter $filter, string $reason, Context $context): int
    {
        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($filter, $reason): int {
            $criteria = (new Criteria())->addFilter($filter)->addAssociation('order.orderCustomer')->addAssociation('orderLineItem');
            $closed = 0;
            foreach ($this->artworkRepository->search($criteria, $c)->getEntities() as $artwork) {
                if (!CancelRules::applies($artwork->getStatus())) {
                    continue;
                }
                try {
                    $this->workflow->setStatus($artwork, ArtworkStatus::CANCELLED, $reason, $c);
                    ++$closed;
                } catch (\Throwable $e) {
                    $this->logger->error('Proba: Akte beim Storno nicht geschlossen', ['artworkId' => $artwork->getId(), 'exception' => $e->getMessage()]);
                }
            }

            return $closed;
        });
    }
}
