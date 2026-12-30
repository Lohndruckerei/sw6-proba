<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Cart;

use Lohndruckerei\Proba\Core\Content\Acknowledgement\AcknowledgementSource;
use Lohndruckerei\Proba\Core\Content\Artwork\DeliveryType;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Core\Content\Upload\ProbaUploadEntity;
use Lohndruckerei\Proba\Service\Preflight\KeptFormat;
use Lohndruckerei\Proba\Service\LogWriter;
use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\QuickCheck\ContourCheck;
use Lohndruckerei\Proba\Service\QuickCheck\PartsCheck;
use Lohndruckerei\Proba\Service\QuickCheck\PartsPages;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Service\Reorder\CartReuseRules;
use Lohndruckerei\Proba\Service\Reorder\ReuseRules;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadOptions;
use Lohndruckerei\Proba\Service\Upload\UploadSerializer;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Druckdaten im Warenkorb (Vertrag cart-artwork.schema.json, line-item-artwork.schema.json):
 * Payload `ldProba` je Position lesen und schreiben, Stand je Position und `canOrder` berechnen.
 *
 * Bestellen ist gesperrt, solange eine Position mit Druckdaten keinen Lieferweg hat (Q1), Hinweise mit
 * Kundenfreigabe offen sind (S9) oder eine Frage zu den Seiten unbeantwortet ist. Fehler der Schnellprüfung
 * sperren nicht: Der Kunde darf bestellen, Proba meldet sich nach der Bestellung (KONZEPT 1).
 *
 * `contours` (Vertrag 0.8) schreibt nur Proba: beim Anhängen, Tauschen und Ändern der Konturfarbe aus der Datei der
 * Position, verglichen mit `ldMensura.holes`. Mensura liest `contours.hole.count` im CartProcessor; deshalb wird der
 * Warenkorb danach neu berechnet.
 *
 * Nachbestellung „Dieselben Druckdaten“ (Vertrag 0.8.4): Trägt die Position `ldPartnerportalReorder.artwork = reuse` und
 * hat die Quellposition freigegebene Daten des Kunden, ist der Stand `reuse` (keine Pflichtfrage, sperrt nicht).
 * Übernommen wird erst beim Bestellabschluss über `ld_partnerportal.reorder.placed` (ReorderService, Q49).
 */
class CartArtworkService
{
    public const PAYLOAD_KEY = 'ldProba';
    public const MENSURA_KEY = 'ldMensura';

    public const STATE_CHOICE_MISSING = 'choice_missing';
    public const STATE_LATER = 'later';
    public const STATE_EXTERNAL = 'external';
    public const STATE_UPLOAD_OK = 'upload_ok';
    public const STATE_UPLOAD_WARNING = 'upload_warning';
    public const STATE_UPLOAD_ERROR = 'upload_error';
    public const STATE_NOT_REQUIRED = 'not_required';
    public const STATE_APPROVAL_MISSING = 'approval_missing';
    public const STATE_REUSE = 'reuse';

    private const EMPTY_ARTWORK = [
        'delivery' => null, 'uploadIds' => [], 'external' => null, 'distribution' => [],
        'cutContourColor' => null, 'acknowledgements' => [], 'answers' => [], 'contours' => null,
    ];

    public function __construct(
        private readonly CartService $cartService,
        private readonly UploadService $uploads,
        private readonly UploadSerializer $serializer,
        private readonly UploadOptions $options,
        private readonly EntityRepository $acknowledgementRepository,
        private readonly LogWriter $log,
        private readonly CheckProfileResolver $profiles,
        private readonly EntityRepository $artworkRepository,
    ) {
    }

    /**
     * @return array{canOrder: bool, items: list<array<string, mixed>>}
     */
    public function state(SalesChannelContext $context, string $routePrefix): array
    {
        return $this->stateOf($this->cartService->getCart($context->getToken(), $context), $context, $routePrefix);
    }

