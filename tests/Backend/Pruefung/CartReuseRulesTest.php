<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Reorder\CartReuseRules;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Tests\Backend\Pruefung\Support\JsonSchema;
use PHPUnit\Framework\TestCase;

/**
 * Nachbestellung „Dieselben Druckdaten“ im Warenkorb (Store-API 0.8.4): Payload `ldPartnerportalReorder` lesen,
 * Quellposition prüfen (Kunde, Freigabe), `reuse` passend zu cart-artwork.schema.json.
 */
final class CartReuseRulesTest extends TestCase
{
    private const SCHEMA = __DIR__ . '/../../../docs/contract/schema/cart-artwork.schema.json';
    private const ORDER = '0190d4e5f60718293a4b5c6d7e8f9001';
    private const LINE = '0190d4e5f60718293a4b5c6d7e8f9002';
    private const CUSTOMER = '0190d4e5f60718293a4b5c6d7e8f9003';
    private const OTHER = '0190d4e5f60718293a4b5c6d7e8f9004';

    /**
     * @return array{orderId: string, orderNumber: string, customerId: ?string, status: string, fileName: ?string, versionNumber: ?int}
     */
    private static function source(array $over = []): array
    {
        return $over + [
            'orderId' => self::ORDER, 'orderNumber' => '10288', 'customerId' => self::CUSTOMER,
            'status' => 'released', 'fileName' => 'plakat.pdf', 'versionNumber' => 2,
        ];
    }

    private static function origin(string $artwork = 'reuse'): array
    {
        return (array) CartReuseRules::origin(['sourceOrderId' => self::ORDER, 'sourceLineItemId' => self::LINE, 'artwork' => $artwork]);
    }

    public function testOriginIsReadTolerantly(): void
    {
        self::assertSame(['sourceOrderId' => self::ORDER, 'sourceLineItemId' => self::LINE, 'artwork' => 'reuse'], self::origin());
        self::assertNull(CartReuseRules::origin(null), 'keine Nachbestellung');
        self::assertNull(CartReuseRules::origin('kaputt'));
        self::assertNull(CartReuseRules::origin(['sourceOrderId' => 'x', 'sourceLineItemId' => self::LINE, 'artwork' => 'reuse']), 'keine ID');
        self::assertNull(CartReuseRules::origin(['sourceOrderId' => self::ORDER, 'sourceLineItemId' => self::LINE]), 'ohne Wahl');
    }

    public function testWiederholauftragAusDemKonfigurator(): void
    {
        // Mensura ldMensura.repeatOf mit filesReused (F-5): Quelle ohne Bestell-ID, Kunde der Quelle zählt
        $payload = ['ldMensura' => ['repeatOf' => ['lineItemId' => self::LINE, 'source' => 'configurator', 'filesReused' => true]]];
        $origin = CartReuseRules::originOf($payload);
        self::assertSame(['sourceOrderId' => null, 'sourceLineItemId' => self::LINE, 'artwork' => 'reuse'], $origin);
        self::assertSame('reuse', CartReuseRules::decide($origin, self::source(), self::CUSTOMER)['reuse'] === null ? 'none' : 'reuse');
        self::assertSame(CartReuseRules::REASON_UNAVAILABLE, CartReuseRules::decide($origin, self::source(), self::OTHER)['reason'], 'fremder Kunde');
        // ohne filesReused, ohne gültige ID oder ohne repeatOf keine Übernahme
        self::assertNull(CartReuseRules::originOf(['ldMensura' => ['repeatOf' => ['lineItemId' => self::LINE, 'filesReused' => false]]]));
        self::assertNull(CartReuseRules::originOf(['ldMensura' => ['repeatOf' => ['lineItemId' => 'x', 'filesReused' => true]]]));
        self::assertNull(CartReuseRules::originOf(['ldMensura' => []]));
        // das Partnerportal geht vor
        $both = $payload + [CartReuseRules::PAYLOAD_KEY => ['sourceOrderId' => self::ORDER, 'sourceLineItemId' => self::LINE, 'artwork' => 'new']];
        self::assertSame('new', CartReuseRules::originOf($both)['artwork']);
    }

    public function testReuseOk(): void
    {
        foreach (['approved', 'released', 'exchange_requested'] as $status) {
            $decision = CartReuseRules::decide(self::origin(), self::source(['status' => $status]), self::CUSTOMER);
            self::assertSame(['sourceOrderNumber' => '10288', 'sourceLineItemId' => self::LINE, 'fileName' => 'plakat.pdf', 'versionNumber' => 2], $decision['reuse'], $status);
            self::assertNull($decision['reason']);
        }
    }

