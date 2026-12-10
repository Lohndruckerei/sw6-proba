<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Core\Content\Artwork\CheckOption;
use Lohndruckerei\Proba\Service\Account\CompanyScope;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Defaults;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Macht aus dem Vertrag-Target (lineItemId bzw. productId + configuration) die Sollwerte der Schnellprüfung.
 * Liest nur, was Mensura ohnehin liefert (Konfiguration im Payload `ldMensura` bzw. aus dem Konfigurator) –
 * keine Mensura-Klassen, keine Mensura-Tabellen. Ohne Mensura bleibt nur die Stückzahl der Position.
 *
 * Sollwerte: widthMm, heightMm, motifs, perMotif, quantity, sides (1|2), cutType (rectangular|trim|freeform|roll|null),
 * checkOption (none|check|takeover|null), materialId, calculationId, productId, holes (Bohrungen, Mensura I8: Eingaben
 * aus `configuration.holes` {count, source, diameterMm, edgeMm}, im Warenkorb ergänzt um `ldMensura.holes`
 * {pattern, perPiece, total, countSource, diameterMm, edgeMm}; null ohne Bohrungen), print (ab 0.9, PrintSpec:
 * {sides, white, whiteOrder} aus `ldMensura.print`, je Feld null = Rückfall; null ohne Angabe).
 *
 * Bis Mensura die technischen Schlüssel `sides`, `cutType`, `checkOption` liefert (INTEGRATION.md 2), gilt die
 * Zuordnung über die technischen Namen der Optionsgruppen unten.
 */
class TargetResolver
{
    /** Optionsgruppe „Daten“ → CheckOption */
    public const CHECK_OPTION_GROUP = 'datencheck';
    public const CHECK_OPTION_VALUES = ['kein' => CheckOption::NONE, 'check' => CheckOption::CHECK, 'offen' => CheckOption::TAKEOVER];

    /** Optionsgruppe „Farbigkeit“: Wert „4-4“, „5-5-voll“ … → Rückseite bedruckt = 2 Seiten je Motiv */
    public const SIDES_GROUP = 'farbigkeit';

    /**
     * Optionsgruppe „Schnitt“ → Schnittart. Nur freeform braucht eine Schneidlinie (cut.contour).
     * trim = Zuschnitt auf das bestellte Endformat: Beschnitt nötig, fehlt er, prüft ein Mitarbeiter (kein Fehler).
     * roll = Etiketten auf Rolle, ohne Konturlinie.
     */
    public const CUT_GROUP = 'schnitt';
    public const CUT_VALUES = ['recht' => 'rectangular', 'kontur' => 'freeform', 'durchschneiden' => 'trim', 'auf-rolle' => 'roll'];

    public function __construct(
        private readonly CartService $cartService,
        private readonly Connection $connection,
        private readonly CompanyScope $company,
    ) {
    }

    /**
     * @param array<string, mixed> $target Vertrag Target
     *
     * @return array<string, mixed>|null null = keine Sollwerte
     */
    public function resolve(array $target, SalesChannelContext $context): ?array
    {
        if (isset($target['lineItemId'])) {
            if (!\is_string($target['lineItemId'])) {
                throw UploadException::invalid('target.lineItemId');
            }

            return $this->fromLineItem($target['lineItemId'], $context);
        }
        if (isset($target['linkToken'])) {
            if (!\is_string($target['linkToken'])) {
                throw UploadException::invalid('target.linkToken');
            }

            return $this->fromLinkToken($target['linkToken']);
        }
        if (isset($target['approvalToken'])) {
            if (!\is_string($target['approvalToken'])) {
                throw UploadException::invalid('target.approvalToken');
            }

            return $this->fromApprovalToken($target['approvalToken']);
        }
        if (isset($target['orderLineItemId'])) {
            if (!\is_string($target['orderLineItemId'])) {
                throw UploadException::invalid('target.orderLineItemId');
            }

            return $this->fromOrderLineItem($target['orderLineItemId'], $context);
        }
        if (isset($target['configuration'])) {
            if (!\is_array($target['configuration'])) {
                throw UploadException::invalid('target.configuration');
            }

            return self::fromConfigurationTarget($target);
        }

        return null;
    }

