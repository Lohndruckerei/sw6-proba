<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\QuickCheck\PrintSpec;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use PHPUnit\Framework\TestCase;

/**
 * Druckangaben aus Mensura (m25-1 a, Store-API 0.9 (4)): `ldMensura.print` bzw. `detail.print`, je Feld Rückfall auf die
 * Farbigkeit, `white: none` getrennt von null, Regel `white.missing`.
 */
final class PrintSpecTest extends TestCase
{
    public function testNormalizeKeepsNoneApartFromUnknown(): void
    {
        self::assertNull(PrintSpec::normalize(null));
        self::assertSame(['sides' => 2, 'white' => 'none', 'whiteOrder' => null], PrintSpec::normalize(['sides' => 2, 'white' => 'none']));
        self::assertSame(['sides' => null, 'white' => null, 'whiteOrder' => null], PrintSpec::normalize(['sides' => 3, 'white' => 'irgendwas', 'whiteOrder' => 'x']));
        self::assertSame(['sides' => 1, 'white' => 'partial', 'whiteOrder' => 'under'], PrintSpec::normalize(['sides' => '1', 'white' => 'partial', 'whiteOrder' => 'under']));
    }

    public function testSidesFromPrintElseFallbackColorOption(): void
    {
        $config = ['format' => ['width' => 1000, 'height' => 700], 'options' => ['farbigkeit' => '4-4']];
        self::assertSame(2, TargetResolver::fromConfiguration($config, 1)['sides'], 'ohne print: Farbigkeit 4-4');
        self::assertNull(TargetResolver::fromConfiguration($config, 1)['print']);
        self::assertSame(1, TargetResolver::fromConfiguration($config, 1, null, ['sides' => 1])['sides'], 'print geht vor');
        self::assertSame(2, TargetResolver::fromConfiguration($config, 1, null, ['sides' => null, 'white' => 'full'])['sides'], 'sides null: Rückfall');
        self::assertSame(['sides' => null, 'white' => 'full', 'whiteOrder' => null], TargetResolver::fromConfiguration($config, 1, null, ['white' => 'full'])['print']);
        self::assertSame(1, TargetResolver::fromConfiguration(['options' => ['farbigkeit' => '4-0']], 1, null, ['sides' => 'x'])['sides']);

        $target = TargetResolver::fromConfigurationTarget(['productId' => 'p', 'configuration' => $config, 'print' => ['sides' => 1, 'white' => 'partial', 'whiteOrder' => 'under']]);
        self::assertSame([1, 'partial'], [$target['sides'], $target['print']['white']], 'Konfigurator: detail.print → target.print');
        self::assertSame(['sides' => 2], array_intersect_key(TargetResolver::printOf(['print' => ['sides' => 2]]), ['sides' => 1]));
        self::assertNull(TargetResolver::printOf(['holes' => []]));
    }

    public function testWhiteMissingOnlyForPartialWithoutWhiteSpot(): void
    {
        $t = static fn (string $key, array $p = []): string => $key;
        $partial = ['print' => ['sides' => 1, 'white' => 'partial', 'whiteOrder' => 'under']];

        $result = PrintSpec::whiteResult($partial, ['CutContour'], [], $t);
        self::assertSame(['white.missing', CheckResult::ERROR], [$result['key'], $result['status']]);
        self::assertNull(PrintSpec::whiteResult($partial, ['Spot White'], [], $t));
        self::assertNull(PrintSpec::whiteResult($partial, ['WEISS_Unterdruck'], [], $t));
        self::assertNull(PrintSpec::whiteResult($partial, ['Weiß'], [], $t));
        self::assertNull(PrintSpec::whiteResult(['print' => ['white' => 'full']], [], [], $t), 'vollflächig braucht keine Volltonfarbe');
        self::assertNull(PrintSpec::whiteResult(['print' => ['white' => 'none']], [], [], $t));
        self::assertNull(PrintSpec::whiteResult(['print' => null], [], [], $t), 'unbekannt: keine Regel');
        self::assertNull(PrintSpec::whiteResult($partial, ['Opaque'], ['white.missing' => ['names' => ['opaque']]], $t), 'Namensliste im Prüfprofil');
        self::assertNull(PrintSpec::whiteResult($partial, [], ['white.missing' => ['active' => false]], $t), 'Regel im Profil aus');
    }
}
