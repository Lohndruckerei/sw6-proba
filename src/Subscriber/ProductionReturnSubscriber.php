<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Subscriber;

use Lohndruckerei\Proba\Service\Production\ProductionReturnRules;
use Lohndruckerei\Proba\Service\Production\ProductionReturnService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Zurück aus der Produktion (KONZEPT Q50, Opus 0.8): Proba hört lose auf den Namen `opus.step.rerouted` (ohne
 * Opus-Klassen) und liest `getValues()['opus']`. Nur `reroute.toDataCheck` = true geht Proba an. Fehler halten Opus nie auf.
 */
class ProductionReturnSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ProductionReturnService $service,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ProductionReturnRules::EVENT_NAME => 'onRerouted'];
    }

    public function onRerouted(object $event): void
    {
        try {
            if (!method_exists($event, 'getValues') || !method_exists($event, 'getContext')) {
                return;
            }
            $values = $event->getValues();
            $context = $event->getContext();
            $opus = \is_array($values['opus'] ?? null) ? $values['opus'] : (\is_array($values) ? $values : []);
            $parsed = ProductionReturnRules::parse($opus);
            if ($parsed === null || !$context instanceof Context) {
                return;
            }
            $this->service->handle($parsed, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Proba: Rückmeldung aus der Produktion nicht auswertbar', ['exception' => $e->getMessage()]);
        }
    }
}
