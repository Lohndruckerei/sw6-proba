<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Message;

use Lohndruckerei\Proba\Service\Preflight\DeepCheckService;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: DeepCheckMessage::class)]
final class DeepCheckMessageHandler
{
    public function __construct(private readonly DeepCheckService $deepCheck)
    {
    }

    public function __invoke(DeepCheckMessage $message): void
    {
        $this->deepCheck->run($message->fileId, Context::createCLIContext());
    }
}
