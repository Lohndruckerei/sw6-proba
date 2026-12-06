<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Arbeitsplatz;

use PHPUnit\Framework\TestCase;

/**
 * Protokoll in der Akte: Jede Aktion, die Proba ins Protokoll schreibt, braucht einen Text
 * ld-proba.file.logAction.<aktion mit _> in de-DE und en-GB, sonst zeigt der Arbeitsplatz den technischen Schlüssel.
 * `status` hat eine eigene Darstellung (logStatus).
 */
final class LogActionSnippetTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../../src/Resources/app/administration/src/snippet/';

    /**
     * @return list<string>
     */
    private static function actions(): array
    {
        $actions = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../src/Service'));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            preg_match_all("/'action' => '([a-z_]+(?:\\.[a-z_]+)*)'/", $code, $a);
            preg_match_all("/->log\\(\\\$[a-zA-Z]+, '([a-z_]+(?:\\.[a-z_]+)*)'/", $code, $b);
            preg_match_all("/->customer\\(\\\$[a-zA-Z]+, [^;]*?'((?:upload|cart)\\.[a-z_]+)'/s", $code, $c);
            array_push($actions, ...$a[1], ...$b[1], ...$c[1]);
        }

        return array_values(array_diff(array_unique($actions), ['status']));
    }

    public function testActionsFound(): void
    {
        $actions = self::actions();
        self::assertContains('artwork.created', $actions);
        self::assertContains('approval.requested', $actions);
        self::assertContains('upload.checked', $actions);
    }

    public function testEveryActionHasATextInBothLanguages(): void
    {
        foreach (['de-DE', 'en-GB'] as $locale) {
            $texts = json_decode((string) file_get_contents(self::ADMIN . $locale . '.json'), true)['ld-proba']['file']['logAction'];
            foreach (self::actions() as $action) {
                $key = str_replace('.', '_', $action);
                self::assertArrayHasKey($key, $texts, $locale . ': ' . $action);
                self::assertNotSame('', trim((string) $texts[$key]), $locale . ': ' . $action);
            }
        }
    }
}
