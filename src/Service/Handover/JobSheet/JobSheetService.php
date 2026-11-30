<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover\JobSheet;

use Shopware\Core\Checkout\Document\Service\DocumentGenerator;
use Shopware\Core\Checkout\Document\Struct\DocumentGenerateOperation;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

/**
 * Erzeugt das Auftragsblatt einer Übergabe als Shopware-Dokument (erscheint bei den Dokumenten der Bestellung) und
 * liefert das PDF für das Paket.
 */
class JobSheetService
{
    public function __construct(
        private readonly DocumentGenerator $documentGenerator,
        private readonly EntityRepository $documentRepository,
    ) {
    }

    /**
     * @return array{documentId: string, deepLinkCode: string, documentNumber: string|null, content: string}
     */
    public function generate(string $handoverId, string $orderId, Context $context): array
    {
        // Als Automatik erzeugen: Shopware legt dafür eine Version der Bestellung an und kopiert dabei auch geschützte
        // Felder anderer Plugins (z. B. Mensura-Einkaufspreise, Recht ld_mensura.purchase). Der Mitarbeiter braucht diese
        // Rechte für das Auftragsblatt nicht; wer übergeben hat, steht im Protokoll der Übergabe.
        $context = new Context(new SystemSource(), [], $context->getCurrencyId(), $context->getLanguageIdChain(), $context->getVersionId());

        $operation = new DocumentGenerateOperation($orderId, 'pdf', ['custom' => ['ldProbaHandoverId' => $handoverId]]);
        $result = $this->documentGenerator->generate(JobSheetRenderer::TYPE, [$orderId => $operation], $context);
        $errors = $result->getErrors();
        if ($errors !== []) {
            $error = reset($errors);
            throw new \RuntimeException($error instanceof \Throwable ? $error->getMessage() : 'Auftragsblatt nicht erzeugt');
        }
        $document = $result->getSuccess()->first();
        if ($document === null) {
            throw new \RuntimeException('Auftragsblatt nicht erzeugt');
        }
        $rendered = $this->documentGenerator->readDocument($document->getId(), $context, $document->getDeepLinkCode());
        if ($rendered === null || $rendered->getContent() === '') {
            throw new \RuntimeException('Auftragsblatt ohne Inhalt');
        }
        $entity = $this->documentRepository->search(new Criteria([$document->getId()]), $context)->getEntities()->first();
        $number = $entity?->getConfig()['documentNumber'] ?? null;

        return [
            'documentId' => $document->getId(),
            'deepLinkCode' => $document->getDeepLinkCode(),
            'documentNumber' => \is_scalar($number) ? (string) $number : null,
            'content' => $rendered->getContent(),
        ];
    }
}
