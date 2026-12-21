<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Controller\Store;

use Lohndruckerei\Proba\Service\Upload\FileMime;
use Lohndruckerei\Proba\Service\Account\ArtworkAccountService;
use Lohndruckerei\Proba\Service\Cart\CartArtworkService;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadOptions;
use Lohndruckerei\Proba\Service\Upload\UploadSerializer;
use Lohndruckerei\Proba\Service\Template\PrintTemplateService;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Lohndruckerei\Proba\Service\Workflow\ApprovalService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkLinkService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkQueryService;
use Lohndruckerei\Proba\Service\Workflow\WorkflowException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Store-API laut docs/contract/store-api.yaml (Upload, Optionen). Partnerportal und Apps rufen diese Routen auf,
 * der Shop die gleichnamigen Storefront-Routen (ProbaStorefrontController) mit denselben Bodies und Antworten.
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
class ProbaStoreApiController
{
    public const PREFIX = '/store-api/ld-proba';

    public function __construct(
        private readonly UploadService $uploads,
        private readonly UploadSerializer $serializer,
        private readonly UploadOptions $options,
        private readonly CartArtworkService $cartArtwork,
        private readonly ArtworkLinkService $artworkLink,
        private readonly ApprovalService $approvals,
        private readonly ArtworkQueryService $query,
        private readonly ArtworkAccountService $account,
        private readonly PrintTemplateService $templates,
    ) {
    }

    // Kundenkonto (Store-API 0.7): nur angemeldete Kunden, nur eigene Bestellungen

    #[Route(path: '/store-api/ld-proba/account/artwork', name: 'store-api.ld-proba.account.artwork', methods: ['GET'])]
    public function accountArtwork(Request $request, SalesChannelContext $context): JsonResponse
    {
        return $this->handle($context, function () use ($request, $context) {
            $ids = $request->query->all()['orderIds'] ?? [];

            return new JsonResponse($this->account->summary(\is_array($ids) ? array_values($ids) : [$ids], $context));
        });
    }

