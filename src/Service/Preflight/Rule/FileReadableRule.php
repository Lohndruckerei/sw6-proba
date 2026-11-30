<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;
use Lohndruckerei\Proba\Service\Preflight\ToolLocator;

/**
 * `file.readable` genauer als die Schnellprüfung: `qpdf --check` prüft Aufbau, Querverweise und Ströme.
 * Exit 0 = fehlerfrei, 3 = Warnungen (meist reparierbar), 2 = Fehler. Ohne qpdf bleibt die Schnellprüfung stehen.
 */
final class FileReadableRule implements DeepRuleInterface
{
    public const KEY = 'file.readable';

    private const TIMEOUT = 300;

    public function key(): string
    {
        return self::KEY;
    }

    public function check(PreflightContext $context): ?array
    {
        $qpdf = $context->tools->find(ToolLocator::QPDF);
        if ($qpdf === null) {
            return null;
        }
        $run = $context->runner->run([$qpdf, '--check', '--', $context->request->path], self::TIMEOUT);
        $value = ['tool' => 'qpdf', 'version' => $context->tools->version(ToolLocator::QPDF)];
        if ($run['timedOut']) {
            return PreflightReport::result(self::KEY, CheckResult::NOT_CHECKED, $context->text('deep.readable.timeout'), $value);
        }
        $lines = self::problems($run['stdout'] . "\n" . $run['stderr'], $context->request->path);
        if ($lines !== []) {
            $value['messages'] = $lines;
        }

        return match ($run['exit']) {
            0 => PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.readable.ok'), $value),
            3 => PreflightReport::result(self::KEY, CheckResult::WARNING, $context->text('deep.readable.warning'), $value),
            default => PreflightReport::result(self::KEY, CheckResult::ERROR, $context->text('deep.readable.error'), $value),
        };
    }

    /**
     * Zeilen mit Warnungen bzw. Fehlern (höchstens 10, gekürzt), ohne den Pfad der Temp-Datei.
     *
     * @return list<string>
     */
    private static function problems(string $output, string $path): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim(str_replace([$path . ': ', $path], ['', ''], $line));
            if ($line === '' || preg_match('/warning|error|damaged|invalid|unable/i', $line) !== 1) {
                continue;
            }
            $lines[] = mb_substr($line, 0, 200);
            if (\count($lines) >= 10) {
                break;
            }
        }

        return $lines;
    }
}
