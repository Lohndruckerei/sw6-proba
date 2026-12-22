<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Arbeitsplatz;

use Lohndruckerei\Proba\Controller\Admin\ProbaAcl;
use Lohndruckerei\Proba\Service\Rights\SetupViewPrivileges;
use PHPUnit\Framework\TestCase;

/** Ordo vergibt an Arbeitsplatz-Rollen nur den Schlüssel; Proba ergänzt die Leserechte dahinter (Ordo-Vertrag 1.50.1). */
final class SetupViewPrivilegesTest extends TestCase
{
    public function testKeyAloneGetsReadPrivileges(): void
    {
        self::assertSame(
            ProbaAcl::PRIVILEGES[ProbaAcl::SETUP_VIEW],
            SetupViewPrivileges::missing([ProbaAcl::VIEWER, ProbaAcl::SETUP_VIEW]),
        );
    }

    public function testOldAdminRoleGetsKeyAndReadPrivileges(): void
    {
        self::assertSame(
            ProbaAcl::expand([ProbaAcl::SETUP_VIEW]),
            SetupViewPrivileges::missing([ProbaAcl::ADMIN, 'ld_proba_check_profile:create']),
        );
    }

    public function testNothingWithoutKeyOrWhenComplete(): void
    {
        self::assertSame([], SetupViewPrivileges::missing([ProbaAcl::VIEWER, 'order:read']));
        self::assertSame([], SetupViewPrivileges::missing(ProbaAcl::expand([ProbaAcl::SETUP_VIEW])));
    }

    public function testOnlyReadPrivileges(): void
    {
        foreach (ProbaAcl::PRIVILEGES[ProbaAcl::SETUP_VIEW] as $privilege) {
            self::assertStringEndsWith(':read', $privilege);
        }
    }
}
