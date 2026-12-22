<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Service\Rights\SetupViewPrivileges;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Ordo-Vertrag 1.50.1 (5.29.2 Punkt 6): Rollen, die `ld_proba.setup_view` bzw. `ld_proba.admin` schon ohne die Leserechte
 * dahinter haben, bekommen sie einmal nachgetragen. Neue Fälle deckt SetupViewPrivilegeSubscriber ab.
 */
class Migration1795550900ProbaSetupViewPrivileges extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795550900;
    }

    public function update(Connection $connection): void
    {
        SetupViewPrivileges::complete($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
