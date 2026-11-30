<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Message;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Täglich: nicht bestellte Uploads nach Ablauf löschen (KONZEPT 3.1).
 */
class UploadCleanupTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'proba.upload_cleanup';
    }

    public static function getDefaultInterval(): int
    {
        return 86400;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
