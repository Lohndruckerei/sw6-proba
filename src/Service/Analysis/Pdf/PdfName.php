<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis\Pdf;

/**
 * PDF-Name (/DeviceRGB, /Separation …), dekodiert (#20 → Leerzeichen).
 */
final class PdfName
{
    public function __construct(public readonly string $name)
    {
    }
}
