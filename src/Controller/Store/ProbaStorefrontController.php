<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Controller\Store;

use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Storefront-Routen (docs/contract/README.md): Shopware 6.7 gibt den Kontext-Token nicht an HTML/JS heraus,
 * deshalb ruft der Shop diese Routen mit dem Sitzungskontext auf. Gleiche Bodies und Antworten wie die
 * Store-API, intern dieselben Methoden. Nie im HTTP-Cache.
 */
#[Route(defaults: ['_routeScope' => ['storefront'], 'XmlHttpRequest' => true, '_httpCache' => false])]
class ProbaStorefrontController
{
    public const PREFIX = '/ld-proba';

    public function __construct(private readonly ProbaStoreApiController $storeApi)
    {
    }

    #[Route(path: '/ld-proba/options', name: 'frontend.ld-proba.options', methods: ['GET'])]
    public function options(SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->options($context));
    }

    #[Route(path: '/ld-proba/upload', name: 'frontend.ld-proba.upload.start', methods: ['POST'])]
    public function uploadStart(Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->uploadStart($request, $context));
    }

    #[Route(path: '/ld-proba/upload/{uploadId}/chunk/{index}', name: 'frontend.ld-proba.upload.chunk', requirements: ['index' => '\d+'], methods: ['PUT'])]
    public function uploadChunk(string $uploadId, int $index, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->uploadChunk($uploadId, $index, $request, $context));
    }

    #[Route(path: '/ld-proba/upload/{uploadId}/complete', name: 'frontend.ld-proba.upload.complete', methods: ['POST'])]
    public function uploadComplete(string $uploadId, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->uploadComplete($uploadId, $request, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/quick-check', name: 'frontend.ld-proba.quick-check', methods: ['POST'])]
    public function quickCheck(Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->quickCheck($request, $context));
    }

    #[Route(path: '/ld-proba/template', name: 'frontend.ld-proba.template', methods: ['POST'])]
    public function template(Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->template($request, $context));
    }

    #[Route(path: '/ld-proba/cart/artwork', name: 'frontend.ld-proba.cart.artwork', methods: ['GET'])]
    public function cartArtwork(SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->cartArtwork($context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/cart/line-item/{lineItemId}/artwork', name: 'frontend.ld-proba.cart.line-item.artwork', methods: ['PATCH'])]
    public function cartLineItemArtwork(string $lineItemId, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->cartLineItemArtwork($lineItemId, $request, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/artwork-link/{token}', name: 'frontend.ld-proba.artwork-link', methods: ['GET'])]
    public function artworkLink(string $token, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->artworkLink($token, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/artwork-link/{token}/attach', name: 'frontend.ld-proba.artwork-link.attach', methods: ['POST'])]
    public function artworkLinkAttach(string $token, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->artworkLinkAttach($token, $request, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/approval/{token}', name: 'frontend.ld-proba.approval', methods: ['GET'])]
    public function approval(string $token, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->approval($token, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/approval/{token}/decide', name: 'frontend.ld-proba.approval.decide', methods: ['POST'])]
    public function approvalDecide(string $token, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->approvalDecide($token, $request, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/approval/{token}/file', name: 'frontend.ld-proba.approval.file', methods: ['GET'])]
    public function approvalFile(string $token, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->approvalFile($token, $context));
    }

    #[Route(path: '/ld-proba/approval/{token}/preview/{page}', name: 'frontend.ld-proba.approval.preview', requirements: ['page' => '\d+'], methods: ['GET'])]
    public function approvalPreview(string $token, int $page, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->approvalPreview($token, $page, $context));
    }

    // Kundenkonto (Store-API 0.7)

    #[Route(path: '/ld-proba/account/artwork', name: 'frontend.ld-proba.account.artwork', methods: ['GET'])]
    public function accountArtwork(Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountArtwork($request, $context));
    }

    #[Route(path: '/ld-proba/account/order/{orderId}/artwork', name: 'frontend.ld-proba.account.order.artwork', methods: ['GET'])]
    public function accountOrderArtwork(string $orderId, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountOrderArtwork($orderId, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/account/line-item/{orderLineItemId}/file', name: 'frontend.ld-proba.account.line-item.file', methods: ['GET'])]
    public function accountLineItemFile(string $orderLineItemId, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountLineItemFile($orderLineItemId, $context));
    }

    #[Route(path: '/ld-proba/account/line-item/{orderLineItemId}/attach', name: 'frontend.ld-proba.account.line-item.attach', methods: ['POST'])]
    public function accountLineItemAttach(string $orderLineItemId, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountLineItemAttach($orderLineItemId, $request, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/account/line-item/{orderLineItemId}/reply', name: 'frontend.ld-proba.account.line-item.reply', methods: ['POST'])]
    public function accountLineItemReply(string $orderLineItemId, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountLineItemReply($orderLineItemId, $request, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/account/line-item/{orderLineItemId}/approval', name: 'frontend.ld-proba.account.line-item.approval', methods: ['GET'])]
    public function accountApproval(string $orderLineItemId, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountApproval($orderLineItemId, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/account/line-item/{orderLineItemId}/approval/file', name: 'frontend.ld-proba.account.line-item.approval.file', methods: ['GET'])]
    public function accountApprovalFile(string $orderLineItemId, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountApprovalFile($orderLineItemId, $context));
    }

    #[Route(path: '/ld-proba/account/line-item/{orderLineItemId}/approval/decide', name: 'frontend.ld-proba.account.line-item.approval.decide', methods: ['POST'])]
    public function accountApprovalDecide(string $orderLineItemId, Request $request, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->accountApprovalDecide($orderLineItemId, $request, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/upload/{uploadId}', name: 'frontend.ld-proba.upload.get', methods: ['GET'])]
    public function uploadGet(string $uploadId, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->uploadGet($uploadId, $context, self::PREFIX));
    }

    #[Route(path: '/ld-proba/upload/{uploadId}', name: 'frontend.ld-proba.upload.delete', methods: ['DELETE'])]
    public function uploadDelete(string $uploadId, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->uploadDelete($uploadId, $context));
    }

    #[Route(path: '/ld-proba/upload/{uploadId}/file', name: 'frontend.ld-proba.upload.file', methods: ['GET'])]
    public function uploadFile(string $uploadId, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->uploadFile($uploadId, $context));
    }

    #[Route(path: '/ld-proba/upload/{uploadId}/preview/{page}', name: 'frontend.ld-proba.upload.preview', requirements: ['page' => '\d+'], methods: ['GET'])]
    public function uploadPreview(string $uploadId, int $page, SalesChannelContext $context): Response
    {
        return $this->private($this->storeApi->uploadPreview($uploadId, $page, $context));
    }

    /** Antworten hängen an Kunde und Warenkorb – nie zwischenspeichern. */
    private function private(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
