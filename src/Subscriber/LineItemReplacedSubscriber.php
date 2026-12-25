<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Cart\CartArtworkService;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Mensura „Konfiguration ändern“ ersetzt eine Warenkorbposition unter derselben ID: die Datei bleibt dran und wird
 * gegen das neue Format und die neue Menge geprüft. Lose gekoppelt: nur der Ereignisname, keine Mensura-Klasse.
 */
class LineItemReplacedSubscriber implements EventSubscriberInterface
{
    public const EVENT = 'ld_mensura.line_item.replaced';

    public function __construct(
        private readonly CartService $cartService,
        private readonly UploadService $uploads,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'onReplaced'];
    }

    public function onReplaced(object $event): void
    {
        if (!method_exists($event, 'getLineItemId') || !method_exists($event, 'getSalesChannelContext')) {
            return;
        }
        $context = $event->getSalesChannelContext();
        if (!$context instanceof SalesChannelContext) {
            return;
        }
        $lineItemId = (string) $event->getLineItemId();
        try {
            $lineItem = $this->cartService->getCart($context->getToken(), $context)->getLineItems()->get($lineItemId);
            $ids = $lineItem !== null ? CartArtworkService::artwork($lineItem)['uploadIds'] : [];
            if ($ids !== []) {
                $this->uploads->quickCheck(['uploadIds' => $ids, 'target' => ['lineItemId' => $lineItemId]], $context);
            }
        } catch (\Throwable $e) {
            // Die Änderung der Position darf daran nicht scheitern
            $this->logger->error('Proba: Datei nach geänderter Konfiguration nicht geprüft', ['lineItemId' => $lineItemId, 'exception' => $e->getMessage()]);
        }
    }
}
