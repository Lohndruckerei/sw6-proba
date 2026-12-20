<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\QuickCheck;

use Lohndruckerei\Proba\Core\Content\CheckProfile\ProbaCheckProfileCollection;
use Lohndruckerei\Proba\Core\Content\CheckProfile\ProbaCheckProfileEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

/**
 * Wirksame Druckdaten-Vorgaben aus den Prüfprofilen (PRUEFREGELN 1): Das spezifischere Profil gewinnt
 * (Kalkulation + Material vor Material vor Kalkulation vor Daten-Option vor Standard). Leere Felder erben vom
 * weniger spezifischen Profil; „immer manuell prüfen“ gilt, sobald ein passendes Profil es verlangt.
 */
class CheckProfileResolver
{
    public const DEFAULT_BLEED = 2.0; // Q18
    public const DEFAULT_SAFETY = 3.0; // Store-API 0.4
    public const DEFAULT_MIN_DPI = 72; // Q9
    public const DEFAULT_WARN_DPI = 72; // Benutzer 20.12. (PT-3): nur unter 72 dpi warnen (mit Bestätigung), darüber kein Hinweis

    /** @var list<ProbaCheckProfileEntity>|null */
    private ?array $profiles = null;

    /**
     * @param EntityRepository<ProbaCheckProfileCollection> $profileRepository
     */
    public function __construct(private readonly EntityRepository $profileRepository)
    {
    }

    /**
     * @param array<string, mixed>|null $target Sollwerte (TargetResolver)
     *
     * @return array{bleedMm: float, safetyMm: float, alwaysManual: bool, minDpi: int, warnDpi: int, contourNames: list<string>, manualItems: list<string>, rules: array<string, mixed>, profileIds: list<string>}
     */
    public function resolve(?array $target, Context $context): array
    {
        $effective = [
            'bleedMm' => self::DEFAULT_BLEED,
            'safetyMm' => self::DEFAULT_SAFETY,
            'alwaysManual' => false,
            'minDpi' => self::DEFAULT_MIN_DPI,
            'warnDpi' => self::DEFAULT_WARN_DPI,
            'contourNames' => ContourNames::DEFAULT,
            'manualItems' => [],
            'rules' => [],
            'profileIds' => [],
        ];

        $matching = [];
        foreach ($this->profiles($context) as $profile) {
            $score = $this->score($profile, $target);
            if ($score !== null) {
                $matching[] = [$score, $profile];
            }
        }
        usort($matching, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($matching as [, $profile]) {
            /** @var ProbaCheckProfileEntity $profile */
            $effective['profileIds'][] = $profile->getId();
            if ($profile->getBleedMm() !== null) {
                $effective['bleedMm'] = $profile->getBleedMm();
            }
            if ($profile->getSafetyMm() !== null) {
                $effective['safetyMm'] = $profile->getSafetyMm();
            }
            if ($profile->getMinDpi() !== null) {
                $effective['minDpi'] = $profile->getMinDpi();
            }
            if ($profile->getWarnDpi() !== null) {
                $effective['warnDpi'] = $profile->getWarnDpi();
            }
            if (\is_array($profile->getContourNames()) && $profile->getContourNames() !== []) {
                $effective['contourNames'] = array_values(array_map('strval', $profile->getContourNames()));
            }
            $effective['rules'] = ($profile->getRules() ?? []) + $effective['rules'];
            $effective['alwaysManual'] = $effective['alwaysManual'] || $profile->getAlwaysManual();
            // feste Checklisten-Punkte sammeln sich über alle passenden Profile (Standard zuerst)
            $effective['manualItems'] = ManualItems::merge($effective['manualItems'], ManualItems::normalize($profile->getManualItems()));
        }

        return $effective;
    }

    /**
     * null = Profil passt nicht. Je gesetztem Zuordnungsfeld muss der Sollwert gleich sein.
     *
     * @param array<string, mixed>|null $target
     */
    private function score(ProbaCheckProfileEntity $profile, ?array $target): ?int
    {
        if ($profile->getIsDefault()) {
            return -1;
        }
        $score = 0;
        foreach ([['getCalculationId', 'calculationId', 4], ['getMaterialId', 'materialId', 8], ['getCheckOption', 'checkOption', 1]] as [$getter, $key, $weight]) {
            $value = $profile->$getter();
            if ($value === null) {
                continue;
            }
            if ($value !== ($target[$key] ?? null)) {
                return null;
            }
            $score += $weight;
        }

        return $score === 0 ? null : $score + ($profile->getCalculationId() !== null && $profile->getMaterialId() !== null ? 16 : 0);
    }

    /**
     * @return list<ProbaCheckProfileEntity>
     */
    private function profiles(Context $context): array
    {
        if ($this->profiles === null) {
            $criteria = (new Criteria())->addFilter(new EqualsFilter('active', true));
            $this->profiles = array_values($this->profileRepository->search($criteria, $context)->getEntities()->getElements());
        }

        return $this->profiles;
    }
}
