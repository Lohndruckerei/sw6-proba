<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Controller\Store;

use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Workflow\ApprovalService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Freigabeseite des Korrekturabzugs (K2): `<Domain>/ld-proba/freigabe/{token}` – so steht der Link in der Mail
 * (proba.artwork.approval_requested, artwork.approvalUrl). Ohne Login, nie im Cache, noindex.
 *
 * Rendert das Template der Frontend-Sitzung `@LdProba/storefront/page/ld-proba/approval.html.twig` mit `token` und
 * `approval` (Antwort von GET approval/{token}, approval.schema.json; null bei unbekanntem Token, dann Status 404).
 */
#[Route(defaults: ['_routeScope' => ['storefront'], '_httpCache' => false])]
class ProbaApprovalPageController extends StorefrontController
{
    public const TEMPLATE = '@LdProba/storefront/page/ld-proba/approval.html.twig';

    public function __construct(private readonly ApprovalService $approvals)
    {
    }

    #[Route(path: '/ld-proba/freigabe/{token}', name: 'frontend.ld-proba.approval.page', methods: ['GET'])]
    public function page(string $token, SalesChannelContext $context): Response
    {
        $status = Response::HTTP_OK;
        try {
            $approval = $this->approvals->view($token, $context, ProbaStorefrontController::PREFIX);
        } catch (UploadException $e) {
            if ($e->statusCode !== Response::HTTP_NOT_FOUND) {
                throw $e;
            }
            $approval = null;
            $status = Response::HTTP_NOT_FOUND;
        }

        $twig = $this->container->get('twig');
        if ($twig instanceof \Twig\Environment && $twig->getLoader()->exists(self::TEMPLATE)) {
            $response = $this->renderStorefront(self::TEMPLATE, ['token' => $token, 'approval' => $approval]);
        } else {
            // Template der Frontend-Sitzung fehlt noch: schlichte Seite statt Fehler 500
            $text = $approval === null ? 'Dieser Link ist ungültig.' : htmlspecialchars((string) ($approval['approvalText']['text'] ?? ''), \ENT_QUOTES);
            $response = new Response('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Druckfreigabe</title><p>' . $text . '</p>');
        }
        $response->setStatusCode($status);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