    #[Route(path: '/store-api/ld-proba/account/order/{orderId}/artwork', name: 'store-api.ld-proba.account.order.artwork', methods: ['GET'])]
    public function accountOrderArtwork(string $orderId, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->account->order($orderId, $context, $prefix)));
    }

    #[Route(path: '/store-api/ld-proba/account/line-item/{orderLineItemId}/file', name: 'store-api.ld-proba.account.line-item.file', methods: ['GET'])]
    public function accountLineItemFile(string $orderLineItemId, SalesChannelContext $context): Response
    {
        return $this->handle($context, fn () => $this->fileResponse($this->account->currentFileId($orderLineItemId, $context), $context, ArtworkQueryService::NAME_CUSTOMER));
    }

    #[Route(path: '/store-api/ld-proba/account/line-item/{orderLineItemId}/attach', name: 'store-api.ld-proba.account.line-item.attach', methods: ['POST'])]
    public function accountLineItemAttach(string $orderLineItemId, Request $request, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->account->attach($orderLineItemId, $this->body($request), $context, $prefix, $request->getClientIp())));
    }

    #[Route(path: '/store-api/ld-proba/account/line-item/{orderLineItemId}/reply', name: 'store-api.ld-proba.account.line-item.reply', methods: ['POST'])]
    public function accountLineItemReply(string $orderLineItemId, Request $request, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->account->reply($orderLineItemId, $this->body($request), $context, $prefix)));
    }

    #[Route(path: '/store-api/ld-proba/account/line-item/{orderLineItemId}/approval', name: 'store-api.ld-proba.account.line-item.approval', methods: ['GET'])]
    public function accountApproval(string $orderLineItemId, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->account->approval($orderLineItemId, $context, $prefix)));
    }

    #[Route(path: '/store-api/ld-proba/account/line-item/{orderLineItemId}/approval/file', name: 'store-api.ld-proba.account.line-item.approval.file', methods: ['GET'])]
    public function accountApprovalFile(string $orderLineItemId, SalesChannelContext $context): Response
    {
        return $this->handle($context, fn () => $this->fileResponse($this->account->approvalFileId($orderLineItemId, $context), $context, ArtworkQueryService::NAME_PROOF));
    }

    #[Route(path: '/store-api/ld-proba/account/line-item/{orderLineItemId}/approval/decide', name: 'store-api.ld-proba.account.line-item.approval.decide', methods: ['POST'])]
    public function accountApprovalDecide(string $orderLineItemId, Request $request, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->account->decideApproval($orderLineItemId, $this->body($request), $context, $prefix, $request->getClientIp())));
    }

    #[Route(path: '/store-api/ld-proba/approval/{token}', name: 'store-api.ld-proba.approval', methods: ['GET'])]
    public function approval(string $token, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->approvals->view($token, $context, $prefix)));
    }

    #[Route(path: '/store-api/ld-proba/approval/{token}/decide', name: 'store-api.ld-proba.approval.decide', methods: ['POST'])]
    public function approvalDecide(string $token, Request $request, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->approvals->decide($token, $this->body($request), $context, $prefix, $request->getClientIp())));
    }

    #[Route(path: '/store-api/ld-proba/approval/{token}/file', name: 'store-api.ld-proba.approval.file', methods: ['GET'])]
    public function approvalFile(string $token, SalesChannelContext $context): Response
    {
        return $this->handle($context, fn () => $this->fileResponse($this->approvals->proofFileId($token, $context), $context, ArtworkQueryService::NAME_PROOF));
    }

    /**
     * Version zum Anzeigen im Browser bzw. Herunterladen. Ab 0.9: eigene Datei mit dem Namen des Kunden, Freigabedatei
     * `FG_<baseNumber>[-Version].pdf`.
     */
    private function fileResponse(string $fileId, SalesChannelContext $context, string $naming): StreamedResponse
    {
        ['stream' => $stream, 'file' => $file, 'downloadName' => $name] = $this->query->fileStream($fileId, $context->getContext(), $naming);
        $response = new StreamedResponse(static function () use ($stream): void {
            $out = fopen('php://output', 'wb');
            if ($out !== false) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
            }
            fclose($stream);
        });
        $response->headers->set('Content-Type', FileMime::resolve($file->getType(), $file->getMimeType()));
        $response->headers->set('Content-Length', (string) $file->getSize());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $name, self::asciiFallback($name)));
        $response->setPrivate();

        return $response;
    }

    /**
     * Vorschaubilder vom Server gibt es erst mit den freien Werkzeugen; bis dahin 404 (proof.preview.server = false).
     */
    #[Route(path: '/store-api/ld-proba/approval/{token}/preview/{page}', name: 'store-api.ld-proba.approval.preview', requirements: ['page' => '\d+'], methods: ['GET'])]
    public function approvalPreview(string $token, int $page, SalesChannelContext $context): Response
    {
        return $this->handle($context, function () use ($token, $context) {
            $this->approvals->proofFileId($token, $context);

            return new JsonResponse(['errors' => [['code' => 'PROBA__NO_PREVIEW', 'detail' => 'no preview']]], 404);
        });
    }

    #[Route(path: '/store-api/ld-proba/options', name: 'store-api.ld-proba.options', methods: ['GET'])]
    public function options(SalesChannelContext $context): JsonResponse
    {
        return new JsonResponse($this->options->toArray($context));
    }

    #[Route(path: '/store-api/ld-proba/upload', name: 'store-api.ld-proba.upload.start', methods: ['POST'])]
    public function uploadStart(Request $request, SalesChannelContext $context): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->uploads->start($this->body($request), $context), 201));
    }

    #[Route(path: '/store-api/ld-proba/upload/{uploadId}/chunk/{index}', name: 'store-api.ld-proba.upload.chunk', requirements: ['index' => '\d+'], methods: ['PUT'])]
    public function uploadChunk(string $uploadId, int $index, Request $request, SalesChannelContext $context): JsonResponse
    {
        return $this->handle($context, function () use ($uploadId, $index, $request, $context) {
            $body = $request->getContent(true);

            return new JsonResponse($this->uploads->chunk($uploadId, $index, $body, $context));
        });
    }

    #[Route(path: '/store-api/ld-proba/upload/{uploadId}/complete', name: 'store-api.ld-proba.upload.complete', methods: ['POST'])]
    public function uploadComplete(string $uploadId, Request $request, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, function () use ($uploadId, $request, $context, $prefix) {
            // Body = Target (lineItemId bzw. productId + configuration), optional
            $upload = $this->uploads->complete($uploadId, $this->body($request, false), $context);

            return new JsonResponse($this->serializer->toArray($upload, $prefix));
        });
    }

    #[Route(path: '/store-api/ld-proba/quick-check', name: 'store-api.ld-proba.quick-check', methods: ['POST'])]
    public function quickCheck(Request $request, SalesChannelContext $context): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->uploads->quickCheck($this->body($request), $context)));
    }

    /** Druckvorlage zur gewählten Konfiguration als PDF (Store-API 0.9.5, Vorschlag F2). */
    #[Route(path: '/store-api/ld-proba/template', name: 'store-api.ld-proba.template', methods: ['POST'])]
    public function template(Request $request, SalesChannelContext $context): Response
    {
        return $this->handle($context, function () use ($request, $context): Response {
            $body = $this->body($request);
            $target = \is_array($body['target'] ?? null) ? $body['target'] : null;
            if ($target === null) {
                throw UploadException::invalid('target');
            }
            $template = $this->templates->build($target, $context);

            return new Response($template['pdf'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $template['fileName'] . '"',
                'Cache-Control' => 'private, no-store',
            ]);
        });
    }

    #[Route(path: '/store-api/ld-proba/cart/artwork', name: 'store-api.ld-proba.cart.artwork', methods: ['GET'])]
    public function cartArtwork(SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->cartArtwork->state($context, $prefix)));
    }

    #[Route(path: '/store-api/ld-proba/cart/line-item/{lineItemId}/artwork', name: 'store-api.ld-proba.cart.line-item.artwork', methods: ['PATCH'])]
    public function cartLineItemArtwork(string $lineItemId, Request $request, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->cartArtwork->patch(
            $lineItemId,
            $this->body($request),
            $context,
            $prefix,
            CartArtworkService::sourceFor($prefix),
            $request->getClientIp()
        )));
    }

    #[Route(path: '/store-api/ld-proba/artwork-link/{token}', name: 'store-api.ld-proba.artwork-link', methods: ['GET'])]
    public function artworkLink(string $token, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->artworkLink->view($token, $context, $prefix)));
    }

    #[Route(path: '/store-api/ld-proba/artwork-link/{token}/attach', name: 'store-api.ld-proba.artwork-link.attach', methods: ['POST'])]
    public function artworkLinkAttach(string $token, Request $request, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, function () use ($token, $request, $context, $prefix) {
            $body = $this->body($request);
            $uploadIds = VersionParts::uploadIds($body); // ab 0.9 auch uploadIds[] (Teile a, b …)
            if ($uploadIds === null || $uploadIds === []) {
                throw UploadException::invalid('uploadId');
            }
            $acks = \is_array($body['acknowledgements'] ?? null) ? array_values($body['acknowledgements']) : [];

            $distribution = \is_array($body['distribution'] ?? null) ? array_values($body['distribution']) : null;
            $answers = \is_array($body['answers'] ?? null) ? array_values($body['answers']) : null;

            return new JsonResponse($this->artworkLink->attach($token, $uploadIds, $acks, $context, $prefix, $request->getClientIp(), $distribution, $answers));
        });
    }

    #[Route(path: '/store-api/ld-proba/upload/{uploadId}', name: 'store-api.ld-proba.upload.get', methods: ['GET'])]
    public function uploadGet(string $uploadId, SalesChannelContext $context, string $prefix = self::PREFIX): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->serializer->toArray($this->uploads->get($uploadId, $context), $prefix)));
    }

    #[Route(path: '/store-api/ld-proba/upload/{uploadId}', name: 'store-api.ld-proba.upload.delete', methods: ['DELETE'])]
    public function uploadDelete(string $uploadId, SalesChannelContext $context): Response
    {
        return $this->handle($context, function () use ($uploadId, $context) {
            $this->uploads->delete($uploadId, $context);

            return new Response(null, 204);
        });
    }

    #[Route(path: '/store-api/ld-proba/upload/{uploadId}/file', name: 'store-api.ld-proba.upload.file', methods: ['GET'])]
    public function uploadFile(string $uploadId, SalesChannelContext $context): Response
    {
        return $this->handle($context, function () use ($uploadId, $context) {
            ['stream' => $stream, 'upload' => $upload] = $this->uploads->readFile($uploadId, $context);
            $response = new StreamedResponse(static function () use ($stream): void {
                $out = fopen('php://output', 'wb');
                if ($out !== false) {
                    stream_copy_to_stream($stream, $out);
                    fclose($out);
                }
                fclose($stream);
            });
            $response->headers->set('Content-Type', FileMime::resolve($upload->getType(), $upload->getMimeType()));
            $response->headers->set('Content-Length', (string) $upload->getSize());
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
                ResponseHeaderBag::DISPOSITION_INLINE,
                $upload->getFileName(),
                self::asciiFallback($upload->getFileName())
            ));
            $response->setPrivate();

            return $response;
        });
    }

    /**
     * Vorschaubilder vom Server gibt es erst mit den freien Werkzeugen (Stufe 4); bis dahin immer 404.
     */
    #[Route(path: '/store-api/ld-proba/upload/{uploadId}/preview/{page}', name: 'store-api.ld-proba.upload.preview', requirements: ['page' => '\d+'], methods: ['GET'])]
    public function uploadPreview(string $uploadId, int $page, SalesChannelContext $context): Response
    {
        return $this->handle($context, function () use ($uploadId, $context) {
            $this->uploads->get($uploadId, $context);

            return new JsonResponse(['errors' => [['code' => 'PROBA__NO_PREVIEW', 'detail' => 'no preview']]], 404);
        });
    }

    /**
     * @template T of Response
     *
     * @param callable(): T $action
     *
     * @return T|JsonResponse
     */
    private function handle(SalesChannelContext $context, callable $action): Response
    {
        try {
            return $action();
        } catch (UploadException $e) {
            $error = [
                'code' => $e->errorCode,
                'detail' => ProbaTexts::get($e->textKey, $context->getLanguageInfo()->localeCode, $e->params),
            ];
            if ($e->meta !== []) {
                $error['meta'] = $e->meta;
            }

            return new JsonResponse(['errors' => [$error]], $e->statusCode);
        } catch (WorkflowException $e) {
            return new JsonResponse(['errors' => [$e->toError($context->getLanguageInfo()->localeCode)]], $e->statusCode);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request, bool $required = true): array
    {
        if ($request->getContent() === '') {
            if ($required) {
                throw UploadException::invalid('body');
            }

            return [];
        }
        try {
            $data = json_decode($request->getContent(), true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw UploadException::invalid('JSON');
        }
        if (!\is_array($data)) {
            throw UploadException::invalid('JSON');
        }

        return $data;
    }

    private static function asciiFallback(string $fileName): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $fileName) ?? 'datei';

        return str_replace(['/', '\\', '%'], '_', $ascii);
    }
}
