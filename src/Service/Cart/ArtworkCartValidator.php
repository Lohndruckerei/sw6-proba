<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Cart;

use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartValidatorInterface;
use Shopware\Core\Checkout\Cart\Error\ErrorCollection;
use Shopware\Core\Framework\Api\Context\AdminSalesChannelApiSource;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Serverseitige Bestellsperre (Vertrag: „Das Backend verhindert die Bestellung zusätzlich serverseitig“):
 * Positionen ohne Lieferweg, mit offener Kundenfreigabe oder unbeantworteter Frage blockieren die Bestellung.
 * Bestellungen, die Mitarbeiter in der Administration anlegen, sind ausgenommen.
 */
class ArtworkCartValidator implements CartValidatorInterface
{
    public function __construct(private readonly CartArtworkService $cartArtwork)
    {
    }

    public function validate(Cart $cart, ErrorCollection $errors, SalesChannelContext $context): void
    {
        if ($context->getContext()->getSource() instanceof AdminSalesChannelApiSource) {
            return;
        }
        $locale = $context->getLanguageInfo()->localeCode;
        foreach ($this->cartArtwork->blocking($cart, $context) as $item) {
            $errors->add(new ArtworkMissingError(
                $item['lineItemId'],
                $item['label'],
                $item['state'],
                ProbaTexts::get('cart.error.artwork', $locale, ['name' => $item['label']])
            ));
        }
    }
}
