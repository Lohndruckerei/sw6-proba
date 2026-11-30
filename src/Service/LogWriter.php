<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service;

use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Schreibt ld_proba_log: jede Status- und Datenänderung mit wer (bzw. Automatik), wann und Grund.
 */
class LogWriter
{
    public function __construct(private readonly EntityRepository $logRepository)
    {
    }

    /**
     * @param array{artworkId?: string|null, artworkFileId?: string|null, uploadId?: string|null} $ref
     * @param array<string, mixed>|null                                                            $oldValue
     * @param array<string, mixed>|null                                                            $newValue
     */
    public function customer(SalesChannelContext $context, array $ref, string $action, ?array $oldValue = null, ?array $newValue = null, ?string $reason = null): void
    {
        $customer = $context->getCustomer();
        $this->write($context->getContext(), $ref + [
            'action' => $action,
            'oldValue' => $oldValue,
            'newValue' => $newValue,
            'reason' => $reason,
            'actorType' => $customer !== null ? LogActor::CUSTOMER : LogActor::SYSTEM,
            'customerId' => $customer?->getId(),
            'actorName' => $customer !== null ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : null,
        ]);
    }

    /**
     * @param array<string, mixed> $data Felder von ld_proba_log; actorType wird aus dem Kontext ergänzt, wenn er fehlt
     */
    public function write(Context $context, array $data): void
    {
        if (!isset($data['actorType'])) {
            $source = $context->getSource();
            $data['actorType'] = $source instanceof AdminApiSource && $source->getUserId() !== null ? LogActor::USER : LogActor::SYSTEM;
            $data['userId'] ??= $source instanceof AdminApiSource ? $source->getUserId() : null;
        }

        $this->logRepository->create([$data], $context);
    }
}
