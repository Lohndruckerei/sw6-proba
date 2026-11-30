<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

/**
 * Fehler der Upload-Routen. Wird in den Controllern zu `{"errors": [{code, detail, meta}]}` (Vertrag Errors).
 * detail ist der Text-Schlüssel aus ProbaTexts, die Controller übersetzen ihn in die Sprache des Kontexts.
 */
class UploadException extends \RuntimeException
{
    /**
     * @param array<string, string|int|float> $params Platzhalter für den Text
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
        return new self(404, 'PROBA__UPLOAD_NOT_FOUND', 'error.upload_not_found');
    }

    public static function invalid(string $detail): self
    {
        return new self(400, 'PROBA__REQUEST_INVALID', 'error.request_invalid', ['detail' => $detail]);
    }
}
