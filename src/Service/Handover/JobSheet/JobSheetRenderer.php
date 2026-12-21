<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover\JobSheet;

use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ProbaArtworkFileEntity;
use Lohndruckerei\Proba\Core\Content\Handover\ProbaHandoverEntity;
use Lohndruckerei\Proba\Migration\Migration1795500600ProbaJobSheet;
use Shopware\Core\Checkout\Document\Renderer\AbstractDocumentRenderer;
use Shopware\Core\Checkout\Document\Renderer\DocumentRendererConfig;
use Shopware\Core\Checkout\Document\Renderer\OrderDocumentCriteriaFactory;
use Shopware\Core\Checkout\Document\Renderer\RendererResult;
use Shopware\Core\Checkout\Document\Service\DocumentConfigLoader;
use Shopware\Core\Checkout\Document\Service\DocumentFileRendererRegistry;
use Shopware\Core\Checkout\Document\Struct\DocumentGenerateOperation;
use Shopware\Core\Checkout\DocumentV2\Struct\RenderedDocument;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\System\NumberRange\ValueGenerator\NumberRangeValueGeneratorInterface;

/**
 * Renderer des Dokumenttyps „Auftragsblatt Druckdaten“ (`ld_proba_job_sheet`, uebergabe.md 4.1). Wird über den
 * Shopware-DocumentGenerator mit `config.custom.ldProbaHandoverId` aufgerufen (HandoverService) und rendert
 * `@LdProba/documents/job_sheet.html.twig` mit `ldProba` (JobSheetData) neben den üblichen Dokument-Variablen.
 */
