<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Order;

use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\DeliveryType;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkCollection;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileStatus;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckOrigin;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\KeptFormat;
use Lohndruckerei\Proba\Core\Content\Log\LogActor;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkApprovedEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkAwaitingEvent;
use Lohndruckerei\Proba\Core\Event\Flow\ArtworkReceivedEvent;
use Lohndruckerei\Proba\Service\Cart\CartArtworkService;
use Lohndruckerei\Proba\Service\Naming\BaseNumberService;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldRules;
use Lohndruckerei\Proba\Service\Payment\PaymentHoldService;
use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Lohndruckerei\Proba\Service\QuickCheck\ContourCheck;
use Lohndruckerei\Proba\Service\QuickCheck\ManualItems;
use Lohndruckerei\Proba\Service\QuickCheck\PartsPages;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Service\Reorder\CartReuseRules;
use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkTriage;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Bestellabschluss (KONZEPT 3.1): je Position mit Druckdaten ein ld_proba_artwork mit Status (3.3), Lieferweg,
 * Daten-Option und Sollwerten; die Uploads der Position werden zu Versionen (ld_proba_artwork_file) mit
 * Checkliste aus der Schnellprüfung (PRUEFREGELN 4). Dateien wandern nach `ld-proba/artwork/{artworkId}/`,
 * Kundenfreigaben hängen danach an der Version. Uploads bleiben als gesperrter Verweis erhalten.
 *
 * Darf die Bestellung nie verhindern: Fehler werden protokolliert, die Position fehlt dann in Proba und kann
 * vom Mitarbeiter nachgetragen werden.
 */
class OrderArtworkService
{
    private const DIR = 'ld-proba/artwork/';

    /**
     * @param EntityRepository<ProbaArtworkCollection> $artworkRepository
     */
    public function __construct(
        private readonly EntityRepository $artworkRepository,
        private readonly EntityRepository $uploadRepository,
        private readonly EntityRepository $acknowledgementRepository,
        private readonly UploadService $uploads,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly LoggerInterface $logger,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly DeepCheckService $deepCheck,
        private readonly ArtworkWorkflowService $workflow,
        private readonly PaymentHoldService $paymentHold,
        private readonly CheckProfileResolver $profiles,
        private readonly ArtworkPartsService $parts,
    ) {
    }

    /**
     * @return list<string> angelegte Artwork-IDs
     */
    public function createForOrder(OrderEntity $order, SalesChannelContext $context): array
    {
        $lineItems = $order->getLineItems()?->getElements() ?? [];
        $printable = array_values(array_filter($lineItems, static fn (OrderLineItemEntity $li): bool => self::requiresArtwork($li)));
        if ($printable === []) {
            return [];
        }

        $existing = $this->existingLineItems(array_map(static fn (OrderLineItemEntity $li): string => $li->getId(), $printable), $context);
        $created = [];
        // Zahlungstor (Q51, Admin-API 0.12): Ordo sagt, ob die Bestellung auf die Zahlung wartet; ohne Ordo nie
        $hold = null;
        if (array_diff_key(array_flip(array_map(static fn (OrderLineItemEntity $li): string => $li->getId(), $printable)), $existing) !== []) {
            $hold = PaymentHoldRules::onCreate($this->paymentHold->clearance($order->getId()), (new \DateTimeImmutable())->format(\DATE_ATOM));
        }
        foreach ($printable as $lineItem) {
            if (isset($existing[$lineItem->getId()])) {
                continue;
            }
            try {
                $artwork = $this->createForLineItem($order, $lineItem, $context, $hold);
                $created[] = $artwork['id'];
            } catch (\Throwable $e) {
                $this->logger->error('Proba: Druckdaten der Position nicht übernommen', [
                    'orderId' => $order->getId(), 'lineItemId' => $lineItem->getId(), 'error' => $e->getMessage(),
                ]);
                continue;
            }
            try {
                $this->dispatch($order, $artwork, $context);
            } catch (\Throwable $e) {
                $this->logger->error('Proba: Ereignis zur Position fehlgeschlagen', [
                    'artworkId' => $artwork['id'], 'status' => $artwork['status'], 'error' => $e->getMessage(),
                ]);
            }
            if ($artwork['receivedAt'] !== null && $hold === null) {
                // Tiefenprüfung bei „Mit Datencheck“ (asynchron, wirft nie); bei Zahlungstor erst nach der Klärung
                $this->deepCheck->scheduleArtwork($artwork['id'], $context->getContext());
            }
        }

        return $created;
    }

