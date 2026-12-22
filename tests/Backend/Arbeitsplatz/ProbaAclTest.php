<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Arbeitsplatz;

use Lohndruckerei\Proba\Controller\Admin\ProbaAcl;
use PHPUnit\Framework\TestCase;

/**
 * Rechte der Rollenvorschläge (ProbaAcl, Migration1795550000ProbaRole) und der Administration (acl/index.js) dürfen
 * nicht auseinanderlaufen: Eine angelegte Rolle soll genau so aussehen, als hätte ein Admin sie gespeichert.
 */
final class ProbaAclTest extends TestCase
{
    private const ACL_JS = __DIR__ . '/../../../src/Resources/app/administration/src/module/ld-proba/acl/index.js';

    /**
     * Entity-Rechte je Schlüssel aus acl/index.js (READ-Liste für viewer, privileges-Listen für editor/release/admin).
     *
     * @return array<string, list<string>>
     */
    private static function fromAdministration(): array
    {
        $js = (string) file_get_contents(self::ACL_JS);
        $list = static function (string $source): array {
            preg_match_all("/'([a-z_]+:[a-z]+)'/", $source, $m);

            return $m[1];
        };
        $result = [];
        self::assertSame(1, preg_match('/const READ = \[(.*?)\];/s', $js, $read), 'READ-Liste in acl/index.js');
        $result[ProbaAcl::VIEWER] = $list($read[1]);
        foreach (['editor' => ProbaAcl::EDITOR, 'release' => ProbaAcl::RELEASE, 'setup_view' => ProbaAcl::SETUP_VIEW, 'admin' => ProbaAcl::ADMIN] as $role => $key) {
            self::assertSame(1, preg_match('/\b' . $role . ':\s*\{\s*privileges:\s*\[(.*?)\]/s', $js, $m), "Rolle {$role} in acl/index.js");
            $result[$key] = $list($m[1]);
        }

        return $result;
    }

    public function testPrivilegesMatchAdministration(): void
    {
        $admin = self::fromAdministration();
        foreach (ProbaAcl::PRIVILEGES as $key => $privileges) {
            $expected = $admin[$key] ?? [];
            sort($expected);
            $actual = $privileges;
            sort($actual);
            self::assertSame($expected, $actual, "Entity-Rechte von {$key} wie in acl/index.js");
        }
        self::assertSame(array_keys($admin), array_keys(ProbaAcl::PRIVILEGES), 'dieselben Schlüssel');
    }

    public function testRoleDataCheckRole(): void
    {
        self::assertArrayHasKey('Proba – Datenprüfung', ProbaAcl::ROLES);
        [$description, $keys] = ProbaAcl::ROLES['Proba – Datenprüfung'];
        self::assertNotSame('', trim($description));
        self::assertSame([ProbaAcl::VIEWER, ProbaAcl::EDITOR, ProbaAcl::RELEASE], $keys, 'viewer + editor + release (KONZEPT 3.6), ohne admin');

        $privileges = ProbaAcl::expand($keys);
        foreach ($keys as $key) {
            self::assertContains($key, $privileges, 'Schlüssel selbst in der Rolle (Shopware prüft ld_proba.* über isAllowed)');
        }
        self::assertContains('ld_proba_handover:create', $privileges);
        self::assertNotContains('ld_proba_message_block:delete', $privileges, 'Textbausteine pflegen nur mit ld_proba.admin');
        self::assertSame($privileges, array_values(array_unique($privileges)), 'keine Doppelten');
    }
}
