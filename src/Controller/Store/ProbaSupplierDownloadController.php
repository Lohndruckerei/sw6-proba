<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Controller\Store;

use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Workflow\WorkflowException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Download-Link für Lieferanten (uebergabe.md 4., L5): `<Domain>/ld-proba/supplier-download/{token}` (die eine Datei
 * bzw. alle als ZIP) und `…/{token}/{datei}`. Ohne Login, nie im Cache, noindex; jeder Abruf wird protokolliert
 * (proba.artwork.handover_downloaded). Neue Version oder neue Übergabe sperrt den Link.
 */
#[Route(defaults: ['_routeScope' => ['storefront'], '_httpCache' => false])]
class ProbaSupplierDownloadController
{
    public function __construct(private readonly HandoverService $handovers)
    {
    }

    #[Route(path: '/ld-proba/supplier-download/{token}', name: 'frontend.ld-proba.supplier-download', methods: ['GET'])]
    public function package(string $token, SalesChannelContext $context): Response
    {
        return $this->respond($token, null, $context);
    }

    #[Route(path: '/ld-proba/supplier-download/{token}/{fileName}', name: 'frontend.ld-proba.supplier-download.file', requirements: ['fileName' => '[^/]+'], methods: ['GET'])]
    public function file(string $token, string $fileName, SalesChannelContext $context): Response
    {
        return $this->respond($token, rawurldecode($fileName), $context);
    }

    private function respond(string $token, ?string $fileName, SalesChannelContext $context): Response
    {
        try {
            ['stream' => $stream, 'name' => $name, 'mimeType' => $mime, 'size' => $size] = $this->handovers->download($token, $fileName, $context->getContext());
        } catch (WorkflowException $e) {
            $text = htmlspecialchars(ProbaTexts::get($e->textKey, $context->getLanguageInfo()->localeCode), \ENT_QUOTES);
            $response = new Response('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Druckdaten</title><p>' . $text . '</p>', $e->statusCode);

            return $this->secure($response);
        }

        $response = new StreamedResponse(static function () use ($stream): void {
            $out = fopen('php://output', 'wb');
            if ($out !== false) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
            }
            fclose($stream);
        });
        $response->headers->set('Content-Type', $mime);
        if ($size !== null) {
            $response->headers->set('Content-Length', (string) $size);
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $ascii = str_replace(['/', '\\', '%'], '_', preg_replace('/[^\x20-\x7E]/', '_', $name) ?? 'druckdaten');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name, $ascii));

        return $this->secure($response);
    }

    private function secure(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