    public static function requiresArtwork(OrderLineItemEntity $lineItem): bool
    {
        $payload = $lineItem->getPayload() ?? [];
        if (\is_array($payload[CartArtworkService::MENSURA_KEY]['configuration'] ?? null)) {
            return true;
        }

        return ($payload[CartArtworkService::PAYLOAD_KEY]['required'] ?? false) === true;
    }

    /**
     * @param array<string, mixed>|null $hold Zahlungstor (PaymentHoldRules::onCreate) oder null
     *
     * @return array<string, mixed> Werte für die Ereignisse (id, status, delivery, lineItemId, …)
     */
    private function createForLineItem(OrderEntity $order, OrderLineItemEntity $lineItem, SalesChannelContext $context, ?array $hold = null): array
    {
        $payload = $lineItem->getPayload() ?? [];
        $artwork = (\is_array($payload[CartArtworkService::PAYLOAD_KEY] ?? null) ? $payload[CartArtworkService::PAYLOAD_KEY] : []) + [
            'delivery' => null, 'uploadIds' => [], 'external' => null, 'distribution' => [], 'cutContourColor' => null, 'answers' => [], 'contours' => null,
        ];
        $mensura = \is_array($payload[CartArtworkService::MENSURA_KEY] ?? null) ? $payload[CartArtworkService::MENSURA_KEY] : [];
        $configuration = $mensura['configuration'] ?? null;
        $target = \is_array($configuration)
            ? TargetResolver::fromConfiguration($configuration, $lineItem->getQuantity(), \is_array($mensura['holes'] ?? null) ? $mensura['holes'] : null, TargetResolver::printOf($mensura))
            : null;
        $checkOption = $target['checkOption'] ?? null;

        $uploads = $artwork['delivery'] === DeliveryType::UPLOAD
            ? $this->uploads->loadMany(array_map('strval', (array) $artwork['uploadIds']), $context)
            : [];
        // Reihenfolge von uploadIds = Teile a, b … (Store-API 0.9)
        $uploads = array_values(array_filter(array_map(static fn ($id) => $uploads[(string) $id] ?? null, (array) $artwork['uploadIds'])));
        $uploads = array_values(array_filter($uploads, static fn (ProbaUploadEntity $u): bool => $u->getArtworkFileId() === null && $u->getStoragePath() !== null));

        // Bohrungen aus der Datei gegen die Bestellung (i8-5 a): Abweichung → Sichtung mit Korrekturabzug
        $hole = \is_array($artwork['contours']['hole'] ?? null) ? $artwork['contours']['hole'] : null;
        // PT-2: das wirksame Prüfprofil (das spezifischste passende) bleibt an der Akte, Dora und der Listenfilter brauchen es
        $profile = $this->profiles->resolve($target, $context->getContext());
        $profileId = $profile['profileIds'] !== [] ? end($profile['profileIds']) : null;
        $deviations = $uploads !== [] && $hole !== null
            ? ContourCheck::deviations($hole, $target, $profile['rules'])
            : [];

        // Nachbestellung „Dieselben Druckdaten“ (0.8.4): ohne eigene Datei bleibt die Position `missing`; die Daten
        // übernimmt danach ld_partnerportal.reorder.placed (ReorderService, Q49). Hier nur im Protokoll vermerken.
        $origin = CartReuseRules::originOf($payload);
        $reorderReuse = $origin !== null && $origin['artwork'] === ReuseRules::REUSE && $uploads === [];

        $artworkId = Uuid::randomHex();
        $baseNumber = BaseNumberService::fromOrder($order, $lineItem); // „270001 - 1“ (Nummernschema, Store-API 0.9)
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $customerId = $context->getCustomer()?->getId() ?? $order->getOrderCustomer()?->getCustomerId();

        $files = [];
        $moves = [];
        $merge = null;
        if (\count($uploads) > 1) {
            // ab 0.9 (p25-1 a): mehrere Dateien = Teile a, b … einer Version, nach der Bestellung zusammengeführt
            $fileId = Uuid::randomHex();
            $filePath = self::DIR . $artworkId . '/' . $fileId;
            $combined = ArtworkPartsService::combine($uploads, $filePath, $context->getLanguageInfo()->localeCode);
            $ids = array_map(static fn (ProbaUploadEntity $u): string => $u->getId(), $uploads);
            foreach ($uploads as $index => $upload) {
                $moves[] = [$upload, ArtworkPartsService::pathOf($combined, $index, $filePath), $fileId];
            }
            $merge = ['fileId' => $fileId, 'path' => $filePath, 'parts' => $combined['parts']];
            $files[] = [
                'id' => $fileId,
                'versionNumber' => 1,
                'status' => ArtworkFileStatus::CURRENT,
                'source' => ArtworkFileSource::CUSTOMER,
                'uploadId' => $uploads[0]->getId(),
                'customerId' => $customerId,
                'storagePath' => $filePath,
                'distribution' => array_values(array_filter((array) $artwork['distribution'], static fn ($row): bool => \is_array($row) && \in_array($row['uploadId'] ?? null, $ids, true))),
                'answers' => PartsPages::keep((array) ($artwork['answers'] ?? []), $ids), // Seitenfrage: nur die Antwort an Teil a zählt
                'checkItems' => self::checkItems($combined['quickCheck'], $combined['analysis']['manualItems'] ?? [], $deviations, self::acknowledged($artwork, $ids)),
            ] + array_intersect_key($combined, array_flip(['fileName', 'size', 'mimeType', 'sha256', 'type', 'pageCount', 'colorSpace', 'analysis', 'quickCheck', 'quickCheckStatus', 'parts']));
        }
        foreach ($merge === null ? $uploads : [] as $index => $upload) {
            $fileId = Uuid::randomHex();
            $filePath = self::DIR . $artworkId . '/' . $fileId;
            $moves[] = [$upload, $filePath, $fileId];
            $quickCheck = $upload->getQuickCheck() ?? [];
            $files[] = [
                'id' => $fileId,
                'versionNumber' => $index + 1,
                'status' => ArtworkFileStatus::CURRENT,
                'source' => ArtworkFileSource::CUSTOMER,
                'uploadId' => $upload->getId(),
                'customerId' => $customerId,
                'fileName' => $upload->getFileName(),
                'size' => $upload->getSize(),
                'mimeType' => $upload->getMimeType(),
                'sha256' => $upload->getSha256(),
                'type' => $upload->getType(),
                'storagePath' => $filePath,
                'pageCount' => $upload->getPageCount(),
                'colorSpace' => $upload->getColorSpace(),
                'analysis' => $upload->getAnalysis(),
                'quickCheck' => $quickCheck,
                'quickCheckStatus' => $upload->getQuickCheckStatus(),
                'distribution' => array_values(array_filter((array) $artwork['distribution'], static fn ($row): bool => \is_array($row) && ($row['uploadId'] ?? null) === $upload->getId())),
                'answers' => array_values(array_filter((array) ($artwork['answers'] ?? []), static fn ($row): bool => \is_array($row) && ($row['uploadId'] ?? null) === $upload->getId())),
                'checkItems' => self::checkItems($quickCheck, $upload->getAnalysis()['manualItems'] ?? [], $index === 0 ? $deviations : [], self::acknowledged($artwork, [$upload->getId()])),
            ];
        }

        // Mit Daten: Einordnung nach Daten-Option und Schnellprüfung (K3); ohne Daten: warten
        $triage = $files !== [] ? ArtworkTriage::decide($checkOption, $files[0]['quickCheck'], $deviations) : null;
        $status = match (true) {
            $triage !== null => $triage['status'],
            $artwork['delivery'] === DeliveryType::EXTERNAL => ArtworkStatus::EXTERNAL_PENDING,
            default => ArtworkStatus::MISSING, // „später“, ohne Wahl (z. B. Bestellung aus der Administration) oder Uploads weg
        };

        $this->artworkRepository->create([[
            'id' => $artworkId,
            'orderId' => $order->getId(),
            'orderLineItemId' => $lineItem->getId(),
            'baseNumber' => $baseNumber,
            'status' => $status,
            'delivery' => $artwork['delivery'],
            'externalChannel' => \is_array($artwork['external']) ? ($artwork['external']['channel'] ?? null) : null,
            'externalNote' => \is_array($artwork['external']) ? ($artwork['external']['note'] ?? null) : null,
            'checkOption' => $checkOption,
            'cutContourColor' => \is_string($artwork['cutContourColor']) ? $artwork['cutContourColor'] : null,
            'target' => $target,
            'checkProfileId' => $profileId,
            'receivedAt' => $uploads !== [] ? $now : null,
            'files' => $files,
            'currentFileId' => null,
            'paymentHold' => $hold,
            'logs' => array_merge([[
                'action' => 'artwork.created',
                'newValue' => ['status' => $status, 'delivery' => $artwork['delivery'], 'files' => \count($files), 'orderNumber' => $order->getOrderNumber()]
                    + ($reorderReuse ? ['reorderReuse' => ['sourceOrderId' => $origin['sourceOrderId'], 'sourceLineItemId' => $origin['sourceLineItemId']]] : []),
                'reason' => 'Bestellung ' . $order->getOrderNumber() . ($triage !== null ? ' – ' . $triage['reason'] : '')
                    . ($reorderReuse ? ' – Nachbestellung: Druckdaten der Quellposition werden übernommen' : ''),
                'actorType' => $customerId !== null ? LogActor::CUSTOMER : LogActor::SYSTEM,
                'customerId' => $customerId,
            ]], $hold === null ? [] : [[
                // Zahlungstor (Q51): Bestellung wartet auf die Zahlung (Ordo-Lesedienst)
                'action' => 'artwork.payment_hold_set',
                'newValue' => ['paymentHold' => PaymentHoldRules::view($hold), 'orderNumber' => $order->getOrderNumber(), 'channel' => 'ordo'],
                'reason' => 'Bestellung wartet auf die Zahlung (Ordo)',
                'actorType' => LogActor::INTEGRATION,
            ]]),
        ]], $context->getContext());

        if ($files !== []) {
            // aktuelle Version = erste Datei (bei mehreren Dateien je Motiv sind alle „current“)
            $this->artworkRepository->update([['id' => $artworkId, 'currentFileId' => $files[0]['id']]], $context->getContext());
        }

        foreach ($moves as [$upload, $path, $fileId]) {
            $this->adopt($artworkId, $upload, $path, $fileId, $context);
        }
        if ($merge !== null) {
            $this->mergeParts($artworkId, $merge, $customerId, $context);
        }
        // ab Admin-API 0.13: Zeitpunkte je Version (automatisch freigegeben bei „Kein Datencheck“)
        if ($files !== [] && $status === ArtworkStatus::APPROVED) {
            $this->artworkRepository->update([['id' => $artworkId, 'files' => [['id' => $files[0]['id'], 'approvedAt' => $now, 'approvedBy' => 'automatic', 'checkedAt' => $now]]]], $context->getContext());
        }

        return [
            'id' => $artworkId,
            'baseNumber' => $baseNumber,
            'status' => $status,
            'delivery' => $artwork['delivery'],
            'lineItemId' => $lineItem->getId(),
            'lineItemLabel' => $lineItem->getLabel(),
            'externalChannel' => \is_array($artwork['external']) ? ($artwork['external']['channel'] ?? null) : null,
            'externalNote' => \is_array($artwork['external']) ? ($artwork['external']['note'] ?? null) : null,
            'receivedAt' => $uploads !== [] ? $now : null,
            // nur für proba.artwork.status_changed, nicht in den übrigen Ereignissen
            '_reason' => 'Bestellung ' . $order->getOrderNumber() . ($triage !== null ? ' – ' . $triage['reason'] : ''),
            '_customerId' => $customerId,
        ];
    }

