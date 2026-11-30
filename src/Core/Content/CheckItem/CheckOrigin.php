<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\CheckItem;

/**
 * Herkunft eines Checklisten-Ergebnisses (PRUEFREGELN 4).
 */
final class CheckOrigin
{
    public const QUICK_CHECK = 'quick_check';
    public const DEEP_CHECK = 'deep_check';
    public const USER = 'user';

    public const ALL = [self::QUICK_CHECK, self::DEEP_CHECK, self::USER];

    private function __construct()
    {
    }
}
