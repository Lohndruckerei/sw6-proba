<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;
use Lohndruckerei\Proba\Service\Preflight\SafetyMargin;
use Lohndruckerei\Proba\Service\Preflight\ToolLocator;

/**
 * `safety.margin` (PRUEFREGELN 3, Prüftest PT-4): Text näher an der Schnittkante als der Sicherheitsabstand des
 * Prüfprofils (`safetyMm`). Ghostscript `txtwrite` liefert die Textrahmen; ohne Ghostscript oder ohne Seitenmaße
 * der Schnellprüfung bleibt der Punkt weg bzw. offen.
 */
final class SafetyMarginRule implements DeepRuleInterface
{
    public const KEY = 'safety.margin';

    private const TIMEOUT = 60;
    private const MAX_PAGES = 8;

    public function key(): string
    {
        return self::KEY;
    }

    public function check(PreflightContext $context): ?array
    {
        $pageList = $context->request->analysis['pageList'] ?? null;
        if (!\is_array($pageList) || $pageList === []) {
            return null; // ohne Seitenmaße (z. B. nicht lesbar) nichts zu prüfen
        }
        $safety = (float) ($context->request->profile['safetyMm'] ?? $pageList[0]['safetyMm'] ?? 0);
        if ($safety <= 0) {
            return null;
        }
        $gs = $context->tools->find(ToolLocator::GHOSTSCRIPT);
        if ($gs === null) {
            return PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text('deep.tool_missing', ['tool' => ToolLocator::GHOSTSCRIPT]),
                ['tool' => ToolLocator::GHOSTSCRIPT, 'available' => false]);
        }
        $run = $context->runner->run([
            $gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=txtwrite', '-dTextFormat=0', '-dFirstPage=1', '-dLastPage=' . self::MAX_PAGES,
            '-sOutputFile=-', '--', $context->request->path,
        ], self::TIMEOUT);
        if ($run['timedOut'] || $run['stdout'] === '') {
            return $run['timedOut'] ? PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text('deep.ink.timeout')) : null;
        }
        $near = SafetyMargin::nearest($run['stdout'], $pageList, $safety);
        if ($near['minMm'] === null) {
            return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.safety.none'), ['safetyMm' => $safety]);
        }
        $params = ['min' => rtrim(rtrim(number_format($near['minMm'], 1, ',', ''), '0'), ','), 'safety' => rtrim(rtrim(number_format($safety, 1, ',', ''), '0'), ','), 'page' => $near['page'], 'pages' => implode(', ', $near['pages'])];
        $value = ['minMm' => $near['minMm'], 'page' => $near['page'], 'pages' => $near['pages']];
        if ($near['pages'] === []) {
            return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.safety.ok', $params), $value, $safety);
        }

        return PreflightReport::result(self::KEY, CheckResult::WARNING, $context->text('deep.safety.warning', $params), $value, $safety);
    }
}
