<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Preflight;

use Lohndruckerei\Proba\Core\Content\CheckItem\CheckResult;
use Lohndruckerei\Proba\Service\Preflight\Rule\ColorProfileRule;
use Lohndruckerei\Proba\Service\Preflight\Rule\SafetyMarginRule;
use Lohndruckerei\Proba\Service\Preflight\Rule\DeepRuleInterface;
use Lohndruckerei\Proba\Service\Preflight\Rule\FileReadableRule;
use Lohndruckerei\Proba\Service\Preflight\Rule\FontsEmbeddedRule;
use Lohndruckerei\Proba\Service\Preflight\Rule\SpotUnexpectedRule;
use Lohndruckerei\Proba\Service\Preflight\Rule\TotalInkRule;
use Lohndruckerei\Proba\Service\Preflight\Rule\TransparencyRule;

/**
 * Tiefenprüfung mit den freien Werkzeugen (KONZEPT 3.5, entschieden für den Start) und PHP als Rückfall.
 *
 * Regeln: `file.readable` (qpdf), `color.profile`, `fonts.embedded`, `transparency`, `spot.unexpected`
 * (PHP-Leser), `color.total_ink` (Ghostscript, PRUEFREGELN 3.1; ohne Ghostscript offen in der Checkliste).
 * Prüfprofil: `rules[key].enabled = false` → `skipped`; `rules[key].severity` (`warning`/`error`) ersetzt die
 * Schwere eines beanstandeten Ergebnisses.
 */
class OpenToolsEngine implements PreflightEngineInterface
{
    public const NAME = 'open-tools';

    /** PDF und PDF-kompatibles AI; Bilder und EPS folgen mit Ghostscript/ImageMagick */
    private const TYPES = ['pdf', 'ai'];

    /** @var list<DeepRuleInterface> */
    private readonly array $rules;

    /**
     * @param list<DeepRuleInterface>|null $rules Standard: alle Regeln des Gerüsts
     */
    public function __construct(
        private readonly ToolLocator $tools,
        private readonly ProcessRunner $runner,
        ?array $rules = null,
    ) {
        $this->rules = $rules ?? self::defaultRules();
    }

    /**
     * @return list<DeepRuleInterface>
     */
    public static function defaultRules(): array
    {
        return [
            new FileReadableRule(),
            new ColorProfileRule(),
            new FontsEmbeddedRule(),
            new TransparencyRule(),
            new SpotUnexpectedRule(),
            new TotalInkRule(),
            new SafetyMarginRule(),
        ];
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function supports(string $type): bool
    {
        return \in_array($type, self::TYPES, true);
    }

    public function check(PreflightRequest $request): PreflightReport
    {
        $started = new \DateTimeImmutable();
        $context = new PreflightContext($request, $this->tools, $this->runner);
        $results = [];
        foreach ($this->rules as $rule) {
            $setting = $request->rule($rule->key());
            if (($setting['enabled'] ?? true) === false) {
                $results[] = PreflightReport::result($rule->key(), CheckResult::SKIPPED, $context->text('deep.skipped'));
                continue;
            }
            try {
                $result = $rule->check($context);
            } catch (\Throwable $e) {
                $result = PreflightReport::result($rule->key(), CheckResult::NOT_CHECKED, $context->text('deep.rule_failed'), ['error' => mb_substr($e->getMessage(), 0, 300)]);
            }
            if ($result === null) {
                continue;
            }
            $severity = $setting['severity'] ?? null;
            if (\in_array($severity, [CheckResult::WARNING, CheckResult::ERROR], true)
                && (\in_array($result['status'], [CheckResult::WARNING, CheckResult::ERROR], true) || ($result['value']['info'] ?? false) === true)) {
                // `value.info`: Hinweis, der standardmäßig nur Info ist (ok), das Profil aber verschärfen kann
                $result['status'] = $severity;
            }
            $results[] = $result;
        }

        return new PreflightReport(
            engine: self::NAME,
            status: PreflightReport::DONE,
            results: $results,
            tools: $this->tools->status(),
            startedAt: $started,
            finishedAt: new \DateTimeImmutable(),
        );
    }
}
