<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Cart;

use Shopware\Core\Checkout\Cart\Error\Error;

/**
 * Warenkorb-Fehler: Für eine Position fehlen Angaben zu den Druckdaten (Lieferweg, Kundenfreigabe eines Hinweises,
 * Antwort auf eine Frage). Sperrt die Bestellung. Text im Shop über das Snippet `checkout.ld-proba-artwork-missing`
 * (Parameter %name%, %state%), die Meldung selbst ist der Rückfall.
 */
class ArtworkMissingError extends Error
{
    public const KEY = 'ld-proba-artwork-missing';

    public function __construct(
        private readonly string $lineItemId,
        private readonly string $name,
        private readonly string $state,
        string $message,
    ) {
        parent::__construct($message);
    }

    public function getId(): string
    {
        return self::KEY . '-' . $this->lineItemId;
    }

    public function getMessageKey(): string
    {
        return self::KEY;
    }

    public function getLevel(): int
    {
        return self::LEVEL_ERROR;
    }

    public function blockOrder(): bool
    {
        return true;
    }

    /**
     * Den Knopf nicht vom Server sperren: Die Angaben ändern sich auf der Seite ohne Neuladen („Später schicken“,
     * Upload), sonst bliebe er gesperrt. Die Sperre im Shop setzt der Order-Guard, die verbindliche `blockOrder()`.
     */
    public function blockResubmit(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    public function getParameters(): array
    {
        return ['name' => $this->name, 'state' => $this->state, 'lineItemId' => $this->lineItemId];
    }
}
