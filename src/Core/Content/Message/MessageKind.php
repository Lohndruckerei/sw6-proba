<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Core\Content\Message;

/**
 * Art einer Nachricht (Vertrag admin-artwork.schema.json, message.kind).
 */
final class MessageKind
{
    /** Fehlermeldung: neue Daten nötig (mit Link) */
    public const REJECTION = 'rejection';
    /** Rückfrage ohne neue Daten */
    public const QUESTION = 'question';
    /** Antwort des Kunden */
    public const ANSWER = 'answer';
    /** interne Notiz */
    public const NOTE = 'note';
    /** Korrekturabzug (Stufe 5) */
    public const APPROVAL_REQUEST = 'approval_request';
    /** Erinnerung (Stufe 6) */
    public const REMINDER = 'reminder';

    public const ALL = [self::REJECTION, self::QUESTION, self::ANSWER, self::NOTE, self::APPROVAL_REQUEST, self::REMINDER];

    public const DIRECTION_OUT = 'out';
    public const DIRECTION_IN = 'in';
    public const DIRECTION_INTERNAL = 'internal';

    private function __construct()
    {
    }
}
