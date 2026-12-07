<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Core\Content\Acknowledgement\AcknowledgementSource;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Artwork\ProbaArtworkEntity;
use Lohndruckerei\Proba\Core\Content\ArtworkFile\ArtworkFileSource;
use Lohndruckerei\Proba\Core\Content\Message\MessageKind;
use Lohndruckerei\Proba\Core\Content\Message\ProbaMessageEntity;
use Lohndruckerei\Proba\Service\Cart\ArtworkInput;
use Lohndruckerei\Proba\Service\Handover\ExchangeRules;
use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Lohndruckerei\Proba\Service\QuickCheck\PartsCheck;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadOptions;
use Lohndruckerei\Proba\Service\Upload\UploadSerializer;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Link „Neue Daten hochladen“ aus der Fehlermeldung oder der Erinnerung (K1, U6, Store-API 0.3 artwork-link): ohne Login, nur über den
 * Token aus der Mail. Zeigt Fehlermeldung, abgelehnte Datei und Sollwerte; hängt einen geprüften Upload als neue
 * Version an (Quelle `link`). Danach ist der Link benutzt.
 */
class ArtworkLinkService
{
    public const STATE_OPEN = 'open';
    public const STATE_USED = 'used';
    public const STATE_EXPIRED = 'expired';

    /** Nachrichten mit Link „Neue Daten hochladen“: Fehlermeldung und Erinnerung bei fehlenden Daten */
    public const LINK_KINDS = [MessageKind::REJECTION, MessageKind::REMINDER];

    public function __construct(
        private readonly EntityRepository $messageRepository,
        private readonly EntityRepository $acknowledgementRepository,
        private readonly ArtworkWorkflowService $workflow,
        private readonly ArtworkVersionService $versions,
        private readonly UploadService $uploads,
        private readonly UploadSerializer $serializer,
        private readonly UploadOptions $options,
        private readonly CheckProfileResolver $profiles,
    ) {
    }

    /**
     * @return array<string, mixed> Vertrag artwork-link.schema.json
     */
    public function view(string $token, SalesChannelContext $context, string $routePrefix): array
    {
        [$message, $artwork] = $this->find($token, $context->getContext());

        return $this->toArray($message, $artwork, $context, $routePrefix);
    }