    /**
     * @return array{canOrder: bool, items: list<array<string, mixed>>}
     */
    public function stateOf(Cart $cart, SalesChannelContext $context, string $routePrefix): array
    {
        $lineItems = $this->printable($cart);
        $uploads = $this->uploadsFor($lineItems, $context);
        $sources = $this->reuseSourcesFor($lineItems, $context);
        $items = [];
        $canOrder = true;
        foreach ($cart->getLineItems() as $lineItem) {
            if ($lineItem->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE && !self::requiresArtwork($lineItem)) {
                continue; // Rabatte, Gutscheine …
            }
            $item = $this->item($lineItem, $uploads, $sources, $context, $routePrefix);
            $canOrder = $canOrder && !$item['blocking'];
            unset($item['blocking']);
            $items[] = $item;
        }

        return ['canOrder' => $canOrder, 'items' => $items];
    }

    /**
     * Positionen, die das Bestellen sperren (für die Prüfung beim Bestellen).
     *
     * @return list<array{lineItemId: string, label: string, state: string}>
     */
    public function blocking(Cart $cart, SalesChannelContext $context): array
    {
        $lineItems = $this->printable($cart);
        if ($lineItems === []) {
            return [];
        }
        $uploads = $this->uploadsFor($lineItems, $context);
        $sources = $this->reuseSourcesFor($lineItems, $context);
        $blocking = [];
        foreach ($lineItems as $lineItem) {
            $item = $this->item($lineItem, $uploads, $sources, $context, '');
            if ($item['blocking']) {
                $blocking[] = ['lineItemId' => $lineItem->getId(), 'label' => (string) $lineItem->getLabel(), 'state' => $item['state']];
            }
        }

        return $blocking;
    }

