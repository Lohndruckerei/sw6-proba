<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight\Rule;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\PreflightContext;
use Lohndruckerei\Proba\Service\Preflight\PreflightReport;

/**
 * `color.profile`: eingebettetes Ausgabeprofil (OutputIntent mit ICC-Profil, wie bei PDF/X). Reines PHP über den
 * PDF-Leser; ohne OutputIntent ist es ein Hinweis (Schwere im Prüfprofil änderbar).
 */
final class ColorProfileRule implements DeepRuleInterface
{
    public const KEY = 'color.profile';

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
        $intents = $doc->resolve($doc->catalog()['OutputIntents'] ?? null);
        foreach (\is_array($intents) ? $intents : [] as $intent) {
            $intent = $doc->dict($intent);
            if ($intent === null || !isset($intent['DestOutputProfile'])) {
                continue;
            }
            $condition = self::text($doc->resolve($intent['OutputConditionIdentifier'] ?? null))
                ?? self::text($doc->resolve($intent['OutputCondition'] ?? null))
                ?? self::text($doc->resolve($intent['Info'] ?? null));
            $value = array_filter([
                'subtype' => $doc->name($intent['S'] ?? null),
                'condition' => $condition,
            ], static fn ($v): bool => $v !== null);

            return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.profile.ok', ['condition' => $condition ?? '–']), $value);
        }

        // nur Info (Benutzer 20.12., F-5): ohne PDF/X ist kein Fehler, Dora soll nicht jede Datei abhaken
        return PreflightReport::result(self::KEY, CheckResult::OK, $context->text('deep.profile.missing'), ['info' => true]);
    }

    private static function text(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        // UTF-16BE mit BOM (PDF-Textstring)
        if (str_starts_with($value, "\xFE\xFF")) {
            $value = (string) mb_convert_encoding(substr($value, 2), 'UTF-8', 'UTF-16BE');
        } elseif (!mb_check_encoding($value, 'UTF-8')) {
            $value = (string) mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
        }

        return mb_substr(trim($value), 0, 120);
    }
}
