<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Arbeitsplatz;

use PHPUnit\Framework\TestCase;

/**
 * Tempo der Administration: Der Einstieg (main.js) wird auf jeder Admin-Seite geladen. Snippets liefert Shopware über
 * GET /api/_admin/snippets, Stile kommen erst mit den Proba-Seiten. Beides darf nicht wieder in den Einstieg rutschen.
 */
final class AdminEntryTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src/Resources/app/administration/src/';

    public function testEntryImportsNoSnippets(): void
    {
        $main = (string) file_get_contents(self::SRC . 'main.js');
        self::assertDoesNotMatchRegularExpression("/^import[^;]*snippet\\/[a-z]{2}-[A-Z]{2}\\.json/m", $main);
        self::assertStringNotContainsString('Locale.extend', $main);
    }

    public function testStylesComeWithThePages(): void
    {
        $module = (string) file_get_contents(self::SRC . 'module/ld-proba/index.js');
        self::assertDoesNotMatchRegularExpression("/^import '\\.\\/proba\\.scss'/m", $module);
        foreach (glob(self::SRC . 'module/ld-proba/page/*/index.js') ?: [] as $page) {
            self::assertStringContainsString("import '../../proba.scss';", (string) file_get_contents($page), basename(\dirname($page)));
        }
    }
}
