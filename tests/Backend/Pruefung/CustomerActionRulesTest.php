<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Move\CustomerActionRules;
use PHPUnit\Framework\TestCase;

final class CustomerActionRulesTest extends TestCase
{
    public function testActorType(): void
    {
        self::assertSame('user', CustomerActionRules::actorType([], 'u1', false));
        self::assertSame('customer', CustomerActionRules::actorType([], null, true));
        self::assertSame('customer', CustomerActionRules::actorType(['source' => 'customer'], null, false), 'Freigabe läuft im System-Kontext');
        self::assertSame('system', CustomerActionRules::actorType(['automatic' => true], null, true));
        self::assertSame('system', CustomerActionRules::actorType([], null, false));
    }

    public function testOnlyOwnActionsOfTheCustomerEndTheFreeze(): void
    {
        self::assertTrue(CustomerActionRules::isCustomerAction('proba.artwork.approved', [], 'customer'));
        self::assertFalse(CustomerActionRules::isCustomerAction('proba.artwork.approved', [], 'user'), 'Freigabe durch Mitarbeiter');
        self::assertFalse(CustomerActionRules::isCustomerAction('proba.artwork.received', [], 'system'));
        self::assertTrue(CustomerActionRules::isCustomerAction('proba.artwork.approval_declined', [], 'system'));
        self::assertFalse(CustomerActionRules::isCustomerAction('proba.artwork.released', [], 'customer'));
        self::assertNotContains('proba.artwork.approved', CustomerActionRules::CUSTOMER_EVENTS);
    }
}