    /**
     * Payload `ldProba` einer Position setzen; fehlende Felder bleiben unverändert.
     *
     * @param array<string, mixed> $patch line-item-artwork.schema.json
     *
     * @return array<string, mixed> neuer Stand der Position (cart-artwork $defs/item)
     */
    public function patch(string $lineItemId, array $patch, SalesChannelContext $context, string $routePrefix, string $source, ?string $ip): array
    {
        $cart = $this->cartService->getCart($context->getToken(), $context);
        $lineItem = $cart->getLineItems()->get($lineItemId);
        if ($lineItem === null) {
            throw new UploadException(422, 'PROBA__LINE_ITEM_NOT_FOUND', 'error.line_item_not_found');
        }
        if (!self::requiresArtwork($lineItem)) {
            throw new UploadException(422, 'PROBA__ARTWORK_NOT_REQUIRED', 'error.artwork_not_required');
        }

        $old = self::artwork($lineItem);
        $new = $old;

        if (\array_key_exists('delivery', $patch)) {
            if ($patch['delivery'] !== null && !\in_array($patch['delivery'], DeliveryType::ALL, true)) {
                throw new UploadException(422, 'PROBA__DELIVERY_INVALID', 'error.delivery_invalid');
            }
            $new['delivery'] = $patch['delivery'];
        }
        if (\array_key_exists('uploadIds', $patch)) {
            $ids = $patch['uploadIds'];
            if (!\is_array($ids)) {
                throw UploadException::invalid('uploadIds');
            }
            $ids = array_values(array_unique(array_map('strval', $ids)));
            // ab 0.9 (p25-1 a): bis options.maxFiles Dateien als Teile a, b … (nur PDF), werden nach der Bestellung
            // zusammengeführt; bei maxFiles 1 wie bisher genau eine Datei (PROBA__ONE_FILE_ONLY)
            $maxFiles = $this->options->maxFiles($context->getSalesChannelId());
            if (\count($ids) > $maxFiles) {
                $error = PartsCheck::attachError(array_fill(0, \count($ids), 'pdf'), $maxFiles);
                throw new UploadException(422, (string) $error['code'], (string) $error['snippet'], $error['params']);
            }
            $types = [];
            foreach ($ids as $id) {
                $upload = $this->uploads->load($id, $context); // 404 bei fremden Uploads
                if ($upload->getState() !== \Lohndruckerei\Proba\Core\Content\Upload\UploadState::CHECKED) {
                    throw new UploadException(422, 'PROBA__UPLOAD_STATE', 'error.upload_state', ['state' => $upload->getState()]);
                }
                $types[] = $upload->getType();
            }
            if (($error = PartsCheck::attachError($types, $maxFiles)) !== null) {
                throw new UploadException(422, $error['code'], $error['snippet'], $error['params']);
            }
            $new['uploadIds'] = $ids;
            // Wer Dateien anhängt, hat den Lieferweg „Upload“ gewählt
            if ($ids !== [] && !\array_key_exists('delivery', $patch)) {
                $new['delivery'] = DeliveryType::UPLOAD;
            }
        }
        if (\array_key_exists('external', $patch)) {
            $external = $patch['external'];
            if ($external !== null) {
                if (!\is_array($external) || !\in_array($external['channel'] ?? null, UploadOptions::CHANNELS, true)
                    || (isset($external['note']) && (!\is_string($external['note']) || mb_strlen($external['note']) > 500))) {
                    throw new UploadException(422, 'PROBA__EXTERNAL_INVALID', 'error.external_invalid');
                }
                $external = ['channel' => $external['channel'], 'note' => isset($external['note']) ? trim($external['note']) : null];
            }
            $new['external'] = $external;
        }
        if (\array_key_exists('cutContourColor', $patch)) {
            $color = $patch['cutContourColor'];
            if ($color !== null && (!\is_string($color) || mb_strlen($color) > 255)) {
                throw UploadException::invalid('cutContourColor');
            }
            $new['cutContourColor'] = $color;
        }

        // Ab hier werden die Uploads der Position gebraucht (Seiten, Hinweise, Fragen)
        $uploads = [];
        foreach ($new['uploadIds'] as $id) {
            $uploads[$id] = $this->uploads->load($id, $context);
        }

        if (\array_key_exists('distribution', $patch)) {
            $new['distribution'] = ArtworkInput::distribution($patch['distribution'], $uploads, $lineItem->getQuantity());
        }
        if (\array_key_exists('answers', $patch)) {
            $new['answers'] = ArtworkInput::answers($patch['answers'], $uploads);
        }
        if (\array_key_exists('acknowledgements', $patch)) {
            $new['acknowledgements'] = $this->acknowledge($patch['acknowledgements'], $uploads, $context, $source, $ip);
        }
        if (\array_key_exists('uploadIds', $patch) || \array_key_exists('cutContourColor', $patch) || \array_key_exists('contours', $patch)) {
            // Konturen gehören Proba: aus der Datei berechnet, ein mitgeschicktes `contours` wird überschrieben
            $new['contours'] = $this->contours($lineItem, $uploads, $new['cutContourColor'], $context);
        }
        if ($new['delivery'] === DeliveryType::EXTERNAL && $new['external'] === null && \array_key_exists('delivery', $patch)) {
            throw new UploadException(422, 'PROBA__EXTERNAL_INVALID', 'error.external_invalid');
        }

        $lineItem->setPayloadValue(self::PAYLOAD_KEY, $new);
        $cart = $this->cartService->recalculate($cart, $context);

        $changed = array_keys(array_filter($new, static fn ($value, string $key): bool => $value !== ($old[$key] ?? null), \ARRAY_FILTER_USE_BOTH));
        if ($changed !== []) {
            $this->log->customer($context, [], 'cart.artwork', array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)) + ['lineItemId' => $lineItemId]);
        }

        $lineItem = $cart->getLineItems()->get($lineItemId) ?? $lineItem;
        $item = $this->item($lineItem, $this->uploadsFor([$lineItem], $context), $this->reuseSourcesFor([$lineItem], $context), $context, $routePrefix);
        unset($item['blocking']);

        return $item;
    }

    /**
     * Gilt eine gespeicherte Bestätigung noch? Ja, solange der Hinweis derselbe ist (Text aus der gespeicherten Prüfung
     * der Datei). Ältere Bestätigungen ohne `check` gelten weiter.
     *
     * @param array<string, mixed> $ack
     * @param array<int, array<string, mixed>> $results
     */
    public static function ackStillValid(array $ack, array $results): bool
    {
        if (!isset($ack['check'])) {
            return true;
        }
        foreach ($results as $result) {
            if (($result['key'] ?? null) === ($ack['key'] ?? null)) {
                return self::ackCheck($result) === $ack['check'];
            }
        }

        return false;
    }

    /** @param array<string, mixed> $result */
    private static function ackCheck(array $result): string
    {
        return md5((string) ($result['message'] ?? ''));
    }

    public static function requiresArtwork(LineItem $lineItem): bool
    {
        $payload = $lineItem->getPayload();
        if (\is_array($payload[self::MENSURA_KEY]['configuration'] ?? null)) {
            return true;
        }

        return ($payload[self::PAYLOAD_KEY]['required'] ?? false) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function artwork(LineItem $lineItem): array
    {
        return self::artworkOf($lineItem->getPayload()[self::PAYLOAD_KEY] ?? []);
    }

    /**
     * Payload `ldProba` auf die Felder des Vertrags beschränken (fehlende mit Vorgabe). Was hier fehlt, verschwindet
     * beim nächsten PATCH – deshalb steht auch `contours` in EMPTY_ARTWORK.
     *
     * @return array<string, mixed>
     */
    public static function artworkOf(mixed $payload): array
    {
        return array_intersect_key(\is_array($payload) ? $payload : [], self::EMPTY_ARTWORK) + self::EMPTY_ARTWORK;
    }

    /**
     * `contours` der Position aus der (ersten) Datei: Rohdaten der Schnellprüfung neu bewertet mit den Sollwerten der
     * Position (`ldMensura.configuration` und `ldMensura.holes`) und der gewählten Schneidlinie. null ohne Datei bzw.
     * wenn die Datei nicht ausgewertet werden kann (kein PDF).
     *
     * @param array<string, ProbaUploadEntity> $uploads
     *
     * @return array<string, mixed>|null
     */
    private function contours(LineItem $lineItem, array $uploads, ?string $cutContourColor, SalesChannelContext $context): ?array
    {
        $upload = $uploads === [] ? null : reset($uploads);
        $analysis = $upload?->getAnalysis();
        if ($analysis === null) {
            return null;
        }
        $raw = $analysis['raw'] ?? null;
        $parts = null;
        if (\count($uploads) > 1) {
            // ab 0.9: alle Teile als ein Datenstand, Seiten fortlaufend, `pages[].part` (Mensura rechnet je Motiv)
            $raws = array_map(static fn (ProbaUploadEntity $u): mixed => $u->getAnalysis()['raw'] ?? null, array_values($uploads));
            $raw = \in_array(null, $raws, true) ? null : PartsCheck::mergeRaw(array_values(array_filter($raws, 'is_array')));
            $parts = VersionParts::cartView(self::partSources($uploads));
            if ($raw === null) {
                return null;
            }
        }
        if (!\is_array($raw)) {
            return \is_array($analysis['contours'] ?? null) ? $analysis['contours'] : null;
        }
        $mensura = $lineItem->getPayload()[self::MENSURA_KEY] ?? [];
        $configuration = \is_array($mensura['configuration'] ?? null) ? $mensura['configuration'] : null;
        $target = $configuration !== null
            ? TargetResolver::fromConfiguration($configuration, $lineItem->getQuantity(), \is_array($mensura['holes'] ?? null) ? $mensura['holes'] : null, TargetResolver::printOf($mensura))
            : null;
        $profile = $this->profiles->resolve($target, $context->getContext());
        $locale = $context->getLanguageInfo()->localeCode;
        $t = static fn (string $key, array $params = []): string => ProbaTexts::get($key, $locale, array_map('strval', $params));

        return PartsCheck::tagParts(ContourCheck::evaluate($raw, $target, $profile, $cutContourColor ?? ($analysis['cutContour']['selected'] ?? null), $t)['contours'], $parts);
    }

    /**
     * Uploads in Reihenfolge der Teile als einfache Werte für VersionParts.
     *
     * @param array<string, ProbaUploadEntity>|list<ProbaUploadEntity> $uploads
     *
     * @return list<array{uploadId: string, fileName: string, pageCount: ?int, pageList: mixed}>
     */
    private static function partSources(array $uploads): array
    {
        return array_values(array_map(static fn (ProbaUploadEntity $u): array => [
            'uploadId' => $u->getId(), 'fileName' => $u->getFileName(), 'pageCount' => $u->getPageCount(),
            'pageList' => $u->getAnalysis()['pageList'] ?? null,
        ], $uploads));
    }

    /**
     * @param array<string, ProbaUploadEntity>    $uploads
     * @param array<string, array<string, mixed>> $sources Quellpositionen von Nachbestellungen (reuseSourcesFor)
     *
     * @return array<string, mixed>
     */
    private function item(LineItem $lineItem, array $uploads, array $sources, SalesChannelContext $context, string $routePrefix): array
    {
        $locale = $context->getLanguageInfo()->localeCode;
        $t = static fn (string $key, array $params = []): string => ProbaTexts::get($key, $locale, $params);
        $item = [
            'lineItemId' => $lineItem->getId(),
            'label' => (string) $lineItem->getLabel(),
            'requiresArtwork' => false,
            'artwork' => [],
            'state' => self::STATE_NOT_REQUIRED,
            'uploads' => [],
            'reminder' => null,
            'checkOption' => null,
            'deliveryNote' => null,
            'openApprovals' => [],
            'reuse' => null,
            'parts' => null,
            'blocking' => false,
        ];
        if (!self::requiresArtwork($lineItem)) {
            return $item;
        }

        $artwork = self::artwork($lineItem);
        $mensura = $lineItem->getPayload()[self::MENSURA_KEY] ?? [];
        $checkOption = null;
        foreach ((array) ($mensura['options'] ?? []) as $option) {
            if (($option['group'] ?? null) === 'datencheck') {
                $checkOption = ['kein' => 'none', 'check' => 'check', 'offen' => 'takeover'][$option['value'] ?? ''] ?? null;
            }
        }
        $item['requiresArtwork'] = true;
        $item['artwork'] = $artwork;
        $item['checkOption'] = $checkOption;

        $delivery = $artwork['delivery'];
        $own = array_values(array_filter(array_map(static fn (string $id) => $uploads[$id] ?? null, $artwork['uploadIds'])));
        $item['uploads'] = array_map(fn (ProbaUploadEntity $u): array => $this->serializer->toArray($u, $routePrefix), $own);
        // ab 0.9: Teile a, b … und gleiches Endformat aller Teile (files.size_mismatch am abweichenden Teil)
        $item['parts'] = VersionParts::cartView(self::partSources($own));
        // Seitenzahl bei Teilen über die Gesamtseiten: pages.* nur an Teil a, Status je Teil neu (PartsPages::recheck);
        // die Seitenfrage steht nur an Teil a und nur, wenn die Gesamtseiten sie ergeben
        if (\count($own) > 1) {
            $rechecked = PartsPages::recheck(array_map(static fn (ProbaUploadEntity $u): array => [
                'uploadId' => $u->getId(), 'pageCount' => $u->getPageCount(), 'quickCheck' => $u->getQuickCheck() ?? [],
                'analysis' => ['pages' => $u->getAnalysis()['pages'] ?? null],
            ], $own), $locale);
            foreach ($rechecked as $index => $part) {
                $item['uploads'][$index]['quickCheck'] = $part['quickCheck'];
                if (\is_array($part['analysis']['pages'] ?? null)) {
                    $item['uploads'][$index]['pages'] = $part['analysis']['pages'];
                }
            }
        }
        $item['uploads'] = PartsPages::viewUploads($item['uploads'], ArtworkInput::pagesQuestion($own));
        $sizeErrors = [];
        if ($item['parts'] !== null) {
            $sources = self::partSources($own);
            foreach (PartsCheck::sizeMismatches(array_map(static fn (array $p, array $src): array => ['key' => $p['key'], 'pageList' => $src['pageList']], $item['parts'], $sources)) as $mismatch) {
                $sizeErrors[$mismatch['key']] = PartsCheck::sizeResult($mismatch, $t);
            }
            foreach ($item['parts'] as $index => $part) {
                if (isset($sizeErrors[$part['key']], $item['uploads'][$index])) {
                    $item['uploads'][$index]['quickCheck'] = PartsCheck::withResult((array) ($item['uploads'][$index]['quickCheck'] ?? []), $sizeErrors[$part['key']]);
                }
            }
        }

        if ($delivery === DeliveryType::LATER || $delivery === DeliveryType::EXTERNAL) {
            $note = $t('cart.delivery_note');
            $date = \is_string($lineItem->getPayload()['ldDeliveryDate'] ?? null) ? self::formatDate($lineItem->getPayload()['ldDeliveryDate'], $locale) : null;
            if ($date !== null) {
                $note .= ' ' . $t('cart.delivery_note_date', ['date' => $date]);
            }
            $item['deliveryNote'] = $note;
        }

        // Nachbestellung „Dieselben Druckdaten“: ohne eigene Datei gilt die Position als versorgt (0.8.4)
        $reuseReminder = null;
        $origin = CartReuseRules::originOf($lineItem->getPayload() ?? []);
        if ($origin !== null) {
            $decision = CartReuseRules::decide($origin, $sources[$origin['sourceLineItemId']] ?? null, $context->getCustomer()?->getId());
            if ($decision['reuse'] !== null && $own === []) {
                $item['state'] = self::STATE_REUSE;
                $item['reuse'] = $decision['reuse'];
                $item['reminder'] = $t('cart.reminder.reuse', ['order' => $decision['reuse']['sourceOrderNumber'], 'file' => $decision['reuse']['fileName']]);
                $item['deliveryNote'] = null;

                return $item;
            }
            if ($decision['reason'] !== null) {
                $reuseReminder = $decision['orderNumber'] !== null
                    ? $t('cart.reminder.reuse_' . $decision['reason'], ['order' => $decision['orderNumber']])
                    : $t('cart.reminder.reuse_' . $decision['reason']);
            }
        }

        if ($delivery === null || ($delivery === DeliveryType::UPLOAD && $own === []) || ($delivery === DeliveryType::EXTERNAL && $artwork['external'] === null)) {
            $item['state'] = self::STATE_CHOICE_MISSING;
            $item['reminder'] = $reuseReminder ?? $t('cart.reminder.choice_missing');
            $item['blocking'] = true;

            return $item;
        }
        if ($delivery === DeliveryType::LATER) {
            $item['state'] = self::STATE_LATER;
            $item['reminder'] = $t('cart.reminder.later');

            return $item;
        }
        if ($delivery === DeliveryType::EXTERNAL) {
            $item['state'] = self::STATE_EXTERNAL;
            $item['reminder'] = $t('cart.reminder.external', ['mail' => $this->options->mail($context->getSalesChannelId())]);

            return $item;
        }

        // Upload: offene Kundenfreigaben, unbeantwortete Fragen, schlechtestes Ergebnis
        $acknowledged = [];
        foreach ($artwork['acknowledgements'] as $ack) {
            $uploadId = $ack['uploadId'] ?? '';
            if (!isset($uploads[$uploadId]) || self::ackStillValid($ack, (array) ($uploads[$uploadId]->getQuickCheck()['results'] ?? []))) {
                $acknowledged[$uploadId . '|' . ($ack['key'] ?? '')] = true;
            }
        }
        $statuses = $sizeErrors !== [] ? [CheckResult::ERROR] : [];
        $openQuestion = false;
        $chooseContour = false;
        foreach ($own as $index => $upload) {
            // Sicht des Teils (bei Teilen ohne Seitenergebnisse je Teil, mit Formatvergleich)
            $quickCheck = (array) ($item['uploads'][$index]['quickCheck'] ?? $upload->getQuickCheck() ?? []);
            $statuses[] = KeptFormat::customerStatus($quickCheck, isset($acknowledged[$upload->getId() . '|format.size']) ? ['format.size'] : []);
            foreach ($quickCheck['results'] ?? [] as $result) {
                if (($result['customerApproval'] ?? false) && !isset($acknowledged[$upload->getId() . '|' . $result['key']])) {
                    $item['openApprovals'][] = ['uploadId' => $upload->getId(), 'key' => $result['key'], 'message' => $result['message']];
                }
            }
            if (($upload->getAnalysis()['cutContour']['status'] ?? null) === 'choose' && $artwork['cutContourColor'] === null) {
                $chooseContour = true;
            }
        }

        // Seitenfrage über alle Teile (p25-1 a): Vorder- und Rückseite als zwei Teile bei 4/4 = keine Frage
        $openQuestion = ArtworkInput::questionOpen($own, $artwork['answers']);

        if ($item['openApprovals'] !== []) {
            $item['state'] = self::STATE_APPROVAL_MISSING;
            $item['reminder'] = $t('cart.reminder.approval_missing');
            $item['blocking'] = true;

            return $item;
        }

        $worst = CheckResult::worst($statuses);
        $item['state'] = match ($worst) {
            CheckResult::ERROR => self::STATE_UPLOAD_ERROR,
            CheckResult::WARNING, CheckResult::NOT_CHECKED => self::STATE_UPLOAD_WARNING,
            default => self::STATE_UPLOAD_OK,
        };
        if ($openQuestion) {
            $item['state'] = $worst === CheckResult::ERROR ? self::STATE_UPLOAD_ERROR : self::STATE_UPLOAD_WARNING;
            $item['reminder'] = $t('cart.reminder.question');
            $item['blocking'] = true;
        } elseif ($worst === CheckResult::ERROR) {
            $item['reminder'] = $t('cart.reminder.upload_error');
        } elseif ($chooseContour) {
            $item['reminder'] = $t('cart.reminder.contour');
        }

        return $item;
    }

    /**
     * Kundenfreigaben speichern (S9): Zeitpunkt, Wortlaut, IP, Quelle. Nur Hinweise mit customerApproval.
     *
     * @param array<string, ProbaUploadEntity> $uploads
     *
     * @return list<array{uploadId: string, key: string}>
     */
    private function acknowledge(mixed $rows, array $uploads, SalesChannelContext $context, string $source, ?string $ip): array
    {
        if (!\is_array($rows)) {
            throw UploadException::invalid('acknowledgements');
        }
        $result = [];
        $writes = [];
        $existing = $this->existingAcknowledgements(array_keys($uploads), $context);
        foreach ($rows as $row) {
            $id = \is_array($row) ? ($row['uploadId'] ?? null) : null;
            $key = \is_array($row) ? ($row['key'] ?? null) : null;
            $match = null;
            if (\is_string($id) && isset($uploads[$id])) {
                foreach ($uploads[$id]->getQuickCheck()['results'] ?? [] as $r) {
                    // G-24: auch „Angegebenes Format beibehalten“ (format.size) wird als bewusste Entscheidung des Kunden festgehalten
                    if ($r['key'] === $key && (($r['customerApproval'] ?? false) || $key === 'format.size')) {
                        $match = $r;
                    }
                }
            }
            if ($match === null) {
                throw new UploadException(422, 'PROBA__APPROVAL_UNKNOWN', 'error.approval_unknown');
            }
            // `check`: Stand des Hinweises; ändert er sich (z. B. neue Konfiguration), gilt die Bestätigung nicht mehr
            $result[] = ['uploadId' => $id, 'key' => $key, 'check' => self::ackCheck($match)];
            if (!isset($existing[$id . '|' . $key])) {
                $writes[] = [
                    'uploadId' => $id,
                    'ruleKey' => $key,
                    'wording' => $key === 'format.size'
                        ? ProbaTexts::get('format.kept', $context->getLanguageInfo()->localeCode) . ' ' . $match['message']
                        : $match['message'] . (isset($match['fix']) ? ' ' . $match['fix'] : ''),
                    'source' => $source,
                    'customerId' => $context->getCustomer()?->getId(),
                    'ipAddress' => $ip,
                    'acknowledgedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
                ];
                $existing[$id . '|' . $key] = true;
            }
        }
        if ($writes !== []) {
            $this->acknowledgementRepository->create($writes, $context->getContext());
        }

        return $result;
    }

    /**
     * @param list<string> $uploadIds
     *
     * @return array<string, true>
     */
    private function existingAcknowledgements(array $uploadIds, SalesChannelContext $context): array
    {
        if ($uploadIds === []) {
            return [];
        }
        $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('uploadId', $uploadIds));
        $existing = [];
        foreach ($this->acknowledgementRepository->search($criteria, $context->getContext())->getEntities() as $ack) {
            $existing[$ack->getUploadId() . '|' . $ack->getRuleKey()] = true;
        }

        return $existing;
    }

    /**
     * @return list<LineItem>
     */
    private function printable(Cart $cart): array
    {
        return array_values(array_filter($cart->getLineItems()->getElements(), static fn (LineItem $li): bool => self::requiresArtwork($li)));
    }

    /**
     * Druckdaten der Quellpositionen von Nachbestellungen (Payload `ldPartnerportalReorder`), je Quellposition als
     * einfache Werte für CartReuseRules::decide. Nur Positionen mit Wahl `reuse`; ohne solche keine Abfrage.
     *
     * @param list<LineItem> $lineItems
     *
     * @return array<string, array{orderId: string, orderNumber: string, customerId: ?string, status: string, fileName: ?string, versionNumber: ?int}>
     */
    private function reuseSourcesFor(array $lineItems, SalesChannelContext $context): array
    {
        $ids = [];
        foreach ($lineItems as $lineItem) {
            $origin = CartReuseRules::originOf($lineItem->getPayload() ?? []);
            if ($origin !== null && $origin['artwork'] === ReuseRules::REUSE) {
                $ids[] = $origin['sourceLineItemId'];
            }
        }
        if ($ids === [] || $context->getCustomer() === null) {
            return [];
        }
        $criteria = (new Criteria())->addFilter(new EqualsAnyFilter('orderLineItemId', array_values(array_unique($ids))));
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('currentFile');
        $sources = [];
        foreach ($this->artworkRepository->search($criteria, $context->getContext())->getEntities() as $artwork) {
            if (!$artwork instanceof ProbaArtworkEntity) {
                continue;
            }
            $file = $artwork->getCurrentFileId() !== null ? $artwork->getCurrentFile() : null;
            $sources[$artwork->getOrderLineItemId()] = [
                'orderId' => $artwork->getOrderId(),
                'orderNumber' => (string) $artwork->getOrder()?->getOrderNumber(),
                'customerId' => $artwork->getOrder()?->getOrderCustomer()?->getCustomerId(),
                'status' => $artwork->getStatus(),
                'fileName' => $file?->getFileName(),
                'versionNumber' => $file?->getVersionNumber(),
            ];
        }

        return $sources;
    }

    /**
     * @param list<LineItem> $lineItems
     *
     * @return array<string, ProbaUploadEntity>
     */
    private function uploadsFor(array $lineItems, SalesChannelContext $context): array
    {
        $ids = [];
        foreach ($lineItems as $lineItem) {
            foreach (self::artwork($lineItem)['uploadIds'] as $id) {
                $ids[] = (string) $id;
            }
        }

        return $this->uploads->loadMany(array_values(array_unique($ids)), $context);
    }

    private static function formatDate(string $date, string $locale): ?string
    {
        try {
            $value = new \DateTimeImmutable($date);
        } catch (\Exception) {
            return null;
        }
        if (!class_exists(\IntlDateFormatter::class)) {
            return $value->format('d.m.Y');
        }
        $de = ProbaTexts::language($locale) === 'de';
        $formatter = new \IntlDateFormatter($de ? 'de_DE' : 'en_GB', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, $de ? 'EEEE, dd.MM.yyyy' : 'EEEE, d MMMM yyyy');

        return $formatter->format($value) ?: $value->format('d.m.Y');
    }

    public static function sourceFor(string $routePrefix): string
    {
        return str_starts_with($routePrefix, '/store-api') ? AcknowledgementSource::PORTAL : AcknowledgementSource::SHOP;
    }
}
