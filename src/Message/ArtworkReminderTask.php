<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Message;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Stündlich: fällige Erinnerungen bei fehlenden Druckdaten senden (an Werktagen ab 8 Uhr, einmal am Tag je Position).
 */
class ArtworkReminderTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'proba.artwork_reminder';
    }

    public static function getDefaultInterval(): int
    {
        return 3600;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
