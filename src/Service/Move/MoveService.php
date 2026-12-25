<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Move;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

/**
 * „Verschieben“ in die Datenprüfung annehmen bzw. rückgängig machen (Ordo-Vertrag 1.52, 5.34.6). Der Aufrufer reicht
 * Ordos Ereignis durch; die Rückgabe ist null oder der Text für `fail`.
 */
class MoveService
{
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly LogWriter $logs,
    ) {
    }

    /**
     * @param array<string, mixed> $info siehe MoveRules::record()
     */
    public function accept(string $lineItemId, array $info, ?string $userId, Context $context): ?string
    {
        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($lineItemId, $info, $userId): ?string {
            $artwork = $this->artworkByLine($lineItemId, $c);
            if ($artwork === null) {
                return 'Zu dieser Position gibt es keine Druckdaten in der Datenprüfung.';
            }
            if (($artwork->getMoveState()['moveId'] ?? null) === ($info['moveId'] ?? null)) {
                return null; // schon übernommen
            }
            $next = MoveRules::statusAfterMove($artwork->getStatus(), $artwork->getCheckOption());
            $state = MoveRules::record($info, $artwork->getStatus(), $next, $artwork->getCurrentFileId(), (new \DateTimeImmutable())->format(\DATE_ATOM));
            $this->artworkRepository->update([['id' => $artwork->getId(), 'moveState' => $state]], $c);
            $artwork->setMoveState($state);
            $this->log($artwork, 'artwork.moved_in', $state, MoveRules::label($state), $userId, $c);
            $this->workflow->setStatus($artwork, $next, MoveRules::label($state) ?? MoveRules::REASON, $c, silent: true);

            return null;
        });
    }

    public function undo(string $lineItemId, string $moveId, ?string $userId, Context $context): ?string
    {
        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($lineItemId, $moveId, $userId): ?string {
            $artwork = $this->artworkByLine($lineItemId, $c);
            if ($artwork === null) {
                return 'Zu dieser Position gibt es keine Druckdaten in der Datenprüfung.';
            }
            $state = $artwork->getMoveState();
            $error = MoveRules::undoError($state, $moveId, $artwork->getStatus(), $artwork->getCurrentFileId());
            if ($error !== null) {
                return $error;
            }
            $state['undoneAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
            $this->artworkRepository->update([['id' => $artwork->getId(), 'moveState' => $state]], $c);
            $artwork->setMoveState($state);
            $this->log($artwork, 'artwork.move_undone', $state, 'Verschieben rückgängig gemacht', $userId, $c);
            $this->workflow->setStatus($artwork, (string) $state['previousStatus'], 'Verschieben rückgängig gemacht', $c, silent: true);

            return null;
        });
    }

    /** Die Verschiebung ist erledigt: übergeben oder der Kunde ist bewusst wieder gefragt */
    public function close(string $artworkId, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($artworkId): void {
            $artwork = $this->artworkRepository->search(new Criteria([$artworkId]), $c)->getEntities()->first();
            if (!$artwork instanceof ProbaArtworkEntity || !MoveRules::active($artwork->getMoveState())) {
                return;
            }
            $state = ['closedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM)] + $artwork->getMoveState();
            $this->artworkRepository->update([['id' => $artworkId, 'moveState' => $state]], $c);
        });
    }

    private function artworkByLine(string $lineItemId, Context $context): ?ProbaArtworkEntity
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('orderLineItemId', $lineItemId))->addAssociation('order.orderCustomer')->addAssociation('orderLineItem');
        $artwork = $this->artworkRepository->search($criteria, $context)->getEntities()->first();

        return $artwork instanceof ProbaArtworkEntity ? $artwork : null;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function log(ProbaArtworkEntity $artwork, string $action, array $state, ?string $reason, ?string $userId, Context $context): void
    {
        $this->logs->write($context, [
            'artworkId' => $artwork->getId(),
            'artworkFileId' => $artwork->getCurrentFileId(),
            'action' => $action,
            'newValue' => ['moveId' => $state['moveId'], 'previousStatus' => $state['previousStatus'], 'actorName' => $state['userName'], 'channel' => 'ordo'],
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
            'actorType' => $userId !== null ? LogActor::USER : LogActor::INTEGRATION,
            'userId' => $userId,
        ]);
    }
}
