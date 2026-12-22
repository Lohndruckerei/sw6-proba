/**
 * Rechte von Proba (KONZEPT 3.6, Vertrag admin-api.yaml). Rollen werden in Einstellungen → Benutzer & Rechte →
 * Rollen aus diesen Rechten zusammengestellt; Vorschlag „Proba – Datenprüfung“ = viewer + editor + release.
 *
 * Die Admin-API des Arbeitsplatzes prüft die Schlüssel (ld_proba.viewer, ld_proba.editor …) serverseitig je Route;
 * die Entity-Rechte hier decken die Standard-Entity-API ab (z. B. Textbausteine pflegen mit ld_proba.admin).
 */
const READ = [
    'ld_proba_artwork:read',
    'ld_proba_artwork_file:read',
    'ld_proba_check_item:read',
    'ld_proba_acknowledgement:read',
    'ld_proba_message:read',
    'ld_proba_message_block:read',
    'ld_proba_log:read',
    'ld_proba_approval:read',
    'ld_proba_handover:read',
    'order:read',
    'order_customer:read',
    'order_line_item:read',
];

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: null,
    key: 'ld_proba',
    roles: {
        viewer: {
            privileges: READ,
            dependencies: [],
        },
        editor: {
            privileges: [
                'ld_proba_artwork:update',
                'ld_proba_artwork_file:update',
                'ld_proba_check_item:update',
                'ld_proba_message:create',
                'ld_proba_log:create',
                'ld_proba_upload:create',
                'ld_proba_approval:create',
                'ld_proba_approval:update',
            ],
            dependencies: ['ld_proba.viewer'],
        },
    },
});

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'additional_permissions',
    parent: null,
    key: 'ld_proba',
    roles: {
        // An die Produktion freigeben, Datentausch entscheiden (Stufe 5)
        release: { privileges: ['ld_proba_handover:create', 'ld_proba_handover:update'], dependencies: ['ld_proba.viewer', 'ld_proba.editor'] },
        // Einrichtung ansehen (F3, Ordo-Vertrag 1.46, 5.29.2): nur lesen; Ordo vergibt es an jede Rolle mit Arbeitsplatz
        setup_view: {
            privileges: [
                'ld_proba_check_profile:read',
                // Zuordnung der Prüfprofile (B9a): nur Name/Nummer, EK schützt Mensura (PurchaseFieldGuard)
                'ld_mensura_calculation:read',
                'ld_mensura_material:read',
            ],
            dependencies: ['ld_proba.viewer'],
        },
        // Textbausteine, Prüfprofile ändern und Einstellungen
        admin: {
            privileges: [
                'ld_proba_message_block:create',
                'ld_proba_message_block:update',
                'ld_proba_message_block:delete',
                'ld_proba_message_block_translation:create',
                'ld_proba_message_block_translation:update',
                'ld_proba_message_block_translation:delete',
                'ld_proba_check_profile:create',
                'ld_proba_check_profile:update',
                'ld_proba_check_profile:delete',
            ],
            dependencies: ['ld_proba.viewer', 'ld_proba.setup_view'],
        },
    },
});
