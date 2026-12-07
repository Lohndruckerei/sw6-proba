<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Service\Upload;

use Lohndruckerei\Proba\Service\Naming\VersionParts;
use Lohndruckerei\Proba\Service\QuickCheck\ContourNames;
use Lohndruckerei\Proba\Service\Text\ProbaTexts;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Einstellungen für das Frontend (Vertrag options.schema.json): Formate, Grenzen, andere Lieferwege.
 * Werte aus der Plugin-Konfiguration (LdProba.config.*), sonst die Standards aus dem Vertrag.
 */
class UploadOptions
{
    public const DEFAULT_MAX_SIZE = 2147483648; // 2 GB (Q4)
    public const CHUNK_SIZE = 5242880; // 5 MiB
    public const DEFAULT_MAIL = 'daten@lohndruckerei.eu'; // Q8
    public const EXPIRES_DAYS = 30; // nicht bestellte Uploads (KONZEPT 3.1)

    /**
     * Formate für Druckdaten: Typ => Endungen. Erkennung später am Inhalt (U2). ZIP kann auch druckfertige Daten
     * enthalten und ist deshalb immer erlaubt; ihr Inhalt wird erst nach der Bestellung geprüft.
     */
    public const FORMATS = [
        'pdf' => ['pdf'],
        'ai' => ['ai'],
        'eps' => ['eps'],
        'jpg' => ['jpg', 'jpeg'],
        'tiff' => ['tif', 'tiff'],
        'png' => ['png'],
        'psd' => ['psd'],
        'zip' => ['zip'],
    ];

    /** Nur bei „Übernahme offener Daten“ (KONZEPT 3.8). */
    public const TAKEOVER_FORMATS = [
        'zip' => ['zip'],
        'indd' => ['indd', 'idml'],
        'other' => ['cdr', 'svg', 'docx', 'pptx'],
    ];

    public const CHANNELS = ['wetransfer', 'mail', 'link', 'other'];

    public function __construct(private readonly SystemConfigService $config)
    {
    }

    public function maxSize(?string $salesChannelId = null): int
    {
        $value = $this->config->getInt('LdProba.config.uploadMaxSize', $salesChannelId);

        return $value > 0 ? $value : self::DEFAULT_MAX_SIZE;
    }

    /**
     * Höchstens so viele Dateien je Position (Store-API 0.9 (1), Einstellung `maxFiles`, Vorgabe 4; 1 = wie bis 0.8).
     */
    public function maxFiles(?string $salesChannelId = null): int
    {
        return VersionParts::maxFiles($this->config->get('LdProba.config.maxFiles', $salesChannelId));
    }

    public function mail(?string $salesChannelId = null): string
    {
        $value = trim($this->config->getString('LdProba.config.externalMail', $salesChannelId));

        return $value !== '' ? $value : self::DEFAULT_MAIL;
    }

    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return array_merge(...array_values(self::FORMATS), ...array_values(self::TAKEOVER_FORMATS));
    }

    public static function isTakeoverExtension(string $extension): bool
    {
        return \in_array($extension, array_merge(...array_values(self::TAKEOVER_FORMATS)), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(SalesChannelContext $context): array
    {
        $locale = $context->getLanguageInfo()->localeCode;
        $salesChannelId = $context->getSalesChannelId();
        $formats = [];
        foreach (self::FORMATS as $type => $extensions) {
            $formats[] = $type === 'pdf'
                ? ['type' => $type, 'extensions' => $extensions, 'preferred' => true]
                : ['type' => $type, 'extensions' => $extensions];
        }
        $takeover = [];
        foreach (self::TAKEOVER_FORMATS as $type => $extensions) {
            $takeover[] = ['type' => $type, 'extensions' => $extensions];
        }

        return [
            'formats' => $formats,
            'maxSize' => $this->maxSize($salesChannelId),
            'maxFiles' => $this->maxFiles($salesChannelId),
            'chunkSize' => self::CHUNK_SIZE,
            'external' => [
                'mail' => $this->mail($salesChannelId),
                'channels' => array_map(
                    static fn (string $key): array => ['key' => $key, 'label' => ProbaTexts::get('channel.' . $key, $locale)],
                    self::CHANNELS
                ),
                'hint' => ProbaTexts::get('external.hint', $locale),
            ],
            'contourNames' => ContourNames::DEFAULT,
            'uploadInConfigurator' => true,
            'takeoverFormats' => $takeover,
        ];
    }
}