    /**
     * @param list<array{key?: mixed}>  $acknowledgements
     * @param list<mixed>|null          $distribution Stück je Seite (ab 0.4), ohne uploadId
     * @param list<mixed>|null          $answers      Antworten auf die Frage zu den Seiten (ab 0.4), ohne uploadId
     *
     * @return array<string, mixed> neuer Stand (state used)
     */
    public function attach(string $token, string|array $uploadId, array $acknowledgements, SalesChannelContext $context, string $routePrefix, ?string $ip, ?array $distribution = null, ?array $answers = null): array
    {
        $systemContext = $context->getContext();
        [$message, $artwork] = $this->find($token, $systemContext);
        $state = $this->state($message, $artwork);
        if ($state === self::STATE_USED) {
            throw new UploadException(410, 'PROBA__LINK_USED', 'link.used');
        }
        if ($state === self::STATE_EXPIRED) {
            throw new UploadException(410, 'PROBA__LINK_EXPIRED', 'link.expired', ['mail' => $this->options->mail($context->getSalesChannelId())]);
        }
        // nach der Übergabe wird der Upload zum Datentausch (uebergabe.md 5.1, Store-API 0.6)
        if (!\in_array($artwork->getStatus(), ArtworkVersionService::ACCEPTS_VERSION, true) && !\in_array($artwork->getStatus(), ExchangeRules::STATUSES, true)) {
            throw new UploadException(409, 'PROBA__LINK_NOT_POSSIBLE', 'link.not_possible');
        }

        $this->attachUpload($artwork, $uploadId, $acknowledgements, $context, $ip, $distribution, $answers, 'Neue Daten über den Link');
        $this->messageRepository->update([['id' => $message->getId(), 'linkUsedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM)]], $systemContext);

        return $this->view($token, $context, $routePrefix);
    }

    /**
     * Geprüften Upload des Kunden als neue Version anhängen (Quelle `link`, aus dem Kundenkonto `customer` mit Weg
     * `account`): Kundenfreigaben (S9), Aufteilung und Antworten wie im Warenkorb. Gemeinsam für den Link „Neue Daten
     * hochladen“, „Ändern“ beim Korrekturabzug und das Kundenkonto (Store-API 0.7).
     *
     * @param list<array{key?: mixed}> $acknowledgements
     * @param list<mixed>|null         $distribution
     * @param list<mixed>|null         $answers
     *
     * @return string ID der neuen Version
     */
    public function attachUpload(
        ProbaArtworkEntity $artwork,
        string|array $uploadId,
        array $acknowledgements,
        SalesChannelContext $context,
        ?string $ip,
        ?array $distribution,
        ?array $answers,
        string $reason,
        string $source = ArtworkFileSource::LINK,
        string $ackSource = AcknowledgementSource::LINK,
        ?string $channel = null,
    ): string {
        $systemContext = $context->getContext();
        // ab 0.9: `uploadIds[]` = Teile a, b … in dieser Reihenfolge (höchstens options.maxFiles, nur PDF)
        $ids = array_values(array_unique(array_map('strval', \is_array($uploadId) ? $uploadId : [$uploadId])));
        if ($ids === []) {
            throw UploadException::invalid('uploadIds');
        }
        $maxFiles = $this->options->maxFiles($context->getSalesChannelId());
        if (\count($ids) > $maxFiles) {
            $error = (array) PartsCheck::attachError(array_fill(0, \count($ids), 'pdf'), $maxFiles);
            throw new UploadException(422, (string) $error['code'], (string) $error['snippet'], (array) $error['params']);
        }
        $uploads = [];
        foreach ($ids as $id) {
            $uploads[$id] = $this->uploads->load($id, $context);
        }
        if (($error = PartsCheck::attachError(array_values(array_map(static fn ($u): ?string => $u->getType(), $uploads)), $maxFiles)) !== null) {
            throw new UploadException(422, $error['code'], $error['snippet'], $error['params']);
        }
        $first = $uploads[$ids[0]];

        // Hinweise mit Kundenfreigabe (S9) müssen bestätigt sein; {key} gilt für alle Teile, {uploadId, key} für eines
        $given = [];
        foreach ($acknowledgements as $ack) {
            if (\is_array($ack) && \is_string($ack['key'] ?? null)) {
                $given[(\is_string($ack['uploadId'] ?? null) ? $ack['uploadId'] : '*') . '|' . $ack['key']] = true;
            }
        }
        $writes = [];
        $missing = [];
        foreach ($uploads as $upload) {
            foreach ($upload->getQuickCheck()['results'] ?? [] as $result) {
                if (!($result['customerApproval'] ?? false)) {
                    continue;
                }
                if (!isset($given['*|' . $result['key']]) && !isset($given[$upload->getId() . '|' . $result['key']])) {
                    $missing[] = $result['key'];
                    continue;
                }
                $writes[] = [
                    'uploadId' => $upload->getId(), 'ruleKey' => $result['key'],
                    'wording' => $result['message'] . (isset($result['fix']) ? ' ' . $result['fix'] : ''),
                    'source' => $ackSource, 'customerId' => $artwork->getOrder()?->getOrderCustomer()?->getCustomerId(),
                    'ipAddress' => $ip, 'acknowledgedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
                ];
            }
        }
        if ($missing !== []) {
            throw new UploadException(422, 'PROBA__APPROVAL_MISSING', 'link.approval_missing', [], ['keys' => array_values(array_unique($missing))]);
        }

        // Aufteilung und Antworten wie im Warenkorb (Store-API 0.4); ohne uploadId gilt die Zeile für Teil a
        $withUpload = static fn (?array $rows): ?array => $rows === null ? null
            : array_map(static fn ($row): mixed => \is_array($row) ? (\count($uploads) === 1 ? ['uploadId' => $first->getId()] + $row : $row + ['uploadId' => $first->getId()]) : $row, $rows);
        $quantity = (int) ($artwork->getTarget()['quantity'] ?? $artwork->getOrderLineItem()?->getQuantity() ?? 1);
        $distributionRows = $distribution !== null && $distribution !== []
            ? ArtworkInput::distribution($withUpload($distribution), $uploads, $quantity)
            : null;
        $answerRows = $answers !== null ? ArtworkInput::answers($withUpload($answers), $uploads) : [];
        foreach ($uploads as $upload) {
            if (ArtworkInput::questionOpen($upload, $answerRows)) {
                throw new UploadException(422, 'PROBA__ANSWER_MISSING', 'link.answer_missing');
            }
        }
        if ($writes !== []) {
            $this->acknowledgementRepository->create($writes, $systemContext);
        }

        $customerId = $artwork->getOrder()?->getOrderCustomer()?->getCustomerId();

        return $this->versions->addVersion($artwork, \count($uploads) > 1 ? array_values($uploads) : $first, $source, $reason, null, false, $customerId, $systemContext, $distributionRows, $answerRows, $channel);
    }

    /**
     * @return array{0: ProbaMessageEntity, 1: ProbaArtworkEntity}
     */
    private function find(string $token, Context $context): array
    {
        if (preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) !== 1) {
            throw new UploadException(404, 'PROBA__LINK_INVALID', 'link.invalid');
        }
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('linkTokenHash', hash('sha256', $token)))
            ->addFilter(new EqualsAnyFilter('kind', self::LINK_KINDS))
            ->setLimit(1);
        $message = $this->messageRepository->search($criteria, $context)->getEntities()->first();
        if (!$message instanceof ProbaMessageEntity) {
            throw new UploadException(404, 'PROBA__LINK_INVALID', 'link.invalid');
        }

        return [$message, $this->workflow->load($message->getArtworkId(), $context)];
    }

    private function state(ProbaMessageEntity $message, ProbaArtworkEntity $artwork): string
    {
        if ($message->getLinkUsedAt() !== null) {
            return self::STATE_USED;
        }
        if ($message->getLinkExpiresAt() === null || $message->getLinkExpiresAt() < new \DateTimeImmutable()) {
            return self::STATE_EXPIRED;
        }

        // nach der Übergabe bleibt ein gültiger Link offen; der Upload wird zur Anfrage zum Datentausch (Store-API 0.6)
        return self::STATE_OPEN;
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(ProbaMessageEntity $message, ProbaArtworkEntity $artwork, SalesChannelContext $context, string $routePrefix): array
    {
        $state = $this->state($message, $artwork);
        $target = $artwork->getTarget() ?? [];
        $profile = $this->profiles->resolve($target === [] ? null : $target, $context->getContext());

        $rejected = null;
        if ($message->getArtworkFileId() !== null) {
            $files = $this->versions->files($artwork->getId(), $context->getContext());
            $file = $files[$message->getArtworkFileId()] ?? null;
            if ($file !== null) {
                $rejected = ['fileName' => $file->getFileName(), 'quickCheck' => $file->getQuickCheck()];
            }
        }

        $uploads = [];
        if ($state === self::STATE_USED && $artwork->getCurrentFile()?->getUploadId() !== null) {
            foreach ($this->uploads->loadMany([(string) $artwork->getCurrentFile()->getUploadId()], $context) as $upload) {
                $uploads[] = $this->serializer->toArray($upload, $routePrefix);
            }
        }

        return [
            'state' => $state,
            'orderNumber' => (string) $artwork->getOrder()?->getOrderNumber(),
            'lineItem' => [
                'label' => (string) $artwork->getOrderLineItem()?->getLabel(),
                'quantity' => (int) $artwork->getOrderLineItem()?->getQuantity(),
                'position' => (int) $artwork->getOrderLineItem()?->getPosition(),
            ],
            'message' => ['text' => $message->getText(), 'createdAt' => $message->getCreatedAt()?->format(\DATE_ATOM)],
            'rejectedFile' => $rejected,
            'target' => [
                'widthMm' => $target['widthMm'] ?? null,
                'heightMm' => $target['heightMm'] ?? null,
                'bleedMm' => $profile['bleedMm'],
                'safetyMm' => $profile['safetyMm'],
                'quantity' => (int) ($target['quantity'] ?? $artwork->getOrderLineItem()?->getQuantity()),
                'sides' => (int) ($target['sides'] ?? 1),
                'cutType' => $target['cutType'] ?? null,
            ],
            'expiresAt' => $message->getLinkExpiresAt()?->format(\DATE_ATOM),
            'canUpload' => $state === self::STATE_OPEN,
            'exchange' => \in_array($artwork->getStatus(), ExchangeRules::STATUSES, true),
            'uploads' => $uploads,
        ];
    }

}
