<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfAnalyzer;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;
use Lohndruckerei\Proba\Service\QuickCheck\ContourNames;

/**
 * `spot.unexpected`: Volltonfarben, die vermutlich nicht gedruckt werden sollen. Erwartet sind die Schneidkontur
 * (Konturnamen aus dem Prüfprofil und die vom Kunden gewählte Farbe), Weiß und Lack. Alle anderen sind ein Hinweis
 * für den Mitarbeiter (z. B. Pantone-Farbe, die in CMYK umgewandelt werden muss).
 */
final class SpotUnexpectedRule implements DeepRuleInterface
{
    public const KEY = 'spot.unexpected';

    /** Weiß und Lack (Schreibweisen ohne Groß-/Kleinschreibung und Leerzeichen) */
    public const EXPECTED = [
        'white', 'weiss', 'weiß', 'whiteink', 'weissdruck', 'weißdruck', 'spotwhite', 'w',
        'lack', 'varnish', 'spotvarnish', 'uvlack', 'gloss', 'spotuv', 'drucklack',
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function check(PreflightContext $context): ?array
    {
        $spots = $context->request->analysis['spotColors'] ?? null;
        if (!\is_array($spots)) {
            try {
                $spots = (new PdfAnalyzer())->analyze($context->request->path)['spotColors'];
            } catch (\Throwable) {
                return PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text('deep.not_readable'));
            }
        }

        $contour = $context->request->profile['contourNames'] ?? ContourNames::DEFAULT;
        $expected = array_map(PreflightContext::normalize(...), [...(array) $contour, ...self::EXPECTED]);
        if ($context->request->cutContourColor !== null) {
            $expected[] = PreflightContext::normalize($context->request->cutContourColor);
        }

        $unexpected = [];
        foreach ($spots as $spot) {
            $name = \is_array($spot) ? (string) ($spot['name'] ?? '') : (string) $spot;
            if ($name === '' || \in_array(PreflightContext::normalize($name), $expected, true)) {
                continue;
            }
            $unexpected[] = ['name' => $name, 'pages' => \is_array($spot) ? array_values((array) ($spot['pages'] ?? [])) : []];
        }

        if ($unexpected === []) {
            return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.spot.ok'), ['spotColors' => \count($spots)]);
        }

        return PreflightReport::result(
            self::KEY,
            CheckResult::WARNING,
            $context->text('deep.spot.unexpected', ['colors' => implode(', ', array_column(\array_slice($unexpected, 0, 5), 'name'))]),
            ['colors' => \array_slice($unexpected, 0, 50)],
        );
    }
}
