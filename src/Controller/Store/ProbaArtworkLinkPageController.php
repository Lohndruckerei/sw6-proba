<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Controller\Store;

use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Workflow\ArtworkLinkService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Seite „Neue Daten hochladen“ aus der Fehlermeldung (K1): `<Domain>/ld-proba/neue-daten/{token}` – so steht der Link
 * in der Mail (proba.artwork.rejected, artwork.uploadUrl). Ohne Login, nie im Cache, noindex.
 *
 * Rendert das Template der Frontend-Sitzung `@LdProba/storefront/page/ld-proba/artwork-link.html.twig` mit
 * `token` und `link` (Antwort von GET artwork-link/{token}, Vertrag artwork-link.schema.json; null bei unbekanntem
 * Token, dann Status 404).
 */
#[Route(defaults: ['_routeScope' => ['storefront'], '_httpCache' => false])]
class ProbaArtworkLinkPageController extends StorefrontController
{
    public const TEMPLATE = '@LdProba/storefront/page/ld-proba/artwork-link.html.twig';

    public function __construct(private readonly ArtworkLinkService $artworkLink)
    {
    }

    #[Route(path: '/ld-proba/neue-daten/{token}', name: 'frontend.ld-proba.artwork-link.page', methods: ['GET'])]
    public function page(string $token, Request $request, SalesChannelContext $context): Response
    {
        $status = Response::HTTP_OK;
        try {
            $link = $this->artworkLink->view($token, $context, ProbaStorefrontController::PREFIX);
        } catch (UploadException $e) {
            if ($e->statusCode !== Response::HTTP_NOT_FOUND) {
                throw $e;
            }
            $link = null;
            $status = Response::HTTP_NOT_FOUND;
        }

        $twig = $this->container->get('twig');
        if ($twig instanceof \Twig\Environment && $twig->getLoader()->exists(self::TEMPLATE)) {
            $response = $this->renderStorefront(self::TEMPLATE, ['token' => $token, 'link' => $link]);
        } else {
            // Template der Frontend-Sitzung fehlt noch: schlichte Seite statt Fehler 500
            $text = $link === null ? 'Dieser Link ist ungültig.' : htmlspecialchars((string) ($link['message']['text'] ?? ''), \ENT_QUOTES);
            $response = new Response('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Druckdaten</title><p>' . nl2br($text) . '</p>');
        }
        $response->setStatusCode($status);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