    public function testOtherCustomer(): void
    {
        $decision = CartReuseRules::decide(self::origin(), self::source(['customerId' => self::OTHER]), self::CUSTOMER);
        self::assertNull($decision['reuse']);
        self::assertSame(CartReuseRules::REASON_UNAVAILABLE, $decision['reason']);
        self::assertNull($decision['orderNumber'], 'fremde Bestellnummer wird nicht gezeigt');

        self::assertSame(CartReuseRules::REASON_UNAVAILABLE, CartReuseRules::decide(self::origin(), self::source(), null)['reason'], 'nicht eingeloggt');
        self::assertSame(CartReuseRules::REASON_UNAVAILABLE, CartReuseRules::decide(self::origin(), null, self::CUSTOMER)['reason'], 'Quelle ohne Druckdaten');
        self::assertSame(CartReuseRules::REASON_UNAVAILABLE, CartReuseRules::decide(self::origin(), self::source(['orderId' => self::OTHER]), self::CUSTOMER)['reason'], 'Position gehört zu anderer Bestellung');
    }

    public function testNotApproved(): void
    {
        foreach ([['status' => 'manual_review'], ['status' => 'missing'], ['fileName' => null, 'versionNumber' => null]] as $over) {
            $decision = CartReuseRules::decide(self::origin(), self::source($over), self::CUSTOMER);
            self::assertNull($decision['reuse']);
            self::assertSame(CartReuseRules::REASON_NOT_APPROVED, $decision['reason']);
            self::assertSame('10288', $decision['orderNumber']);
        }
        self::assertSame(
            'Die Druckdaten aus Bestellung 10288 sind noch nicht freigegeben – bitte neu liefern.',
            ProbaTexts::get('cart.reminder.reuse_' . CartReuseRules::REASON_NOT_APPROVED, 'de-DE', ['order' => '10288'])
        );
    }

    public function testArtworkNew(): void
    {
        self::assertSame(['reuse' => null, 'reason' => null, 'orderNumber' => null], CartReuseRules::decide(self::origin('new'), self::source(), self::CUSTOMER));
    }

    public function testTextsInBothLanguages(): void
    {
        foreach (['cart.reminder.reuse', 'cart.reminder.reuse_not_approved', 'cart.reminder.reuse_unavailable'] as $key) {
            foreach (['de-DE', 'en-GB'] as $locale) {
                self::assertNotSame($key, ProbaTexts::get($key, $locale), $key . ' ' . $locale);
            }
            self::assertNotSame(ProbaTexts::get($key, 'de-DE'), ProbaTexts::get($key, 'en-GB'), $key . ' übersetzt');
        }
        self::assertSame('Druckdaten aus Bestellung 10288 werden übernommen (plakat.pdf).', ProbaTexts::get('cart.reminder.reuse', 'de-DE', ['order' => '10288', 'file' => 'plakat.pdf']));
    }

    public function testItemMatchesSchema(): void
    {
        $schema = json_decode((string) file_get_contents(self::SCHEMA), true, 512, \JSON_THROW_ON_ERROR);
        $item = $schema['$defs']['item'];
        unset($item['properties']['artwork']); // externer $ref (line-item-artwork), hier nicht Gegenstand

        $reuse = CartReuseRules::decide(self::origin(), self::source(), self::CUSTOMER)['reuse'];
        $data = [
            'lineItemId' => str_repeat('a', 32), 'label' => 'Alu-Schild', 'requiresArtwork' => true, 'artwork' => [],
            'state' => 'reuse', 'uploads' => [], 'reminder' => 'Druckdaten aus Bestellung 10288 werden übernommen (plakat.pdf).',
            'checkOption' => null, 'deliveryNote' => null, 'openApprovals' => [], 'reuse' => $reuse,
        ];
        self::assertSame([], JsonSchema::validate(self::SCHEMA, $data, $item));
        self::assertSame([], JsonSchema::validate(self::SCHEMA, ['state' => 'choice_missing', 'reuse' => null] + $data, $item), 'ohne Übernahme: reuse null');
        self::assertNotSame([], JsonSchema::validate(self::SCHEMA, ['reuse' => $reuse + ['extra' => 1]] + $data, $item), 'additionalProperties false');
    }
}
