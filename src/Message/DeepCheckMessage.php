<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Message;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * Tiefenprüfung einer Version (KONZEPT T1); läuft über die Warteschlange `async`, nicht im Checkout.
 */
final class DeepCheckMessage implements AsyncMessageInterface
{
    public function __construct(public readonly string $fileId)
    {
    }
}