class JobSheetRenderer extends AbstractDocumentRenderer
{
    public const TYPE = Migration1795500600ProbaJobSheet::TYPE;
    public const TEMPLATE = '@LdProba/documents/job_sheet.html.twig';

    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $handoverRepository,
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $userRepository,
        private readonly DocumentConfigLoader $documentConfigLoader,
        private readonly NumberRangeValueGeneratorInterface $numberRangeValueGenerator,
        private readonly DocumentFileRendererRegistry $fileRendererRegistry,
    ) {
    }

    public function supports(): string
    {
        return self::TYPE;
    }

    public function render(array $operations, Context $context, DocumentRendererConfig $rendererConfig): RendererResult
    {
        $result = new RendererResult();
        foreach ($operations as $orderId => $operation) {
            /** @var DocumentGenerateOperation $operation */
            try {
                $criteria = OrderDocumentCriteriaFactory::create([$operation->getOrderId()], $rendererConfig->deepLinkCode, self::TYPE);
                $order = $this->orderRepository->search($criteria, $context)->getEntities()->first();
                if (!$order instanceof OrderEntity) {
                    throw new \RuntimeException('Bestellung fehlt: ' . $operation->getOrderId());
                }
                $languageId = $order->getLanguageId();
                $context = $context->assign(['languageIdChain' => array_values(array_unique(array_filter([$languageId, ...$context->getLanguageIdChain()])))]);

                $config = clone $this->documentConfigLoader->load(self::TYPE, $order->getSalesChannelId(), $context);
                $config->merge($operation->getConfig());
                $number = $config->getDocumentNumber() ?: $this->numberRangeValueGenerator->getValue(
                    Migration1795500600ProbaJobSheet::NUMBER_RANGE, $context, $order->getSalesChannelId(), $operation->isPreview()
                );
                $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
                $custom = $operation->getConfig()['custom'] ?? [];
                $config->merge([
                    'documentNumber' => $number,
                    'documentDate' => $operation->getConfig()['documentDate'] ?? $now,
                    'custom' => $custom + ['jobSheetNumber' => $number],
                ]);

                $operation->setOrderVersionId($this->orderRepository->createVersion($order->getId(), $context, 'document'));

                $doc = new RenderedDocument($number, $config->buildName(), $operation->getFileType(), $config->jsonSerialize());
                if ($operation->isStatic()) {
                    $result->addSuccess($orderId, $doc);
                    continue;
                }

                $locale = $order->getLanguage()?->getLocale()?->getCode() ?? 'de-DE';
                $data = $this->data($order, (string) ($custom['ldProbaHandoverId'] ?? ''), $locale, $context);
                $doc->setParameters(['ldProba' => $data]);
                $doc->setTemplate(self::TEMPLATE);
                $doc->setOrder($order);
                $doc->setContext($context);
                $doc->setContent($this->fileRendererRegistry->render($doc));

                $result->addSuccess($orderId, $doc);
            } catch (\Throwable $e) {
                $result->addError($orderId, $e);
            }
        }

        return $result;
    }

    public function getDecorated(): AbstractDocumentRenderer
    {
        throw new DecorationPatternException(self::class);
    }

    /**
     * Inhalt des Blatts ohne PDF (Prüfung in den Shop-Tests, später Vorschau im Arbeitsplatz).
     *
     * @return array<string, mixed>
     */
    public function preview(string $orderId, string $handoverId, Context $context): array
    {
        $order = $this->orderRepository->search(OrderDocumentCriteriaFactory::create([$orderId]), $context)->getEntities()->first();
        if (!$order instanceof OrderEntity) {
            throw new \RuntimeException('Bestellung fehlt: ' . $orderId);
        }

        return $this->data($order, $handoverId, $order->getLanguage()?->getLocale()?->getCode() ?? 'de-DE', $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(OrderEntity $order, string $handoverId, string $locale, Context $context): array
    {
        $handover = $handoverId !== '' ? $this->handoverRepository->search(new Criteria([$handoverId]), $context)->getEntities()->first() : null;
        if (!$handover instanceof ProbaHandoverEntity) {
            throw new \RuntimeException('Übergabe fehlt: ' . $handoverId);
        }
        $criteria = (new Criteria([$handover->getArtworkId()]))->addAssociation('files.checkItems')->addAssociation('files.acknowledgements');
        $artwork = $this->artworkRepository->search($criteria, $context)->getEntities()->first();
        if (!$artwork instanceof ProbaArtworkEntity) {
            throw new \RuntimeException('Druckdaten fehlen: ' . $handover->getArtworkId());
        }
        $file = $artwork->getFiles()?->get($handover->getArtworkFileId());
        if (!$file instanceof ProbaArtworkFileEntity) {
            throw new \RuntimeException('Version fehlt: ' . $handover->getArtworkFileId());
        }
        $lineItem = $order->getLineItems()?->get($artwork->getOrderLineItemId());
        $payload = $lineItem?->getPayload() ?? [];
        $mensura = \is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : [];
        $options = \is_array($mensura['configuration']['options'] ?? null) ? $mensura['configuration']['options'] : [];
        // G-12: lesbare Optionen (Gruppenname + Wertname wie im Warenkorb) und Material aus dem eingefrorenen Mensura-Payload
        $optionRows = [];
        foreach (\is_array($mensura['options'] ?? null) ? $mensura['options'] : [] as $row) {
            if (\is_array($row) && isset($row['groupName'], $row['valueName']) && \is_string($row['groupName']) && \is_string($row['valueName'])) {
                $optionRows[] = ['label' => $row['groupName'], 'value' => $row['valueName'], 'group' => (string) ($row['group'] ?? '')];
            }
        }
        $material = \is_string($mensura['material']['name'] ?? null) ? $mensura['material']['name'] : null;

        $delivery = $order->getDeliveries()?->first();
        $customer = $order->getOrderCustomer();

        $userIds = [];
        foreach ($file->getCheckItems() ?? [] as $item) {
            if ($item->getDoneByUserId() !== null) {
                $userIds[] = $item->getDoneByUserId();
            }
        }
        $users = [];
        if ($userIds !== []) {
            foreach ($this->userRepository->search(new Criteria(array_values(array_unique($userIds))), $context)->getEntities() as $user) {
                $users[$user->getId()] = trim($user->getFirstName() . ' ' . $user->getLastName()) ?: $user->getUsername();
            }
        }
        $items = $file->getCheckItems()?->getElements() ?? [];
        usort($items, static fn ($a, $b): int => $a->getPosition() <=> $b->getPosition());

        return JobSheetData::build(
            [
                'number' => $order->getOrderNumber(),
                'date' => $order->getOrderDateTime()->format(\DATE_ATOM),
                'customerName' => $customer !== null ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : '',
                'company' => (string) $customer?->getCompany(),
                // G-12: der im Shop genannte Liefertermin (mit Betriebsferien) vor dem Versandfenster der Lieferung
                'deliveryDate' => (\is_string($payload['ldDeliveryDate'] ?? null) ? $payload['ldDeliveryDate'] : null) ?? $delivery?->getShippingDateLatest()?->format(\DATE_ATOM) ?? (\is_string($mensura['deliveryDate'] ?? null) ? $mensura['deliveryDate'] : null),
                'shippingMethod' => $delivery?->getShippingMethod()?->getTranslation('name') ?? $delivery?->getShippingMethod()?->getName(),
            ],
            [
                'position' => $lineItem?->getPosition(),
                'label' => $lineItem?->getLabel(),
                'quantity' => $lineItem?->getQuantity(),
                'options' => $options,
                'optionRows' => $optionRows,
                'material' => $material,
            ],
            ['target' => $artwork->getTarget() ?? [], 'cutContourColor' => $artwork->getCutContourColor()],
            [
                'number' => $file->getVersionNumber(),
                'fileName' => $file->getFileName(),
                'pageCount' => $file->getPageCount(),
                'pageList' => $file->getAnalysis()['pageList'] ?? [],
                'distribution' => $file->getDistribution() ?? [],
                'answers' => $file->getAnswers() ?? [],
            ],
            array_map(static fn ($item): array => [
                'ruleKey' => $item->getRuleKey(), 'result' => $item->getResult(), 'done' => $item->getDone(),
                'doneBy' => $item->getDoneByUserId() !== null ? ($users[$item->getDoneByUserId()] ?? null) : null, 'note' => $item->getNote(),
            ], array_values($items)),
            array_values(array_map(static fn ($ack): array => [
                'ruleKey' => $ack->getRuleKey(), 'wording' => $ack->getWording(),
                'acknowledgedAt' => $ack->getAcknowledgedAt()->format(\DATE_ATOM), 'source' => $ack->getSource(),
            ], $file->getAcknowledgements()?->getElements() ?? [])),
            ['target' => $handover->getTarget(), 'supplierName' => $handover->getSupplierName()],
            $locale,
        );
    }
}
