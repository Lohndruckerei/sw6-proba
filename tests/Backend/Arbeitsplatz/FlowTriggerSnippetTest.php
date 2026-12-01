<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Arbeitsplatz;

use PHPUnit\Framework\TestCase;

/**
 * Flow Builder: Shopware baut den Auslöserbaum aus den Teilen des Ereignisnamens (proba.artwork.approved →
 * proba › artwork › approved) und sucht je Teil das Admin-Snippet sw-flow.triggers.<teil>. Jeder Teil jedes
 * proba.*-Ereignisses braucht deshalb einen Text in de-DE und en-GB – außer Shopware liefert ihn selbst. Shopware 6.7
 * sucht in camelCase (sw-flow.triggers.exchangeRequested); hinterlegt sind beide Schreibweisen mit demselben Text.
 */
final class FlowTriggerSnippetTest extends TestCase
{
    /** Teile, für die Shopware selbst einen passenden Text hat (sw-flow/snippet): nicht überschreiben */
    private const CORE = ['reminded'];

    /** Teile, die andere Lohndruckerei-Plugins schon belegen: Proba nutzt denselben Text (die Schlüssel sind global) */
    private const SHARED = ['artwork' => ['de-DE' => 'Druckdaten', 'en-GB' => 'Artwork']];

    private const ADMIN = __DIR__ . '/../../../src/Resources/app/administration/src/snippet/';

    /**
     * @return list<string>
     */
    private static function eventNames(): array
    {
        $names = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../src/Core/Event'));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                preg_match_all("/'(proba\\.[a-z_]+(?:\\.[a-z_]+)+)'/", (string) file_get_contents($file->getPathname()), $m);
                array_push($names, ...$m[1]);
            }
        }

        return array_values(array_unique($names));
    }

    public function testEventsFound(): void
    {
        $names = self::eventNames();
        self::assertGreaterThanOrEqual(20, \count($names), 'Ereignisnamen in src/Core/Event gefunden');
        self::assertContains('proba.artwork.approved', $names);
        self::assertContains('proba.artwork.exchange_decided', $names);
    }

    public function testEveryPartHasATextInBothLanguages(): void
    {
        $parts = [];
        foreach (self::eventNames() as $name) {
            array_push($parts, ...explode('.', $name));
        }
        // Shopware 6.7 sucht im Auslöserbaum camelCase (exchangeRequested); beide Schreibweisen hinterlegen (wie LieferLotse)
        foreach ($parts as $part) {
            $parts[] = lcfirst(str_replace('_', '', ucwords($part, '_')));
        }
        $parts = array_values(array_unique($parts));
        self::assertContains('exchangeRequested', $parts);

        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents(self::ADMIN . $locale . '.json'), true, 32, \JSON_THROW_ON_ERROR);
            $triggers = $snippets['sw-flow']['triggers'] ?? [];
            foreach ($parts as $part) {
                if (\in_array($part, self::CORE, true)) {
                    self::assertArrayNotHasKey($part, $triggers, "{$locale}: „{$part}“ hat Shopware selbst – nicht überschreiben");
                    continue;
                }
                self::assertIsString($triggers[$part] ?? null, "$locale: sw-flow.triggers.$part fehlt");
                self::assertNotSame('', trim($triggers[$part]), "$locale: sw-flow.triggers.$part ist leer");
                $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $part));
                if ($snake !== $part) {
                    self::assertSame($triggers[$snake] ?? null, $triggers[$part], "{$locale}: {$part} und {$snake} mit demselben Text");
                }
                if (isset(self::SHARED[$part])) {
                    self::assertSame(self::SHARED[$part][$locale], $triggers[$part], "{$locale}: „{$part}“ wie in den anderen Plugins");
                }
            }
        }
    }

    public function testNoClashWithOpusParts(): void
    {
        // Diese Teile belegt Opus (opus.job.step.*); Proba setzt sie nicht, damit nichts überschrieben wird
        $opus = ['opus', 'job', 'step', 'created', 'started', 'finished', 'blocked', 'unblocked'];
        foreach (['de-DE', 'en-GB'] as $locale) {
            $triggers = json_decode((string) file_get_contents(self::ADMIN . $locale . '.json'), true, 32, \JSON_THROW_ON_ERROR)['sw-flow']['triggers'] ?? [];
            self::assertSame([], array_values(array_intersect($opus, array_keys($triggers))), "$locale: keine Opus-Schlüssel");
        }
    }
}
