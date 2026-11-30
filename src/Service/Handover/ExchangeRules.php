<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Handover;

use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;

/**
 * Datentausch nach der Übergabe (uebergabe.md 5.1, Q3, Q31) ohne Shopware: direkt ersetzen oder anfragen.
 */
final class ExchangeRules
{
    public const REPLACE = 'replace';
    public const REQUEST = 'request';

    public const DECISION_ACCEPT = 'accept';
    public const DECISION_DECLINE = 'decline';

    /** Status, in denen eine neue Datei zum Datentausch wird */
    public const STATUSES = [ArtworkStatus::RELEASED, ArtworkStatus::EXCHANGE_REQUESTED];

    private function __construct()
    {
    }

    /**
     * Direkt ersetzen nur intern, solange Opus den Job noch nicht gestartet hat (Q31); bei Lieferanten immer
     * (Benutzer), intern ab Produktionsstart und ohne Opus (Stand unbekannt) als Anfrage.
     *
     * @param string|null $handoverTarget Ziel der letzten gültigen Übergabe (opus|supplier)
     * @param bool|null   $started        JobStatusProvider::forLineItem()['started'], null = kein Job bzw. kein Opus
     */
    public static function mode(?string $handoverTarget, bool $hasOpus, ?bool $started): string
    {
        return $handoverTarget === HandoverRules::TARGET_OPUS && $hasOpus && $started === false ? self::REPLACE : self::REQUEST;
    }
}
