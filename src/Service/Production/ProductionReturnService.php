<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Production;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

/**
 * Zurück aus der Produktion (KONZEPT Q50, INTEGRATION.md, Opus 0.8): setzt eine übergebene Position wieder in die
 * Sichtung, wenn Opus „Daten fehlerhaft“ meldet. Der Kunde erfährt nichts automatisch; der Mitarbeiter entscheidet.
 * Läuft im System-Scope (der Opus-Mitarbeiter braucht keine Proba-Rechte), protokolliert aber mit seinem Namen.
 */
class ProductionReturnService
{
    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly LogWriter $logs,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $parsed aus ProductionReturnRules::parse()
     *
     * @return string Entscheidung (ProductionReturnRules::DECIDE_*) oder 'no_artwork'
     */
    public function handle(array $parsed, Context $context): string
    {
        return $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($parsed): string {
            $criteria = (new Criteria())->addFilter(new EqualsFilter('orderLineItemId', $parsed['lineItemId']));
            $criteria->addAssociation('order.orderCustomer');
            $criteria->addAssociation('orderLineItem');
            $criteria->addAssociation('files');
            $artwork = $this->artworkRepository->search($criteria, $c)->getEntities()->first();
            if (!$artwork instanceof ProbaArtworkEntity) {
                return 'no_artwork';
            }

            $previous = $artwork->getProductionReturn();
            $decision = ProductionReturnRules::decide($artwork->getStatus(), $artwork->getCurrentFileId(), $parsed['versionId'], $parsed['eventId'], $previous);
            if ($decision === ProductionReturnRules::DECIDE_DUPLICATE) {
                return $decision;
            }
            $returned = $decision === ProductionReturnRules::DECIDE_RETURN;
            $versionId = $parsed['versionId'] ?? $artwork->getCurrentFileId();
            $versionNumber = $versionId !== null ? $artwork->getFiles()?->get($versionId)?->getVersionNumber() : null;
            $record = ProductionReturnRules::record($previous, $parsed, $versionNumber, (new \DateTimeImmutable())->format(\DATE_ATOM), $returned);

            $this->artworkRepository->update([['id' => $artwork->getId(), 'productionReturn' => $record]], $c);
            $artwork->setProductionReturn($record);
            $this->log($artwork, $returned ? 'artwork.production_returned' : 'artwork.production_return_ignored', [
                'stationName' => $parsed['stationName'], 'jobNumber' => $parsed['jobNumber'], 'reasonCode' => $parsed['reasonCode'],
                'reason' => $parsed['reason'], 'versionNumber' => $versionNumber,
            ] + ($returned ? ['count' => $record['count']] : ['ignored' => $decision, 'status' => $artwork->getStatus()]), $parsed, $c);

            if ($returned) {
                $this->workflow->setStatus($artwork, ArtworkStatus::MANUAL_REVIEW, ProductionReturnRules::REASON, $c);
            } else {
                $this->logger->info('Proba: Rückmeldung aus der Produktion nicht übernommen', ['lineItemId' => $parsed['lineItemId'], 'decision' => $decision]);
            }

            return $decision;
        });
    }

    /**
     * @param array<string, mixed> $value
     * @param array<string, mixed> $parsed
     */
    private function log(ProbaArtworkEntity $artwork, string $action, array $value, array $parsed, Context $context): void
    {
        $this->logs->write($context, [
            'artworkId' => $artwork->getId(),
            'artworkFileId' => $artwork->getCurrentFileId(),
            'action' => $action,
            'newValue' => $value + ['eventId' => $parsed['eventId'], 'jobId' => $parsed['jobId'], 'actorName' => $parsed['actorName'], 'channel' => 'opus'],
            'reason' => ProductionReturnRules::REASON,
            'actorType' => $parsed['actorUserId'] !== null ? LogActor::USER : LogActor::INTEGRATION,
            'userId' => $parsed['actorUserId'],
        ]);
    }
}
