<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Cart\ArtworkMissingError;
use Shopware\Core\Checkout\Cart\Error\Error;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Offcanvas\OffcanvasCartPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Testbericht 04.12. F4: Im Warenkorb (Seite und Offcanvas) zeigt Shopware Warenkorb-Fehler als rote Meldung aus der
 * Sitzung. Für „Druckdaten fehlen“ wäre das zu früh (der Kunde konnte noch nicht wählen) und bliebe nach der Wahl bis
 * zum Neuladen stehen. Dort zeigt Proba stattdessen den neutralen Hinweis über der Tabelle, der sich ohne Neuladen
 * aktualisiert (order-guard, remind). Gesperrt wird weiter serverseitig (ArtworkCartValidator), rot erst auf der
 * Bestellbestätigung nach „Zur Kasse“.
 */
class CartArtworkNoticeSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutCartPageLoadedEvent::class => 'onCartPage',
            OffcanvasCartPageLoadedEvent::class => 'onOffcanvas',
        ];
    }

    public function onCartPage(CheckoutCartPageLoadedEvent $event): void
    {
        self::hide($event->getPage()->getCart()->getErrors());
    }

    public function onOffcanvas(OffcanvasCartPageLoadedEvent $event): void
    {
        self::hide($event->getPage()->getCart()->getErrors());
    }

    /**
     * @param iterable<Error> $errors
     */
    private static function hide(iterable $errors): void
    {
        foreach ($errors as $error) {
            if ($error instanceof ArtworkMissingError && method_exists($errors, 'remove')) {
                $errors->remove($error->getId());
            }
        }
    }
}
