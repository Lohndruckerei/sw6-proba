<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Workflow;

use Lohndruckerei\Proba\Service\Text\ProbaTexts;

/**
 * Fehler der Arbeitsplatz-Aktionen (Vertrag admin-api.yaml). Die Controller machen daraus
 * `{"errors": [{code, detail, meta}]}`; bei 409 ergänzen sie `meta.artwork` um die aktuelle Akte.
 */
class WorkflowException extends \RuntimeException
{
    /**
     * @param array<string, string|int|float> $params
     * @param array<string, mixed>            $meta
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly string $errorCode,
        public readonly string $textKey,
        public readonly array $params = [],
        public readonly array $meta = [],
    ) {
        parent::__construct($errorCode);
    }

    public static function notFound(): self
    {
        return new self(404, 'PROBA__ARTWORK_NOT_FOUND', 'workflow.not_found');
    }

    public static function versionOutdated(string $artworkId, ?string $versionId, ?string $currentVersionId): self
    {
        return new self(409, 'PROBA__VERSION_OUTDATED', 'workflow.version_outdated', [], [
            'artworkId' => $artworkId, 'versionId' => $versionId, 'currentVersionId' => $currentVersionId,
        ]);
    }

    public static function statusNotAllowed(string $artworkId, string $status, string $action): self
    {
        return new self(409, 'PROBA__STATUS_NOT_ALLOWED', 'workflow.status_not_allowed', ['status' => $status], [
            'artworkId' => $artworkId, 'status' => $status, 'action' => $action,
        ]);
    }

    /**
     * Zahlungstor (Q51, Admin-API 0.12): Bestellung wartet auf die Zahlung, nur Notiz und neue Daten erlaubt.
     */
    public static function paymentHold(string $artworkId, string $action): self
    {
        return new self(409, 'PROBA__PAYMENT_HOLD', 'workflow.payment_hold', [], ['artworkId' => $artworkId, 'action' => $action, 'paymentHold' => true]);
    }

    /**
     * @return array{code: string, detail: string, meta?: array<string, mixed>}
     */
    public function toError(string $locale): array
    {
        $error = ['code' => $this->errorCode, 'detail' => ProbaTexts::get($this->textKey, $locale, $this->params)];
        if ($this->meta !== []) {
            $error['meta'] = $this->meta;
        }

        return $error;
    }
}
