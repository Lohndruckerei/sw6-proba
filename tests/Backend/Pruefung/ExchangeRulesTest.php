<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Handover\ExchangeRules;
use PHPUnit\Framework\TestCase;

/**
 * Datentausch nach der Übergabe (uebergabe.md 5.1): direkt ersetzen nur intern vor dem Produktionsstart.
 */
final class ExchangeRulesTest extends TestCase
{
    public function testMode(): void
    {
        self::assertSame('replace', ExchangeRules::mode('opus', true, false), 'intern, Job noch nicht gestartet (Q31)');
        self::assertSame('request', ExchangeRules::mode('opus', true, true), 'ab Produktionsstart');
        self::assertSame('request', ExchangeRules::mode('opus', true, null), 'kein Job bekannt');
        self::assertSame('request', ExchangeRules::mode('opus', false, null), 'ohne Opus: Stand unbekannt');
        self::assertSame('request', ExchangeRules::mode('supplier', true, false), 'Lieferant immer Anfrage');
        self::assertSame('request', ExchangeRules::mode(null, true, false));
        self::assertSame(['released', 'exchange_requested'], ExchangeRules::STATUSES);
    }
}
