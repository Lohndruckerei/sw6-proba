<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Controller\Admin;

/**
 * Rechte von Proba (KONZEPT 3.6) für Rollenvorschläge. Reines PHP ohne Shopware, damit die Backend-Tests sie prüfen.
 *
 * Die Entity-Rechte je Schlüssel müssen mit der Administration übereinstimmen
 * (src/Resources/app/administration/src/module/ld-proba/acl/index.js; Test tests/Backend/Arbeitsplatz/ProbaAclTest.php).
 */
final class ProbaAcl
{
    public const VIEWER = 'ld_proba.viewer';
    public const EDITOR = 'ld_proba.editor';
    public const RELEASE = 'ld_proba.release';
    /** Einrichtung ansehen (F3, Ordo-Vertrag 1.46, 5.29.2): nur lesende Rechte der Einrichtung; Ordo vergibt es an jede Rolle mit Arbeitsplatz */
    public const SETUP_VIEW = 'ld_proba.setup_view';
    public const ADMIN = 'ld_proba.admin';

    /** Entity-Rechte je Schlüssel, wie die Administration sie beim Speichern einer Rolle einträgt */
    public const PRIVILEGES = [
        self::VIEWER => [
            'ld_proba_artwork:read', 'ld_proba_artwork_file:read', 'ld_proba_check_item:read', 'ld_proba_acknowledgement:read',
            'ld_proba_message:read', 'ld_proba_message_block:read', 'ld_proba_log:read', 'ld_proba_approval:read',
            'ld_proba_handover:read', 'order:read', 'order_customer:read', 'order_line_item:read',
        ],
        self::EDITOR => [
            'ld_proba_artwork:update', 'ld_proba_artwork_file:update', 'ld_proba_check_item:update', 'ld_proba_message:create',
            'ld_proba_log:create', 'ld_proba_upload:create', 'ld_proba_approval:create', 'ld_proba_approval:update',
        ],
        self::RELEASE => ['ld_proba_handover:create', 'ld_proba_handover:update'],
        self::SETUP_VIEW => [
            'ld_proba_check_profile:read',
            // Zuordnung der Prüfprofile (B9a): nur Name/Nummer; EK schützt Mensura (PurchaseFieldGuard), lose
            'ld_mensura_calculation:read', 'ld_mensura_material:read',
        ],
        self::ADMIN => [
            'ld_proba_message_block:create', 'ld_proba_message_block:update', 'ld_proba_message_block:delete',
            'ld_proba_message_block_translation:create', 'ld_proba_message_block_translation:update', 'ld_proba_message_block_translation:delete',
            'ld_proba_check_profile:create', 'ld_proba_check_profile:update', 'ld_proba_check_profile:delete',
        ],
    ];

    /** Rollenvorschläge: Name => [Beschreibung, Schlüssel]. Werden nur angelegt, wenn der Name noch fehlt. */
    public const ROLES = [
        'Proba – Datenprüfung' => [
            'Druckdaten prüfen, Fehlermeldungen und Korrekturabzüge senden, Dateien zuordnen, freigeben und an Produktion bzw. Lieferanten übergeben (Arbeitsplatz #/proba).',
            [self::VIEWER, self::EDITOR, self::RELEASE],
        ],
    ];

    /**
     * Alle Privilegien einer Rolle aus ihren Schlüsseln (Schlüssel selbst plus Entity-Rechte).
     *
     * @param list<string> $keys
     *
     * @return list<string>
     */
    public static function expand(array $keys): array
    {
        $result = $keys;
        foreach ($keys as $key) {
            array_push($result, ...(self::PRIVILEGES[$key] ?? []));
        }

        return array_values(array_unique($result));
    }
}