    /**
     * proba.artwork.received (Daten mit der Bestellung da) bzw. proba.artwork.awaiting (Daten fehlen noch).
     * Mit dem Namen verschickt, damit andere Plugins ohne Proba-Klassen zuhören können.
     *
     * @param array<string, mixed> $artwork
     */
    private function dispatch(OrderEntity $order, array $artwork, SalesChannelContext $context): void
    {
        // erster Status (previousStatus null) für Ordo; zuerst, damit Ordo den Stand vor den fachlichen Ereignissen kennt
        $this->workflow->announceInitialStatus(
            $order, $artwork['id'], $artwork['lineItemId'], $artwork['lineItemLabel'], $artwork['status'],
            $artwork['_reason'] ?? null, $artwork['_customerId'] ?? null, $context->getContext(),
        );
        $artwork = array_diff_key($artwork, ['_reason' => true, '_customerId' => true]);
        $events =\in_array($artwork['status'], [ArtworkStatus::MISSING, ArtworkStatus::EXTERNAL_PENDING], true)
            ? [new ArtworkAwaitingEvent($order, $artwork, $context->getContext())]
            : [new ArtworkReceivedEvent($order, $artwork, $context->getContext())];
        if ($artwork['status'] === ArtworkStatus::APPROVED) {
            $events[] = new ArtworkApprovedEvent($order, $artwork + ['automatic' => true], $context->getContext());
        }
        foreach ($events as $event) {
            $this->dispatcher->dispatch($event, $event->getName());
        }
    }

