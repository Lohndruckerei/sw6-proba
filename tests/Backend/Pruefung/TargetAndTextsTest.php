<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use PHPUnit\Framework\TestCase;

/**
 * Sollwerte aus der Mensura-Konfiguration, Gesamtergebnis, Texte in beiden Sprachen.
 */
final class TargetAndTextsTest extends TestCase
{
    public function testTargetFromConfiguration(): void
    {
        $t = TargetResolver::fromConfiguration([
            'materialId' => str_repeat('b', 32), 'format' => ['width' => 1000, 'height' => 700], 'motifs' => 2, 'perMotif' => 5,
            'options' => ['farbigkeit' => '4-4', 'schnitt' => 'kontur', 'datencheck' => 'offen'],
        ], null);
        self::assertSame([1000, 700, 2, 5, 10, 2, 'freeform', 'takeover'], [$t['widthMm'], $t['heightMm'], $t['motifs'], $t['perMotif'], $t['quantity'], $t['sides'], $t['cutType'], $t['checkOption']]);

        $cut = static fn (string $value): ?string => TargetResolver::fromConfiguration(['options' => ['schnitt' => $value]], 1)['cutType'];
        self::assertSame(['rectangular', 'freeform', 'trim', 'roll', null], [$cut('recht'), $cut('kontur'), $cut('durchschneiden'), $cut('auf-rolle'), $cut('unbekannt')]);
        $sides = static fn (string $value): int => TargetResolver::fromConfiguration(['options' => ['farbigkeit' => $value]], 1)['sides'];
        self::assertSame([1, 2, 1, 2, 1], [$sides('4-0'), $sides('4-4'), $sides('4-0w'), $sides('5-5-voll'), $sides('0-0')]);
        self::assertSame(7, TargetResolver::fromConfiguration(['motifs' => 1, 'perMotif' => 5], 7)['quantity'], 'Menge der Position gewinnt');
    }

    public function testWorstResult(): void
    {
        self::assertSame('skipped', CheckResult::worst([]));
        self::assertSame('ok', CheckResult::worst(['ok', 'skipped']));
        self::assertSame('not_checked', CheckResult::worst(['ok', 'not_checked']));
        self::assertSame('warning', CheckResult::worst(['not_checked', 'warning', 'ok']));
        self::assertSame('error', CheckResult::worst(['warning', 'error', 'ok']));
    }

    public function testEveryTextExistsInBothLanguages(): void
    {
        $texts = (new \ReflectionClass(ProbaTexts::class))->getConstant('TEXTS');
        self::assertSame([], array_values(array_diff(array_keys($texts['de']), array_keys($texts['en']))), 'fehlt auf Englisch');
        self::assertSame([], array_values(array_diff(array_keys($texts['en']), array_keys($texts['de']))), 'fehlt auf Deutsch');
        foreach ($texts['de'] as $key => $text) {
            preg_match_all('/%(\w+)%/', $text, $de);
            preg_match_all('/%(\w+)%/', $texts['en'][$key], $en);
            $deParams = array_unique($de[1]);
            $enParams = array_unique($en[1]);
            sort($deParams);
            sort($enParams);
            self::assertSame($deParams, $enParams, 'Platzhalter ' . $key);
        }
        self::assertSame('Format passt: 1000 × 700 mm.', ProbaTexts::get('format.size.ok', 'de-DE', ['w' => 1000, 'h' => 700]));
        self::assertSame('Format fits: 1000 × 700 mm.', ProbaTexts::get('format.size.ok', 'en-GB', ['w' => 1000, 'h' => 700]));
    }
}
