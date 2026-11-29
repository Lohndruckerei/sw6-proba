<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Log;

/**
 * Wer eine Änderung ausgelöst hat.
 */
final class LogActor
{
    /** Automatik (Schnellprüfung, Tiefenprüfung, Erinnerung …) */
    public const SYSTEM = 'system';
    public const CUSTOMER = 'customer';
    public const USER = 'user';
    /** anderes Plugin (Ordo, Opus, LieferLotse …) */
    public const INTEGRATION = 'integration';

    public const ALL = [self::SYSTEM, self::CUSTOMER, self::USER, self::INTEGRATION];

    private function __construct()
    {
    }
}