    /**
     * Teile zu einem PDF zusammenführen (Store-API 0.9 (1)); Größe und Prüfsumme der Version danach. Klappt es nicht,
     * zeigt die Version auf Teil a, und ein Prüfpunkt „Teile zusammenführen“ geht an den Mitarbeiter. Protokoll.
     *
     * @param array{fileId: string, path: string, parts: list<array<string, mixed>>} $merge
     */
    private function mergeParts(string $artworkId, array $merge, ?string $customerId, SalesChannelContext $context): void
    {
        $result = $this->parts->merge($merge['parts'], $merge['path']);
        $keys = array_column($merge['parts'], 'key');
        if ($result !== null) {
            $this->artworkRepository->update([['id' => $artworkId, 'files' => [['id' => $merge['fileId'], 'size' => $result['size'], 'sha256' => $result['sha256']]],
                'logs' => [['action' => 'file.parts_merged', 'artworkFileId' => $merge['fileId'], 'newValue' => ['parts' => $keys, 'size' => $result['size']],
                    'reason' => 'Mehrere Dateien zu einem Datenstand zusammengeführt', 'actorType' => LogActor::SYSTEM, 'customerId' => $customerId]]]], $context->getContext());

            return;
        }
        $this->artworkRepository->update([['id' => $artworkId, 'files' => [[
            'id' => $merge['fileId'], 'storagePath' => (string) $merge['parts'][0]['storagePath'],
            'note' => 'Teile nicht zusammengeführt – bitte von Hand zusammenführen',
            'checkItems' => [['ruleKey' => 'files.merge', 'result' => CheckResult::NOT_CHECKED, 'origin' => CheckOrigin::QUICK_CHECK, 'manual' => true,
                'message' => ProbaTexts::get('files.merge_failed', 'de-DE', ['parts' => implode(', ', array_map('strtoupper', $keys))]), 'done' => false, 'position' => 499]],
        ]], 'logs' => [['action' => 'file.parts_merge_failed', 'artworkFileId' => $merge['fileId'], 'newValue' => ['parts' => $keys],
            'reason' => 'Teile konnten nicht zusammengeführt werden (qpdf)', 'actorType' => LogActor::SYSTEM, 'customerId' => $customerId]]]], $context->getContext());
    }

