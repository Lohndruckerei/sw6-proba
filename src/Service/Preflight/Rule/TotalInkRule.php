<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;
use Lohndruckerei\Proba\Service\Preflight\ToolLocator;
use Lohndruckerei\Proba\Service\Preflight\TotalInk;

/**
 * `color.total_ink` (PRUEFREGELN 3.1): Ghostscript rendert die Seiten grob in CMYK (`pamcmyk32`), TotalInk sucht
 * die Stelle mit dem höchsten Farbauftrag und ordnet sie gegen das Prüfprofil ein (Hinweis ab 300 %, Fehler ab 340 %).
 * Ohne Ghostscript bleibt der Punkt offen (`not_checked`) wie bisher.
 */
final class TotalInkRule implements DeepRuleInterface
{
    public const KEY = 'color.total_ink';

    private const TIMEOUT = 120;
    private const MAX_PAGES = 20;

    public function key(): string
    {
        return self::KEY;
    }

    public function check(PreflightContext $context): ?array
    {
        $gs = $context->tools->find(ToolLocator::GHOSTSCRIPT);
        if ($gs === null) {
            return PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text('deep.tool_missing', ['tool' => ToolLocator::GHOSTSCRIPT]),
                ['tool' => ToolLocator::GHOSTSCRIPT, 'available' => false]);
        }
        $limits = TotalInk::limits($context->request->rule(self::KEY));
        $dpi = TotalInk::resolution(TotalInk::maxSideMm($context->request->analysis));
        $dir = sys_get_temp_dir() . '/ld-proba-ink-' . bin2hex(random_bytes(6));
        if (!@mkdir($dir, 0700)) {
            return PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text('deep.not_readable'));
        }
        try {
            $run = $context->runner->run([
                $gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dNOINTERPOLATE', '-sDEVICE=pamcmyk32', '-r' . $dpi,
                '-dFirstPage=1', '-dLastPage=' . self::MAX_PAGES, '-sOutputFile=' . $dir . '/page-%03d.pam', '--', $context->request->path,
            ], self::TIMEOUT);
            $files = glob($dir . '/page-*.pam') ?: [];
            sort($files);
            if ($run['timedOut'] || $files === []) {
                return PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text($run['timedOut'] ? 'deep.ink.timeout' : 'deep.not_readable'),
                    ['tool' => ToolLocator::GHOSTSCRIPT, 'resolutionDpi' => $dpi]);
            }
            $pages = [];
            foreach ($files as $index => $file) {
                $pages[$index + 1] = TotalInk::maxOfPam((string) file_get_contents($file))['maxPercent'];
            }
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }

        $result = TotalInk::evaluate($pages, $limits);
        $params = ['max' => self::percent($result['maxPercent']), 'page' => $result['page'], 'pages' => implode(', ', $result['pages']),
            'threshold' => $limits['warning'], 'error' => $limits['error']];
        $message = match ($result['status']) {
            CheckResult::ERROR => $context->text('deep.ink.error', $params),
            CheckResult::WARNING => $context->text('deep.ink.warning', $params),
            default => $context->text('deep.ink.ok', $params),
        };

        return PreflightReport::result(self::KEY, $result['status'], $message,
            ['maxPercent' => $result['maxPercent'], 'page' => $result['page'], 'pages' => $result['pages'], 'resolutionDpi' => $dpi],
            ['warning' => $limits['warning'], 'error' => $limits['error']]);
    }

    private static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',');
    }
}