    /**
     * Konfigurator: `productId` + `configuration`, ab 0.8.3 mit `holes` (Bohrbild-Soll aus `ldMensura:configurationChange`,
     * gleiche Form wie `ldMensura.holes`), damit `hole.count_mismatch` schon vor dem Warenkorb kommt.
     *
     * @param array<string, mixed> $target
     *
     * @return array<string, mixed>
     */
    public static function fromConfigurationTarget(array $target): array
    {
        $configuration = \is_array($target['configuration'] ?? null) ? $target['configuration'] : [];

        return self::fromConfiguration($configuration + ['productId' => $target['productId'] ?? null], null,
            \is_array($target['holes'] ?? null) ? $target['holes'] : null, \is_array($target['print'] ?? null) ? $target['print'] : null);
    }

    /**
     * Link „Neue Daten hochladen“: Sollwerte der bestellten Position (Schnappschuss beim Bestellabschluss).
     *
     * @return array<string, mixed>|null
     */
    private function fromLinkToken(string $token): ?array
    {
        $target = $this->connection->fetchOne(
            'SELECT a.`target` FROM `ld_proba_message` m JOIN `ld_proba_artwork` a ON a.`id` = m.`artwork_id`
              WHERE m.`link_token_hash` = :hash AND m.`kind` IN (\'rejection\', \'reminder\')',
            ['hash' => hash('sha256', $token)]
        );
        if ($target === false) {
            throw new UploadException(404, 'PROBA__LINK_INVALID', 'link.invalid');
        }
        $decoded = \is_string($target) ? json_decode($target, true) : null;

        return \is_array($decoded) ? $decoded : null;
    }

    /**
     * Link aus der Druckfreigabe-Mail (Store-API 0.5): Sollwerte der bestellten Position.
     *
     * @return array<string, mixed>|null
     */
    private function fromApprovalToken(string $token): ?array
    {
        $target = $this->connection->fetchOne(
            'SELECT a.`target` FROM `ld_proba_approval` p JOIN `ld_proba_artwork` a ON a.`id` = p.`artwork_id` WHERE p.`token_hash` = :hash',
            ['hash' => hash('sha256', $token)]
        );
        if ($target === false) {
            throw new UploadException(404, 'PROBA__APPROVAL_INVALID', 'approval.invalid');
        }
        $decoded = \is_string($target) ? json_decode($target, true) : null;

        return \is_array($decoded) ? $decoded : null;
    }

    /**
     * Kundenkonto (Store-API 0.7): Sollwerte einer Position aus einer eigenen Bestellung des angemeldeten Kunden.
     *
     * @return array<string, mixed>|null
     */
    private function fromOrderLineItem(string $orderLineItemId, SalesChannelContext $context): ?array
    {
        $customer = $context->getCustomer();
        if ($customer === null || $customer->getGuest()) {
            throw new UploadException(401, 'PROBA__LOGIN_REQUIRED', 'account.login_required');
        }
        if (preg_match('/^[0-9a-f]{32}$/', $orderLineItemId) !== 1) {
            throw new UploadException(404, 'PROBA__LINE_ITEM_NOT_FOUND', 'account.line_item_not_found');
        }
        $target = $this->connection->fetchOne(
            'SELECT a.`target` FROM `ld_proba_artwork` a
               JOIN `order_customer` oc ON oc.`order_id` = a.`order_id` AND oc.`order_version_id` = :version
              WHERE a.`order_line_item_id` = :lineItem AND oc.`customer_id` IN (:customers)',
            ['lineItem' => hex2bin($orderLineItemId), 'customers' => array_map('hex2bin', $this->company->customerIds($customer->getId(), CompanyScope::UPLOAD)), 'version' => hex2bin(Defaults::LIVE_VERSION)],
            ['customers' => ArrayParameterType::BINARY]
        );
        if ($target === false) {
            throw new UploadException(404, 'PROBA__LINE_ITEM_NOT_FOUND', 'account.line_item_not_found');
        }
        $decoded = \is_string($target) ? json_decode($target, true) : null;

        return \is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function fromLineItem(string $lineItemId, SalesChannelContext $context): array
    {
        $cart = $this->cartService->getCart($context->getToken(), $context);
        $lineItem = $cart->getLineItems()->get($lineItemId);
        if ($lineItem === null) {
            throw new UploadException(422, 'PROBA__LINE_ITEM_NOT_FOUND', 'error.line_item_not_found');
        }
        $payload = $lineItem->getPayloadValue('ldMensura');
        $configuration = \is_array($payload) ? ($payload['configuration'] ?? null) : null;
        if (\is_array($configuration)) {
            return self::fromConfiguration($configuration, $lineItem->getQuantity(), \is_array($payload['holes'] ?? null) ? $payload['holes'] : null, self::printOf($payload));
        }

        return [
            'widthMm' => null, 'heightMm' => null, 'motifs' => 1, 'perMotif' => $lineItem->getQuantity(),
            'quantity' => $lineItem->getQuantity(), 'sides' => 1, 'cutType' => null, 'checkOption' => null,
            'materialId' => null, 'calculationId' => null, 'productId' => $lineItem->getReferencedId(), 'holes' => null, 'print' => null,
        ];
    }

    /**
     * @param array<string, mixed>      $c            Mensura-Konfiguration (sw6-mensura docs/contract/schema/configuration.schema.json)
     * @param array<string, mixed>|null $mensuraHoles `ldMensura.holes` der Position (Warenkorb, Bestellung)
     * @param array<string, mixed>|null $print        ab 0.9: `ldMensura.print` bzw. `detail.print` (PrintSpec)
     *
     * @return array<string, mixed>
     */
    public static function fromConfiguration(array $c, ?int $quantity, ?array $mensuraHoles = null, ?array $print = null): array
    {
        $print = PrintSpec::normalize($print);
        $options = \is_array($c['options'] ?? null) ? $c['options'] : [];
        $motifs = max(1, (int) ($c['motifs'] ?? 1));
        $perMotif = max(1, (int) ($c['perMotif'] ?? 1));

        $sides = 1;
        $color = (string) ($options[self::SIDES_GROUP] ?? '');
        if (preg_match('/^(\d+)-(\d+)/', $color, $m) === 1 && (int) $m[2] > 0) {
            $sides = 2;
        }

        $width = (int) ($c['format']['width'] ?? 0);
        $height = (int) ($c['format']['height'] ?? 0);

        return [
            'widthMm' => $width > 0 ? $width : null,
            'heightMm' => $height > 0 ? $height : null,
            'motifs' => $motifs,
            'perMotif' => $perMotif,
            'quantity' => $quantity ?? $motifs * $perMotif,
            'sides' => PrintSpec::sides($print, $sides), // ab 0.9 aus ldMensura.print, sonst Farbigkeit (Rückfall)
            'cutType' => self::CUT_VALUES[(string) ($options[self::CUT_GROUP] ?? '')] ?? null,
            'checkOption' => self::CHECK_OPTION_VALUES[(string) ($options[self::CHECK_OPTION_GROUP] ?? '')] ?? null,
            'materialId' => \is_string($c['materialId'] ?? null) ? $c['materialId'] : null,
            'calculationId' => \is_string($c['calculationId'] ?? null) ? $c['calculationId'] : null,
            'productId' => \is_string($c['productId'] ?? null) ? $c['productId'] : null,
            'holes' => self::holes($c['holes'] ?? null, $mensuraHoles),
            'print' => $print,
        ];
    }

    /**
     * `ldMensura.print` aus dem Payload der Position (null, wenn Mensura es nicht liefert).
     *
     * @param mixed $mensura Payload `ldMensura`
     *
     * @return array<string, mixed>|null
     */
    public static function printOf(mixed $mensura): ?array
    {
        return \is_array($mensura) && \is_array($mensura['print'] ?? null) ? $mensura['print'] : null;
    }

    /**
     * Bohrungen tolerant lesen: nur bekannte Felder mit passendem Typ; ohne beides null.
     *
     * @param array<string, mixed>|null $mensuraHoles
     *
     * @return array<string, mixed>|null
     */
    private static function holes(mixed $input, ?array $mensuraHoles): ?array
    {
        $holes = [];
        foreach ([\is_array($input) ? $input : [], $mensuraHoles ?? []] as $source) {
            foreach (['count' => 'int', 'source' => 'string', 'diameterMm' => 'number', 'edgeMm' => 'number',
                'pattern' => 'string', 'perPiece' => 'int', 'total' => 'int', 'countSource' => 'string'] as $key => $type) {
                $value = $source[$key] ?? null;
                $valid = match ($type) {
                    'int' => \is_int($value) || (\is_float($value) && floor($value) === $value),
                    'number' => \is_int($value) || \is_float($value),
                    default => \is_string($value) && $value !== '',
                };
                if ($valid) {
                    $holes[$key] = $type === 'int' ? (int) $value : ($type === 'number' ? (float) $value : $value);
                }
            }
        }

        return $holes === [] ? null : $holes;
    }
}
