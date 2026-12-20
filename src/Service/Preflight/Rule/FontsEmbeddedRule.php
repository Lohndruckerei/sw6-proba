<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfDocument;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;

/**
 * `fonts.embedded`: jede benutzte Schrift ist eingebettet (FontFile/FontFile2/FontFile3 im FontDescriptor; bei
 * Type0 im Nachfolger, Type3 besteht aus Zeichenbefehlen). Ohne Schriften: Text in Pfaden, also in Ordnung.
 */
final class FontsEmbeddedRule implements DeepRuleInterface
{
    public const KEY = 'fonts.embedded';

    public function key(): string
    {
        return self::KEY;
    }

    public function check(PreflightContext $context): ?array
    {
        $doc = $context->pdf();
        if ($doc === null) {
            return PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text('deep.not_readable'));
        }

        $fonts = [];   // Name → eingebettet
        $missingPages = [];
        $context->eachResources(function (array $resources, int $page, string $content) use ($doc, &$fonts, &$missingPages): void {
            // PT-7: nur Schriften, die im Inhalt wirklich gesetzt werden (`/F1 12 Tf`), nicht jede deklarierte
            $used = [];
            if (preg_match_all('~/([^\s/\[\]()<>{}%]+)\s+[-+]?[\d.]+\s+Tf\b~', $content, $m) > 0) {
                $used = array_flip($m[1]);
            }
            foreach ($doc->dict($resources['Font'] ?? null) ?? [] as $key => $font) {
                if (!isset($used[(string) $key])) {
                    continue;
                }
                $font = $doc->dict($font);
                if ($font === null) {
                    continue;
                }
                $name = self::baseName($doc->name($font['BaseFont'] ?? null) ?? $doc->name($font['Name'] ?? null) ?? '?');
                $embedded = $this->embedded($font, $doc);
                $fonts[$name] = ($fonts[$name] ?? false) || $embedded;
                if (!$embedded) {
                    $missingPages[$name][$page] = true;
                }
            }
        });

        if ($fonts === []) {
            return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.fonts.none'), ['fonts' => 0]);
        }
        $missing = array_keys(array_filter($fonts, static fn (bool $e): bool => !$e));
        if ($missing === []) {
            return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.fonts.ok', ['count' => \count($fonts)]), ['fonts' => \count($fonts)]);
        }
        $list = array_map(static fn (string $n): array => ['name' => $n, 'pages' => array_keys($missingPages[$n] ?? [])], $missing);

        return PreflightReport::result(
            self::KEY,
            CheckResult::ERROR,
            $context->text('deep.fonts.missing', ['fonts' => implode(', ', \array_slice($missing, 0, 5)) . (\count($missing) > 5 ? ' …' : '')]),
            ['fonts' => \count($fonts), 'missing' => \array_slice($list, 0, 50)],
        );
    }

    /**
     * @param array<string, mixed> $font
     */
    private function embedded(array $font, PdfDocument $doc): bool
    {
        $subtype = $doc->name($font['Subtype'] ?? null);
        if ($subtype === 'Type3') {
            return true;
        }
        if ($subtype === 'Type0') {
            $descendants = $doc->resolve($font['DescendantFonts'] ?? null);
            $font = \is_array($descendants) && isset($descendants[0]) ? ($doc->dict($descendants[0]) ?? []) : [];
        }
        $descriptor = $doc->dict($font['FontDescriptor'] ?? null) ?? [];

        return isset($descriptor['FontFile']) || isset($descriptor['FontFile2']) || isset($descriptor['FontFile3']);
    }

    /**
     * Untergruppen-Präfix „ABCDEF+“ entfernen.
     */
    private static function baseName(string $name): string
    {
        return preg_replace('/^[A-Z]{6}\+/', '', $name) ?? $name;
    }
}
