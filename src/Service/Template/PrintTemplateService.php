<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Template;

use Lohndruckerei\Proba\Service\QuickCheck\CheckProfileResolver;
use Lohndruckerei\Proba\Service\QuickCheck\TargetResolver;
use Lohndruckerei\Proba\Service\Upload\UploadException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Druckvorlage zur gewählten Konfiguration (Store-API 0.9.5): Format (ganze mm), Beschnitt und Sicherheitsabstand
 * kommen aus dem Prüfprofil der Position (wie die Schnellprüfung), die Schneidlinie bei Schnittart „Kontur“.
 */
class PrintTemplateService
{
    public function __construct(
        private readonly TargetResolver $targets,
        private readonly CheckProfileResolver $profiles,
    ) {
    }

    /**
     * @param array<string, mixed> $target Vertrag Target (wie bei /ld-proba/quick-check)
     *
     * @return array{pdf: string, fileName: string}
     */
    public function build(array $target, SalesChannelContext $context): array
    {
        $resolved = $this->targets->resolve($target, $context);
        $width = isset($resolved['widthMm']) ? (float) $resolved['widthMm'] : 0.0;
        $height = isset($resolved['heightMm']) ? (float) $resolved['heightMm'] : 0.0;
        if ($width <= 0 || $height <= 0) {
            throw new UploadException(422, 'PROBA__TEMPLATE_NO_FORMAT', 'template.no_format');
        }
        $profile = $this->profiles->resolve($resolved, $context->getContext());
        $contour = ($resolved['cutType'] ?? null) === 'freeform';
        $bleed = (float) $profile['bleedMm'];
        $safety = (float) $profile['safetyMm'];
        $fmt = static fn (float $v): string => rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
        $note = sprintf('Endformat %s x %s mm, Beschnitt %s mm, Sicherheitsabstand %s mm%s. Hilfslinien vor dem Export ausblenden.',
            $fmt($width), $fmt($height), $fmt($bleed), $fmt($safety), $contour ? ', Schneidlinie CutContour' : '');

        return [
            'pdf' => PrintTemplatePdf::build($width, $height, $bleed, $safety, $contour, $note),
            'fileName' => sprintf('Druckvorlage_%sx%smm.pdf', $fmt($width), $fmt($height)),
        ];
    }
}