    /**
     * Datei an den Ort der Version verschieben, Upload sperren, Kundenfreigaben an die Version hängen.
     */
    private function adopt(string $artworkId, ProbaUploadEntity $upload, string $path, string $fileId, SalesChannelContext $context): void
    {
        $storagePath = (string) $upload->getStoragePath();
        try {
            $this->privateFilesystem->move($storagePath, $path);
        } catch (\Throwable $e) {
            // Datei bleibt am Upload-Ort; die Version zeigt dorthin
            $this->logger->error('Proba: Datei der Version nicht verschoben', ['uploadId' => $upload->getId(), 'error' => $e->getMessage()]);
            $path = $storagePath;
            $this->artworkRepository->update([['id' => $artworkId, 'files' => [['id' => $fileId, 'storagePath' => $path]]]], $context->getContext());
        }

        $this->uploadRepository->update([[
            'id' => $upload->getId(),
            'artworkFileId' => $fileId,
            'storagePath' => $path,
            'expiresAt' => null,
        ]], $context->getContext());

        $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('uploadId', [$upload->getId()]));
        $updates = [];
        foreach ($this->acknowledgementRepository->searchIds($criteria, $context->getContext())->getIds() as $ackId) {
            $updates[] = ['id' => $ackId, 'artworkFileId' => $fileId];
        }
        if ($updates !== []) {
            $this->acknowledgementRepository->update($updates, $context->getContext());
        }
    }

    /**
     * Bestätigte Regelschlüssel der Uploads aus dem Warenkorb-Stand der Position.
     *
     * @param array<string, mixed> $artwork
     * @param list<string>         $uploadIds
     *
     * @return list<string>
     */
    private static function acknowledged(array $artwork, array $uploadIds): array
    {
        $keys = [];
        foreach ((array) ($artwork['acknowledgements'] ?? []) as $ack) {
            if (\is_array($ack) && \in_array($ack['uploadId'] ?? null, $uploadIds, true)) {
                $keys[] = (string) ($ack['key'] ?? '');
            }
        }

        return $keys;
    }

    /**
     * Checkliste der Version aus der Schnellprüfung; positive Punkte sind schon abgehakt (PRUEFREGELN 4).
     * Danach die festen Punkte des Prüfprofils (Q48), die immer der Mitarbeiter abhakt.
     *
     * @param array<string, mixed> $quickCheck
     * @param mixed                $manualItems Texte aus der Analyse des Uploads (`manualItems`)
     * @param list<string>         $deviations  Abweichungen der Bohrungen (ContourCheck::deviations) → Punkt `hole.proof`
     *
     * @return list<array<string, mixed>>
     */
    public static function checkItems(array $quickCheck, mixed $manualItems = [], array $deviations = [], array $acknowledged = []): array
    {
        $items = [];
        $seen = [];
        foreach ($quickCheck['results'] ?? [] as $position => $result) {
            $key = (string) ($result['key'] ?? '');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $status = \in_array($result['status'] ?? null, CheckResult::ALL, true) ? $result['status'] : CheckResult::NOT_CHECKED;
            $items[] = [
                'ruleKey' => $key,
                'result' => $status,
                'origin' => CheckOrigin::QUICK_CHECK,
                'manual' => false,
                'message' => isset($result['message']) ? mb_substr((string) $result['message'], 0, 1000) : null,
                'value' => self::wrap($result['value'] ?? null),
                'expected' => self::wrap($result['expected'] ?? null),
                'done' => $status === CheckResult::OK || $status === CheckResult::SKIPPED || KeptFormat::covers($key, $status, $acknowledged),
                'position' => (int) $position,
            ];
        }
        $position = \count($quickCheck['results'] ?? []);
        if ($deviations !== []) {
            // i8-5 a: Die Zahl aus der Datei gilt, der Kunde gibt den Korrekturabzug frei
            $items[] = [
                'ruleKey' => 'hole.proof',
                'result' => CheckResult::WARNING,
                'origin' => CheckOrigin::QUICK_CHECK,
                'manual' => false,
                'message' => ProbaTexts::get('hole.proof', 'de-DE', ['list' => implode(', ', array_map(static fn (string $k): string => ProbaTexts::get('rule.' . $k, 'de-DE'), $deviations))]),
                'value' => ['deviations' => $deviations],
                'done' => false,
                'position' => $position++,
            ];
            $seen['hole.proof'] = true;
        }
        foreach (ManualItems::normalize($manualItems) as $label) {
            $key = ManualItems::key($label);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $items[] = [
                'ruleKey' => $key,
                'result' => CheckResult::NOT_CHECKED,
                'origin' => CheckOrigin::USER,
                'manual' => true,
                'message' => $label,
                'done' => false,
                'position' => 500 + $position++,
            ];
        }

        return $items;
    }

    /**
     * @return array<mixed>|null
     */
    private static function wrap(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        return \is_array($value) ? $value : ['value' => $value];
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return array<string, true>
     */
    private function existingLineItems(array $lineItemIds, SalesChannelContext $context): array
    {
        $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('orderLineItemId', $lineItemIds));
        $result = [];
        foreach ($this->artworkRepository->search($criteria, $context->getContext())->getEntities() as $artwork) {
            $result[$artwork->getOrderLineItemId()] = true;
        }

        return $result;
    }
}
