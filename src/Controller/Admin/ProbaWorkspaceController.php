<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Controller\Admin;

use Lohndruckerei\Proba\Service\Upload\FileMime;
use Lohndruckerei\Proba\Core\Content\Artwork\ArtworkStatus;
use Lohndruckerei\Proba\Core\Content\Handover\ProbaHandoverEntity;
use Lohndruckerei\Proba\Service\Handover\ExchangeRules;
use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\Station\StationService;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Lohndruckerei\Proba\Service\Upload\UploadOptions;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Lohndruckerei\Proba\Service\Workflow\ApprovalReminderService;
use Lohndruckerei\Proba\Service\Workflow\ApprovalService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkQueryService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkVersionService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Lohndruckerei\Proba\Service\Workflow\WorkflowException;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API des Arbeitsplatzes laut docs/contract/admin-api.yaml (0.1 Stufe 3; 0.2 Freigeben/Übergeben;
 * 0.4 Korrekturabzug; 0.6 Datentausch).
 *
 * Die Rechte prüft Shopware über `_acl` je Route (`ld_proba.viewer` lesen, `ld_proba.editor` handeln,
 * `ld_proba.release` an Produktion bzw. Lieferant übergeben); die Dienste
 * der Prüfung laufen im System-Scope und kennen den Benutzer aus der Quelle des Context. Fehler kommen im Format
 * `Errors`; bei 409 (veraltete Version, Status passt nicht) hängt der Controller die aktuelle Akte an `meta.artwork` (W5).
 * Aktionen antworten mit der neuen Akte, damit die Oberfläche sofort den echten Stand zeigt.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class ProbaWorkspaceController
{
    public const VIEWER = 'ld_proba.viewer';
    public const EDITOR = 'ld_proba.editor';
    public const RELEASE = 'ld_proba.release';

    private const PREFIX = '/api/_action/ld-proba';

    /** @var array<string, string> Sprach-ID => Locale */
    private array $locales = [];

    public function __construct(
        private readonly ArtworkQueryService $query,
        private readonly ArtworkWorkflowService $workflow,
        private readonly ArtworkVersionService $versions,
        private readonly UploadService $uploads,
        private readonly EntityRepository $languageRepository,
        private readonly HandoverService $handovers,
        private readonly ApprovalService $approvals,
        private readonly ApprovalReminderService $approvalReminders,
        private readonly EntityRepository $handoverRepository,
        private readonly StationService $stations,
        private readonly EntityRepository $userRepository,
    ) {
    }

    #[Route(path: self::PREFIX . '/workspace/counts', name: 'api.action.ld-proba.workspace.counts', defaults: ['_acl' => [self::VIEWER]], methods: ['GET'])]
    public function counts(Context $context): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->query->counts($context)));
    }

    /**
     * Zähler der Prüfstationen (Ordo-Stationen vom Typ `proba.check`, P3), eine Abfrage für alle: `{stations: [{id, config}]}`
     * → `{<stationId>: {count, warn}}` (Muster `counts(stations)` aus registerStationType, Ordo 1.22, 5.13.8).
     */
    #[Route(path: self::PREFIX . '/stations/check-counts', name: 'api.action.ld-proba.stations.check-counts', defaults: ['_acl' => [self::VIEWER]], methods: ['POST'])]
    public function checkStationCounts(Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($request): JsonResponse {
            $stations = array_values(array_filter((array) ($this->body($request, false)['stations'] ?? []), 'is_array'));

            return new JsonResponse((object) $this->query->checkStationCounts(\array_slice($stations, 0, 50)));
        });
    }

    /**
     * Anfrage von außen entscheiden (Ordo 1.22, 5.13.5): `{decision: accepted|declined, note}` (note bei declined Pflicht).
     * Antwort: Akte. Proba meldet `proba.artwork.request_decided` an Ordo.
     */
    #[Route(path: self::PREFIX . '/artwork/{artworkId}/request/decide', name: 'api.action.ld-proba.artwork.request.decide', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function requestDecide(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            $this->stations->decide($artworkId, (string) ($body['decision'] ?? ''), self::optionalString($body, 'note', 1000), $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        }, $artworkId);
    }

    /**
     * Datenservice vorschlagen (Ordo 1.26, 5.17.4, E20): `{note, minutes?}` (note Pflicht, minutes 1–1440). Antwort: Akte.
     * Proba meldet `proba.artwork.data_service_suggested`; Ordo legt eine Aufgabe an. Nie automatisch berechnen.
     */
    #[Route(path: self::PREFIX . '/artwork/{artworkId}/data-service', name: 'api.action.ld-proba.artwork.data-service', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function dataService(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            $this->stations->suggestDataService($artworkId, $body['minutes'] ?? null, $body['note'] ?? null, $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        }, $artworkId);
    }

    #[Route(path: self::PREFIX . '/workspace/{area}', name: 'api.action.ld-proba.workspace.list', defaults: ['_acl' => [self::VIEWER]], methods: ['POST'])]
    public function list(string $area, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->query->list($area, $this->body($request, false), $context)));
    }

    #[Route(path: self::PREFIX . '/artwork/{artworkId}', name: 'api.action.ld-proba.artwork', defaults: ['_acl' => [self::VIEWER]], methods: ['GET'])]
    public function artwork(string $artworkId, Context $context): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->query->artwork($artworkId, $context)));
    }

    #[Route(path: self::PREFIX . '/artwork-file/{fileId}/file', name: 'api.action.ld-proba.artwork-file', defaults: ['_acl' => [self::VIEWER]], methods: ['GET'])]
    public function file(string $fileId, Request $request, Context $context): Response
    {
        return $this->handle($context, function () use ($fileId, $request, $context): Response {
            $part = $request->query->get('part'); // ab Admin-API 0.13: Original eines Teils (a, b …)
            ['stream' => $stream, 'file' => $file, 'downloadName' => $name, 'size' => $size, 'mimeType' => $mimeType, 'type' => $type]
                = $this->query->fileStream($fileId, $context, ArtworkQueryService::NAME_INTERNAL, \is_string($part) && preg_match('/^[a-z]$/', $part) === 1 ? $part : null);
            $download = filter_var($request->query->get('download', false), \FILTER_VALIDATE_BOOL);
            $response = new StreamedResponse(static function () use ($stream): void {
                $out = fopen('php://output', 'wb');
                if ($out !== false) {
                    stream_copy_to_stream($stream, $out);
                    fclose($out);
                }
                fclose($stream);
            });
            $response->headers->set('Content-Type', FileMime::resolve($type, $mimeType));
            $response->headers->set('Content-Length', (string) $size);
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
                $download ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
                $name,
                self::asciiFallback($name)
            ));
            $response->setPrivate();

            return $response;
        });
    }

    #[Route(path: self::PREFIX . '/artwork/{artworkId}/check-item/{itemId}', name: 'api.action.ld-proba.artwork.check-item', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function checkItem(string $artworkId, string $itemId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $itemId, $request, $context): JsonResponse {
            $body = $this->body($request);
            if (!\is_string($body['versionId'] ?? null)) {
                throw UploadException::invalid('versionId');
            }
            if (!\is_bool($body['done'] ?? null)) {
                throw UploadException::invalid('done');
            }
            $result = $this->workflow->checkItem($artworkId, $itemId, $body['versionId'], $body['done'], self::optionalString($body, 'note', 1000), $context);
            // Punkt im Format der Akte (admin-artwork checkItem), damit die Oberfläche ihn direkt ersetzen kann
            $akte = $this->query->artwork($artworkId, $context);
            $item = null;
            foreach ($akte['checklist'] as $candidate) {
                if ($candidate['id'] === $itemId) {
                    $item = $candidate;
                    break;
                }
            }

            return new JsonResponse(['item' => $item, 'checklist' => $result['checklist']]);
        });
    }

    #[Route(path: self::PREFIX . '/artwork/{artworkId}/reject', name: 'api.action.ld-proba.artwork.reject', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function reject(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            // admin-api 0.2: ohne Angabe bzw. null gilt die Einstellung customerLinkDays (entscheidet der Dienst)
            $validDays = $body['linkValidDays'] ?? null;
            if ($validDays !== null && (!\is_int($validDays) || $validDays < 1 || $validDays > 365)) {
                throw UploadException::invalid('linkValidDays');
            }
            $this->workflow->reject($artworkId, self::versionId($body), self::blockKeys($body), self::optionalString($body, 'text', 5000), self::flag($body, 'notifyCustomer', true), $validDays, $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    #[Route(path: self::PREFIX . '/artwork/{artworkId}/question', name: 'api.action.ld-proba.artwork.question', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function question(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            $this->workflow->question($artworkId, self::versionId($body), self::blockKeys($body), self::optionalString($body, 'text', 5000), self::flag($body, 'notifyCustomer', true), $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    #[Route(path: self::PREFIX . '/artwork/{artworkId}/resume', name: 'api.action.ld-proba.artwork.resume', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function resume(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            $this->workflow->resume($artworkId, self::versionId($body), self::optionalString($body, 'note', 1000), $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    #[Route(path: self::PREFIX . '/artwork/{artworkId}/note', name: 'api.action.ld-proba.artwork.note', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function note(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            if (!\is_string($body['text'] ?? null)) {
                throw UploadException::invalid('text');
            }
            $this->workflow->note($artworkId, mb_substr($body['text'], 0, 5000), $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    #[Route(path: self::PREFIX . '/artwork/{artworkId}/upload', name: 'api.action.ld-proba.artwork.upload', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function uploadStart(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            // Früh melden, wenn die Position keine neue Version annimmt (statt erst nach dem Hochladen)
            $artwork = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->workflow->load($artworkId, $c));
            // 0.6: nach der Übergabe (released, exchange_requested) als Datentausch-Anfrage bzw. direkt ersetzen
            if (!\in_array($artwork->getStatus(), ArtworkVersionService::ACCEPTS_VERSION, true) && !\in_array($artwork->getStatus(), ExchangeRules::STATUSES, true)) {
                throw WorkflowException::statusNotAllowed($artworkId, $artwork->getStatus(), 'upload');
            }
            $body = $this->body($request);
            // Offene Formate (ZIP, INDD, DOCX …) nur bei Übernahme offener Daten in Bearbeitung (Vertrag: takeoverFormats bei in_work)
            $extension = strtolower(pathinfo(\is_string($body['fileName'] ?? null) ? $body['fileName'] : '', \PATHINFO_EXTENSION));
            if (UploadOptions::isTakeoverExtension($extension) && $artwork->getStatus() !== ArtworkStatus::IN_WORK) {
                throw new UploadException(415, 'PROBA__FORMAT_NOT_ALLOWED', 'error.format_not_allowed', [
                    'ext' => $extension,
                    'list' => implode(', ', array_merge(...array_values(UploadOptions::FORMATS))),
                ]);
            }

            return new JsonResponse($this->uploads->startStaff($body, $context), 201);
        });
    }

    #[Route(path: self::PREFIX . '/upload/{uploadId}/chunk/{index}', name: 'api.action.ld-proba.upload.chunk', requirements: ['index' => '\d+'], defaults: ['_acl' => [self::EDITOR]], methods: ['PUT'])]
    public function uploadChunk(string $uploadId, int $index, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->uploads->chunkStaff($uploadId, $index, $request->getContent(true), $context)));
    }

    #[Route(path: self::PREFIX . '/upload/{uploadId}/complete', name: 'api.action.ld-proba.upload.complete', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function uploadComplete(string $uploadId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($uploadId, $request, $context): JsonResponse {
            $body = $this->body($request);
            if (!\is_string($body['artworkId'] ?? null)) {
                throw UploadException::invalid('artworkId');
            }
            if (!\is_string($body['reason'] ?? null)) {
                throw UploadException::invalid('reason');
            }
            $this->versions->completeStaffUpload(
                $uploadId,
                $body['artworkId'],
                self::versionId($body),
                $body['reason'],
                self::optionalString($body, 'note', 500),
                self::flag($body, 'keepDoneManualItems', false),
                $context
            );

            return new JsonResponse($this->query->artwork($body['artworkId'], $context));
        });
    }

    /**
     * Freigeben (0.2): manual_review/in_work → approved; offene Fehler der Checkliste → 409 PROBA__CHECKLIST_OPEN.
     */
    #[Route(path: self::PREFIX . '/artwork/{artworkId}/approve', name: 'api.action.ld-proba.artwork.approve', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function approve(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            $this->workflow->approve($artworkId, self::requiredVersionId($body), self::optionalString($body, 'note', 1000), $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    /**
     * Übergeben (0.2): approved → released, Ziel aus destination der Akte (supplierId nur bei destination.chooseable).
     */
    #[Route(path: self::PREFIX . '/artwork/{artworkId}/release', name: 'api.action.ld-proba.artwork.release', defaults: ['_acl' => [self::RELEASE]], methods: ['POST'])]
    public function release(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            $this->handovers->release(
                $artworkId,
                self::requiredVersionId($body),
                self::optionalId($body, 'supplierId'),
                self::optionalId($body, 'interfaceId'),
                self::optionalString($body, 'note', 1000),
                $context
            );

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    /**
     * Übergabe erneut senden bzw. Link verlängern (0.2). Antwort und Konflikte mit der Akte der Position.
     */
    #[Route(path: self::PREFIX . '/handover/{handoverId}/resend', name: 'api.action.ld-proba.handover.resend', defaults: ['_acl' => [self::RELEASE]], methods: ['POST'])]
    public function resend(string $handoverId, Request $request, Context $context): JsonResponse
    {
        $artworkId = $this->handoverArtworkId($handoverId, $context);

        return $this->handle($context, function () use ($handoverId, $artworkId, $request, $context): JsonResponse {
            if ($artworkId === null) {
                throw new WorkflowException(404, 'PROBA__HANDOVER_NOT_FOUND', 'handover.not_found');
            }
            $body = $this->body($request, false);
            $days = $body['extendLinkDays'] ?? null;
            if ($days !== null && (!\is_int($days) || $days < 1 || $days > 365)) {
                throw UploadException::invalid('extendLinkDays');
            }
            $this->handovers->resend($handoverId, self::optionalId($body, 'interfaceId'), $days, $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        }, $artworkId);
    }

    /**
     * Korrekturabzug senden bzw. neu senden (0.4): Status → awaiting_approval.
     */
    #[Route(path: self::PREFIX . '/artwork/{artworkId}/approval', name: 'api.action.ld-proba.artwork.approval', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function approvalRequest(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            $this->approvals->request($artworkId, self::requiredVersionId($body), self::optionalString($body, 'text', 5000), $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    /**
     * Erinnerungen an den offenen Korrekturabzug neu starten (0.4). Unbekannte Position: 404 (vor dem Dienst geprüft).
     */
    #[Route(path: self::PREFIX . '/artwork/{artworkId}/approval/reminders/restart', name: 'api.action.ld-proba.artwork.approval.reminders.restart', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function approvalRemindersRestart(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->workflow->load($artworkId, $c));
            $body = $this->body($request, false);
            $this->approvalReminders->restart($artworkId, self::optionalString($body, 'reason', 1000), $context);

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    /**
     * Datentausch nach der Übergabe entscheiden (0.6): accept → angefragte Version aktuell, decline → zurück auf released.
     */
    #[Route(path: self::PREFIX . '/artwork/{artworkId}/exchange/decide', name: 'api.action.ld-proba.artwork.exchange.decide', defaults: ['_acl' => [self::RELEASE]], methods: ['POST'])]
    public function exchangeDecide(string $artworkId, Request $request, Context $context): JsonResponse
    {
        return $this->handle($context, function () use ($artworkId, $request, $context): JsonResponse {
            $body = $this->body($request);
            if (!\is_string($body['decision'] ?? null)) {
                throw UploadException::invalid('decision');
            }
            $this->versions->decideExchange(
                $artworkId,
                self::requiredVersionId($body),
                $body['decision'],
                self::optionalString($body, 'note', 1000),
                self::optionalString($body, 'text', 5000),
                $context
            );

            return new JsonResponse($this->query->artwork($artworkId, $context));
        });
    }

    #[Route(path: self::PREFIX . '/message-blocks', name: 'api.action.ld-proba.message-blocks', defaults: ['_acl' => [self::VIEWER]], methods: ['GET'])]
    public function messageBlocks(Context $context): JsonResponse
    {
        return $this->handle($context, fn () => new JsonResponse($this->query->messageBlocks($context)));
    }

    /**
     * @param callable(): Response $action
     * @param string|null          $artworkId Position für meta.artwork, wenn der Fehler sie nicht nennt (z. B. Übergabe)
     */
    private function handle(Context $context, callable $action, ?string $artworkId = null): Response
    {
        try {
            return $action();
        } catch (WorkflowException $e) {
            $error = $e->toError($this->locale($context));
            $conflictArtwork = \is_string($e->meta['artworkId'] ?? null) ? $e->meta['artworkId'] : $artworkId;
            if ($e->statusCode === 409 && $conflictArtwork !== null) {
                try {
                    $error['meta']['artwork'] = $this->query->artwork($conflictArtwork, $context);
                } catch (WorkflowException) {
                    // Position inzwischen weg: ohne Akte antworten
                }
            }

            return new JsonResponse(['errors' => [$error]], $e->statusCode);
        } catch (UploadException $e) {
            $error = ['code' => $e->errorCode, 'detail' => ProbaTexts::get($e->textKey, $this->locale($context), $e->params)];
            if ($e->meta !== []) {
                $error['meta'] = $e->meta;
            }

            return new JsonResponse(['errors' => [$error]], $e->statusCode);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request, bool $required = true): array
    {
        if (trim($request->getContent()) === '') {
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

    /**
     * `versionId` ist Pflicht (W5), darf aber null sein, solange es keine Version gibt.
     *
     * @param array<string, mixed> $body
     */
    private static function versionId(array $body): ?string
    {
        if (!\array_key_exists('versionId', $body) || ($body['versionId'] !== null && !\is_string($body['versionId']))) {
            throw UploadException::invalid('versionId');
        }

        return $body['versionId'];
    }

    /**
     * `versionId` als Pflicht-Text (0.2/0.4: freigeben, übergeben, Korrekturabzug brauchen eine Version).
     *
     * @param array<string, mixed> $body
     */
    private static function requiredVersionId(array $body): string
    {
        if (!\is_string($body['versionId'] ?? null)) {
            throw UploadException::invalid('versionId');
        }

        return $body['versionId'];
    }

    /**
     * Optionale ID (32 Hex-Zeichen) oder null.
     *
     * @param array<string, mixed> $body
     */
    private static function optionalId(array $body, string $field): ?string
    {
        $value = $body[$field] ?? null;
        if ($value !== null && (!\is_string($value) || preg_match('/^[0-9a-f]{32}$/', $value) !== 1)) {
            throw UploadException::invalid($field);
        }

        return $value;
    }

    private function handoverArtworkId(string $handoverId, Context $context): ?string
    {
        if (preg_match('/^[0-9a-f]{32}$/', $handoverId) !== 1) {
            return null;
        }
        $handover = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->handoverRepository->search(new Criteria([$handoverId]), $c)->getEntities()->first());

        return $handover instanceof ProbaHandoverEntity ? $handover->getArtworkId() : null;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private static function blockKeys(array $body): array
    {
        $keys = $body['blockKeys'] ?? [];
        if (!\is_array($keys)) {
            throw UploadException::invalid('blockKeys');
        }
        foreach ($keys as $key) {
            if (!\is_string($key)) {
                throw UploadException::invalid('blockKeys');
            }
        }

        return array_values($keys);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function optionalString(array $body, string $field, int $max): ?string
    {
        $value = $body[$field] ?? null;
        if ($value !== null && !\is_string($value)) {
            throw UploadException::invalid($field);
        }

        return $value === null ? null : mb_substr($value, 0, $max);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function flag(array $body, string $field, bool $default): bool
    {
        $value = $body[$field] ?? $default;
        if (!\is_bool($value)) {
            throw UploadException::invalid($field);
        }

        return $value;
    }

    /** Sprache der Texte im Arbeitsplatz: die des angemeldeten Admin-Benutzers (Admin-Texte sind für ihn), sonst die des Kontexts */
    private function locale(Context $context): string
    {
        $source = $context->getSource();
        $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
        if ($userId !== null) {
            if (!isset($this->locales['user:' . $userId])) {
                $criteria = (new Criteria([$userId]))->addAssociation('locale');
                $user = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->userRepository->search($criteria, $c)->getEntities()->first());
                $this->locales['user:' . $userId] = $user?->getLocale()?->getCode() ?? '';
            }
            if ($this->locales['user:' . $userId] !== '') {
                return $this->locales['user:' . $userId];
            }
        }
        $languageId = $context->getLanguageId();
        if (!isset($this->locales[$languageId])) {
            $criteria = (new Criteria([$languageId]))->addAssociation('locale');
            $language = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->languageRepository->search($criteria, $c)->getEntities()->first());
            $this->locales[$languageId] = $language?->getLocale()?->getCode() ?? 'de-DE';
        }

        return $this->locales[$languageId];
    }

    private static function asciiFallback(string $fileName): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $fileName) ?? 'datei';

        return str_replace(['/', '\\', '%'], '_', $ascii);
    }
}
