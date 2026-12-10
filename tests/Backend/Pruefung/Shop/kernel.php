<?php

declare(strict_types=1);

/*
 * Hilfe für die Shop-Tests: ruft Proba-Dienste über den Shopware-Kernel auf (wie es später die Admin-Controller tun).
 * Aufruf im Container: php kernel.php '<json>'  mit {"action": "...", ...}; Ausgabe: JSON.
 * Nur für die lokale Testumgebung, nie im Plugin geladen.
 */

use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Lohndruckerei\Proba\Service\Upload\UploadService;
use Lohndruckerei\Proba\Service\Handover\HandoverService;
use Lohndruckerei\Proba\Service\Workflow\ApprovalService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkQueryService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkReminderService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkVersionService;
use Lohndruckerei\Proba\Service\Workflow\ArtworkWorkflowService;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Symfony\Component\Dotenv\Dotenv;

$root = '/var/www/html';
$classLoader = require $root . '/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv($root . '/.env');
$kernel = KernelFactory::create('prod', false, $classLoader, new DbalKernelPluginLoader($classLoader, null, \Shopware\Core\Kernel::getConnection()));
$kernel->boot();
$c = $kernel->getContainer();
$cmd = json_decode($argv[1] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
$sys = Context::createDefaultContext();
$user = $c->get('user.repository')->search((new Criteria())->addFilter(new EqualsFilter('username', 'admin')), $sys)->first();
$editor = new Context(new AdminApiSource($user->getId()));                 // ohne Admin-Rechte: Dienste müssen selbst gehen
$adminSource = new AdminApiSource($user->getId());
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);
$events = [];
foreach (['rejected', 'question', 'superseded', 'received', 'approved', 'reminded', 'reminders_exhausted', 'status_changed', 'approval_requested', 'approval_declined',
    'released', 'handover_sent', 'handover_failed', 'handover_downloaded', 'approval_reminded', 'approval_reminders_exhausted', 'approval_expired', 'exchange_requested', 'exchange_decided', 'reused'] as $name) {
    $c->get('event_dispatcher')->addListener('proba.artwork.' . $name, static function ($e) use (&$events, $name): void {
        $v = $e->getValues()['artwork'];
        $events[] = ['name' => $name, 'orderId' => $e->getOrderId(), 'status' => $v['status'] ?? null, 'versionNumber' => $v['versionNumber'] ?? null,
            'previousStatus' => $v['previousStatus'] ?? null, 'actor' => $v['actor'] ?? null, 'artworkId' => $v['id'] ?? null,
            'reminderNumber' => $v['reminderNumber'] ?? null, 'uploadUrl' => $v['uploadUrl'] ?? null, 'approvalUrl' => $v['approvalUrl'] ?? null,
            'target' => $v['target'] ?? null, 'handoverId' => $v['handoverId'] ?? null, 'downloadUrl' => $v['downloadUrl'] ?? null, 'files' => $v['files'] ?? null,
            'reason' => $v['reason'] ?? null, 'reuse' => $v['reuse'] ?? null, 'fileName' => $v['fileName'] ?? null, 'baseNumber' => $v['baseNumber'] ?? null, 'internalName' => $v['internalName'] ?? null, 'fileMode' => $v['fileMode'] ?? null, 'automatic' => $v['automatic'] ?? null, 'decision' => $v['decision'] ?? null, 'versionId' => $v['versionId'] ?? null, 'recipients' => array_keys($e->getMailStruct()->getRecipients())];
    });
}
$artworks = static function (string $orderId) use ($c, $sys): array {
    $list = [];
    foreach ($c->get('ld_proba_artwork.repository')->search((new Criteria())->addFilter(new EqualsFilter('orderId', $orderId))->addAssociation('orderLineItem'), $sys) as $a) {
        $list[] = ['id' => $a->getId(), 'status' => $a->getStatus(), 'versionId' => $a->getCurrentFileId(), 'lineItem' => $a->getOrderLineItem()?->getIdentifier(), 'lineItemId' => $a->getOrderLineItemId()];
    }

    return $list;
};
$wf = $c->get(ArtworkWorkflowService::class);
$out = null;
try {
    $out = match ($cmd['action']) {
        'artworks' => $artworks($cmd['orderId']),
        'reject' => $wf->reject($cmd['artworkId'], $cmd['versionId'], $cmd['blockKeys'] ?? [], $cmd['text'] ?? null, $cmd['notify'] ?? true, 14, $editor),
        'question' => $wf->question($cmd['artworkId'], $cmd['versionId'], [], $cmd['text'], true, $editor),
        'resume' => $wf->resume($cmd['artworkId'], $cmd['versionId'], $cmd['note'] ?? null, $editor),
        'note' => $wf->note($cmd['artworkId'], $cmd['text'], $editor),
        'checkItem' => (function () use ($wf, $cmd, $editor) {
            $r = $wf->checkItem($cmd['artworkId'], $cmd['itemId'], $cmd['versionId'], $cmd['done'], $cmd['note'] ?? null, $editor);

            return ['done' => $r['item']->getDone(), 'checklist' => $r['checklist']];
        })(),
        'staffUpload' => (function () use ($c, $cmd, $editor) {
            $uploads = $c->get(UploadService::class);
            $data = base64_decode($cmd['data']);
            $s = $uploads->startStaff(['fileName' => $cmd['fileName'], 'size' => \strlen($data)], $editor);
            $fh = fopen('php://memory', 'w+b');
            fwrite($fh, $data);
            rewind($fh);
            $uploads->chunkStaff($s['uploadId'], 0, $fh, $editor);

            return $c->get(ArtworkVersionService::class)->completeStaffUpload($s['uploadId'], $cmd['artworkId'], $cmd['versionId'], $cmd['reason'], $cmd['note'] ?? null, $cmd['keepManual'] ?? true, $editor);
        })(),
        'counts' => $c->get(ArtworkQueryService::class)->counts($admin),
        'list' => $c->get(ArtworkQueryService::class)->list($cmd['area'], $cmd['request'] ?? [], $admin),
        'artwork' => $c->get(ArtworkQueryService::class)->artwork($cmd['artworkId'], ($cmd['asViewer'] ?? false) ? $editor : $admin),
        'messageBlocks' => $c->get(ArtworkQueryService::class)->messageBlocks($admin),
        'reminderRun' => $c->get(ArtworkReminderService::class)->run($sys, new DateTimeImmutable($cmd['at'], new DateTimeZone('Europe/Berlin'))),
        'reminderRestart' => $c->get(ArtworkReminderService::class)->restart($cmd['artworkId'], 'Test', $editor),
        'approve' => $wf->approve($cmd['artworkId'], $cmd['versionId'], $cmd['note'] ?? null, $editor),
        'target' => $c->get(HandoverService::class)->target($cmd['artworkId'], $sys),
        'destination' => $c->get(HandoverService::class)->destination($cmd['artworkId'], $sys),
        'release' => $c->get(HandoverService::class)->release($cmd['artworkId'], $cmd['versionId'], $cmd['supplierId'] ?? null, $cmd['interfaceId'] ?? null, $cmd['note'] ?? null, $editor),
        'resend' => $c->get(HandoverService::class)->resend($cmd['handoverId'], $cmd['interfaceId'] ?? null, $cmd['extendLinkDays'] ?? null, $editor),
        'handovers' => $c->get(HandoverService::class)->forArtwork($cmd['artworkId'], $sys),
        'releasedFiles' => $c->get(\Lohndruckerei\Proba\Service\ArtworkFileProvider::class)->releasedFiles($cmd['lineItemId']),
        'jobSheetData' => $c->get(\Lohndruckerei\Proba\Service\Handover\JobSheet\JobSheetRenderer::class)->preview($cmd['orderId'], $cmd['handoverId'], $sys),
        'exchangeInfo' => $c->get(HandoverService::class)->exchangeInfo($cmd['artworkId'], $cmd['lineItemId'], $sys),
        'exchangeDecide' => $c->get(ArtworkVersionService::class)->decideExchange($cmd['artworkId'], $cmd['versionId'], $cmd['decision'], $cmd['note'] ?? null, $cmd['text'] ?? null, $editor),
        'approvalReminderRun' => $c->get(\Lohndruckerei\Proba\Service\Workflow\ApprovalReminderService::class)->run($sys, new DateTimeImmutable($cmd['at'], new DateTimeZone('Europe/Berlin'))),
        'approvalReminderRestart' => $c->get(\Lohndruckerei\Proba\Service\Workflow\ApprovalReminderService::class)->restart($cmd['artworkId'], 'Test', $editor),
        'approvalRequest' => $c->get(ApprovalService::class)->request($cmd['artworkId'], $cmd['versionId'], $cmd['text'] ?? null, $editor),
        'deepCheck' => $c->get(DeepCheckService::class)->run($cmd['fileId'], $sys, $cmd['force'] ?? false),
        // nur die Regel color.total_ink auf einer Test-Datei (PRUEFREGELN 3.1), Prüfprofil-Regeln aus dem Aufruf
        'inkCheck' => (function () use ($cmd) {
            $path = (string) tempnam(sys_get_temp_dir(), 'ld-proba-ink-test-');
            file_put_contents($path, base64_decode($cmd['data']));
            $runner = new \Lohndruckerei\Proba\Service\Preflight\ProcessRunner();
            $engine = new \Lohndruckerei\Proba\Service\Preflight\OpenToolsEngine(new \Lohndruckerei\Proba\Service\Preflight\ToolLocator($runner), $runner,
                [new \Lohndruckerei\Proba\Service\Preflight\Rule\TotalInkRule()]);
            try {
                return $engine->check(new \Lohndruckerei\Proba\Service\Preflight\PreflightRequest($path, 'pdf', 'check', ['rules' => $cmd['rules'] ?? []],
                    ['pageList' => [['widthMm' => 210, 'heightMm' => 297]]]))->toArray();
            } finally {
                @unlink($path);
            }
        })(),
        'fileReport' => (function () use ($c, $cmd, $sys) {
            $file = $c->get('ld_proba_artwork_file.repository')->search((new Criteria([$cmd['fileId']]))->addAssociation('checkItems'), $sys)->first();
            $items = [];
            foreach ($file?->getCheckItems() ?? [] as $i) {
                $items[$i->getRuleKey()] = ['result' => $i->getResult(), 'origin' => $i->getOrigin(), 'done' => $i->getDone()];
            }

            return ['report' => $file?->getReport(), 'items' => $items];
        })(),
        // Lieferantenbestellung über den echten LieferLotse-Builder (SupplierOrderBuiltEvent wie bei der Vorschau);
        // send: nur das Ereignis lieferlotse.supplier_order.sent, ohne Transport an den Lieferanten
        'supplierOrder' => (function () use ($c, $cmd, $sys) {
            $command = $c->get('console.command_loader')->get('lieferlotse:order:preview');
            if ($command instanceof \Symfony\Component\Console\Command\LazyCommand) {
                $command = $command->getCommand();
            }
            $builder = (new ReflectionProperty($command, 'builder'))->getValue($command);
            $order = $builder->loadOrder($cmd['orderId'], $sys);
            $supplierOrder = $builder->build($order, $cmd['supplierId'], $sys, $cmd['lineItemIds']);
            $data = $supplierOrder->toTemplateData();
            if ($cmd['send'] ?? false) {
                $event = new \Lohndruckerei\LieferLotse\Event\Flow\SupplierOrderSentEvent($order, $supplierOrder->getSupplier(), $data, $sys);
                $c->get('event_dispatcher')->dispatch($event, $event->getName());
            }

            return ['number' => $data['number'], 'notes' => $data['notes'], 'artworkFiles' => $data['artworkFiles'],
                'items' => array_column($data['items'], 'orderLineItemId')];
        })(),
        // Partnerportal (INTEGRATION.md 3.1): CustomerApprovalService mit customerIds wie vom Portal, Kontext des Verkaufskanals
        'portal' => (function () use ($c, $cmd, $sys) {
            $service = $c->get(\Lohndruckerei\Proba\Service\Account\CustomerApprovalService::class);
            $channelId = $c->get('Doctrine\DBAL\Connection')->fetchOne('SELECT LOWER(HEX(sales_channel_id)) FROM `order` WHERE id = UNHEX(:id) LIMIT 1', ['id' => $cmd['orderId']]);
            // SalesChannelContextService ist im prod-Container nicht öffentlich, die Fabrik schon
            $sc = $c->get(\Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory::class)
                ->create(\Shopware\Core\Framework\Uuid\Uuid::randomHex(), (string) $channelId, isset($cmd['contextCustomerId']) ? [\Shopware\Core\System\SalesChannel\Context\SalesChannelContextService::CUSTOMER_ID => $cmd['contextCustomerId']] : []);
            $ids = $cmd['customerIds'] ?? [];
            try {
                return match ($cmd['call']) {
                    'list' => $service->list($ids, $cmd['filter'] ?? [], $sys),
                    'view' => $service->viewById($cmd['approvalId'], $ids, $sc, $cmd['fileBase'] ?? null),
                    'file' => (function () use ($service, $cmd, $ids, $sc) {
                        $f = $service->fileById($cmd['approvalId'], $ids, $sc);
                        $head = fread($f['stream'], 5);
                        fclose($f['stream']);

                        return ['head' => $head, 'fileName' => $f['fileName'], 'mimeType' => $f['mimeType'], 'size' => $f['size']];
                    })(),
                    'decide' => $service->decideById($cmd['approvalId'], $ids, $cmd['body'], $sc, '127.0.0.1', $cmd['fileBase'] ?? null),
                };
            } catch (\Lohndruckerei\Proba\Service\Upload\UploadException $e) {
                return ['error' => $e->errorCode, 'status' => $e->statusCode, 'meta' => array_keys($e->meta)];
            }
        })(),
        // Nachbestellung aus dem Partnerportal (Q49): Ereignis nach dem Namen, ohne Partnerportal-Klassen
        'reorderPlaced' => (function () use ($c, $cmd, $sys) {
            $event = new class($cmd['payload'], $sys) {
                public function __construct(private readonly array $payload, private readonly Context $context)
                {
                }

                public function getPayload(): array
                {
                    return $this->payload;
                }

                public function getContext(): Context
                {
                    return $this->context;
                }
            };
            $c->get('event_dispatcher')->dispatch($event, 'ld_partnerportal.reorder.placed');

            return true;
        })(),
        'opusRerouted' => (function () use ($c, $cmd, $sys) {
            // Opus 0.8 (Q50): Ereignis wie OpusStepEvent, Proba liest nur getValues()['opus'] und getContext()
            $event = new class($cmd['values'], $sys) {
                public function __construct(private readonly array $values, private readonly Context $context)
                {
                }

                public function getValues(): array
                {
                    return ['opus' => $this->values];
                }

                public function getContext(): Context
                {
                    return $this->context;
                }
            };
            $c->get('event_dispatcher')->dispatch($event, 'opus.step.rerouted');

            return true;
        })(),
        // Zahlungstor (Q51, Ordo 1.1 5.3): Ereignis wie Ordo, Proba liest nur getValues()['payment'] und getContext()
        'paymentEvent' => (function () use ($c, $cmd, $sys) {
            $event = new class($cmd['values'], $sys) {
                public function __construct(private readonly array $values, private readonly Context $context)
                {
                }

                public function getValues(): array
                {
                    return ['payment' => $this->values];
                }

                public function getContext(): Context
                {
                    return $this->context;
                }
            };
            $c->get('event_dispatcher')->dispatch($event, $cmd['name']);

            return true;
        })(),
        // Lesedienst ordo.payment_clearance: ohne echten Ordo-Dienst ein Ersatz im Container (antwortet bzw. wirft)
        'paymentClearance' => (function () use ($c, $cmd) {
            $real = $c->has('ordo.payment_clearance');
            if (!$real && \array_key_exists('fake', $cmd)) {
                $c->set('ordo.payment_clearance', new class($cmd['fake']) {
                    public function __construct(private readonly mixed $answer)
                    {
                    }

                    public function forOrder(string $orderId): array
                    {
                        if ($this->answer === 'throw') {
                            throw new RuntimeException('Ordo nicht erreichbar (Test)');
                        }

                        return $this->answer;
                    }
                });
            }

            return ['realService' => $real, 'clearance' => $c->get(\Lohndruckerei\Proba\Service\Payment\PaymentHoldService::class)->clearance($cmd['orderId'])];
        })(),
        'getConfig' => $c->get(\Shopware\Core\System\SystemConfig\SystemConfigService::class)->get($cmd['key']),
        'setConfig' => $c->get(\Shopware\Core\System\SystemConfig\SystemConfigService::class)->set($cmd['key'], $cmd['value']),
        default => throw new InvalidArgumentException('unbekannte Aktion ' . $cmd['action']),
    };
    echo json_encode(['ok' => true, 'result' => $out, 'events' => $events], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), "\n";
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => (new ReflectionClass($e))->getShortName(), 'code' => $e->errorCode ?? null, 'status' => $e->statusCode ?? null, 'message' => $e->getMessage(), 'events' => $events], \JSON_UNESCAPED_UNICODE), "\n";
}
