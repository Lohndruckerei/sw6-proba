<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Analysis\Pdf;

/**
 * Indirekter Verweis „12 0 R“.
 */
final class PdfRef
{
    public function __construct(public readonly int $num)
    {
    }
}
