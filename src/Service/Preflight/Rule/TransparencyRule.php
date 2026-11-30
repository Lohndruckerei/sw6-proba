<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Analysis\Pdf\PdfName;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;

/**
 * `transparency` (nur Hinweis, PRUEFREGELN 3): Deckkraft unter 100 % (`ca`/`CA`), Füllmethoden außer Normal,
 * weiche Masken (`SMask`) in Grafikzuständen und Bildern. Überdrucken (`OP`/`op`) wird als Wert mitgegeben.
 * Eine Transparenzgruppe an der Seite allein zählt nicht (setzen viele Programme immer).
 */
final class TransparencyRule implements DeepRuleInterface
{
    public const KEY = 'transparency';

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

        $found = [];     // Art → Seiten
        $overprint = [];
        $context->eachResources(function (array $resources, int $page) use ($doc, &$found, &$overprint): void {
            foreach ($doc->dict($resources['ExtGState'] ?? null) ?? [] as $state) {
                $state = $doc->dict($state) ?? [];
                foreach (['ca', 'CA'] as $key) {
                    $alpha = $doc->resolve($state[$key] ?? null);
                    if ((\is_int($alpha) || \is_float($alpha)) && $alpha < 0.999) {
                        $found['opacity'][$page] = true;
                    }
                }
                $blend = $doc->resolve($state['BM'] ?? null);
                $blend = \is_array($blend) ? ($blend[0] ?? null) : $blend;
                $blend = $doc->name($blend);
                if ($blend !== null && !\in_array($blend, ['Normal', 'Compatible'], true)) {
                    $found['blend'][$page] = true;
                }
                $mask = $doc->resolve($state['SMask'] ?? null);
                if ($mask !== null && !($mask instanceof PdfName && $mask->name === 'None')) {
                    $found['softMask'][$page] = true;
                }
                if ($doc->resolve($state['OP'] ?? null) === true || $doc->resolve($state['op'] ?? null) === true) {
                    $overprint[$page] = true;
                }
            }
            foreach ($doc->dict($resources['XObject'] ?? null) ?? [] as $xobject) {
                $dict = $doc->dict($xobject) ?? [];
                if ($doc->name($dict['Subtype'] ?? null) === 'Image' && isset($dict['SMask'])) {
                    $found['imageMask'][$page] = true;
                }
            }
        });

        $value = [];
        foreach ($found as $kind => $pages) {
            $value[$kind] = array_keys($pages);
        }
        if ($overprint !== []) {
            $value['overprint'] = array_keys($overprint);
        }
        if ($found === []) {
            return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.transparency.none'), $value === [] ? null : $value);
        }
        $pages = array_keys(array_replace(...array_values($found)));
        sort($pages);

        return PreflightReport::result(self::KEY, CheckResult::WARNING, $context->text('deep.transparency.found', ['pages' => implode(', ', \array_slice($pages, 0, 10))]), $value);
    }
}
