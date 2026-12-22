import './acl';
import { registerWorkspace, workspaceRoutes } from '../../ld-admin-design/workspace';
import { mainMenuEntry } from '../../ld-admin-design/mainmenu';
import { probaApi } from './api';
import { AREAS, WORKSPACE_ROUTE, FILE_ROUTE, JUMP_ROUTE } from './constants';
import { registerProbaStationTypes } from './stations';

Shopware.Component.register('lp-queue', () => import('./component/lp-queue'));
Shopware.Component.register('lp-file-preview', () => import('./component/lp-file-preview'));
Shopware.Component.register('lp-artwork-file', () => import('./component/lp-artwork-file'));
Shopware.Component.register('lp-artwork-actions', () => import('./component/lp-artwork-actions'));
Shopware.Component.register('lp-message-modal', () => import('./component/lp-message-modal'));
Shopware.Component.register('lp-note-modal', () => import('./component/lp-note-modal'));
Shopware.Component.register('lp-data-service-modal', () => import('./component/lp-data-service-modal'));
Shopware.Component.register('lp-upload-modal', () => import('./component/lp-upload-modal'));
Shopware.Component.register('lp-handover-modal', () => import('./component/lp-handover-modal'));
Shopware.Component.register('lp-workspace-page', () => import('./page/lp-workspace-page'));
Shopware.Component.register('lp-index-page', () => import('./page/lp-index-page'));
Shopware.Component.register('lp-message-block-list', () => import('./page/lp-message-block-list'));
Shopware.Component.register('lp-message-block-modal', () => import('./component/lp-message-block-modal'));
Shopware.Component.register('lp-check-profile-list', () => import('./page/lp-check-profile-list'));
Shopware.Component.register('lp-check-profile-modal', () => import('./component/lp-check-profile-modal'));
Shopware.Component.register('lp-check-profile-rules', () => import('./component/lp-check-profile-rules'));
Shopware.Component.register('lp-check-profile-items', () => import('./component/lp-check-profile-items'));

/**
 * Modul „Proba“ (Druckdaten): Vollbild-Arbeitsplatz `#/proba/<bereich>` und Akte `#/proba/<bereich>/akte/<id>`
 * (coreRoutes aus ld-admin-design, DESIGN.md 7.12) sowie ein Menüpunkt unter „Bestellungen“, der den Arbeitsplatz
 * öffnet, dazu die Pflege der Textbausteine (`#/ld/proba/message-blocks`). Ordo verlinkt nur hierher (KONZEPT 2.6),
 * über den Einsprung `#/ld-proba/proba?order=…&lineItem=…` (Ü1).
 */
Shopware.Module.register('ld-proba', {
    type: 'plugin',
    name: 'ld-proba',
    title: 'ld-proba.general.mainMenuItem',
    description: 'ld-proba.general.description',
    color: '#0B6E79',
    icon: 'regular-file-text',

    routes: {
        index: {
            component: 'lp-index-page',
            path: 'index',
            meta: { privilege: 'ld_proba.viewer' },
        },
        // Textbausteine pflegen (B8): lesen mit viewer, ändern mit ld_proba.admin
        messageBlocks: {
            component: 'lp-message-block-list',
            path: 'message-blocks',
            meta: { parentPath: 'ld.proba.index' },
        },
        // Prüfprofile pflegen (B9a): lesen mit ld_proba.setup_view, ändern mit ld_proba.admin; ohne setup_view zeigt die Seite
        // eine Hinweiszeile statt der Fehlerseite (DESIGN 7.46, Abschlusstest F3), darum hier kein privilege in der Route
        checkProfiles: {
            component: 'lp-check-profile-list',
            path: 'check-profiles',
            meta: { parentPath: 'ld.proba.index' },
        },
        ...workspaceRoutes({ component: 'lp-workspace-page', path: '/proba', privilege: 'ld_proba.viewer' }),
        // Ü1 (DESIGN 7.15): Einsprung der gemeinsamen Vorlage `#/ld-proba/proba?order=<orderId>&lineItem=<lineItemId>`;
        // dieselbe Seite wie `#/proba`, sie sucht die Akte und stellt die Adresse auf Akte bzw. Liste um.
        jump: {
            component: 'lp-workspace-page',
            path: '/ld-proba/proba',
            coreRoute: true,
            props: { default: () => ({ area: null }) },
            meta: { privilege: 'ld_proba.viewer' },
        },
    },

    // Gemeinsamer Hauptpunkt „Lohndruckerei“ (DESIGN 7.44): ein Unterpunkt je Plugin, eigene Hauptpunkte entfallen. Der Eintrag
    // öffnet die Einrichtung (7.48), nie die Startseite; die Textbausteine sind von dort verlinkt
    navigation: [mainMenuEntry({ path: 'ld.proba.checkProfiles', privilege: 'ld_proba.setup_view', icon: 'regular-file-text', color: '#0B6E79' })],
});

registerWorkspace({
    route: WORKSPACE_ROUTE,
    fileRoute: FILE_ROUTE,
    privilege: 'ld_proba.viewer',
    editPrivilege: 'ld_proba.editor', // ohne: „Nur ansehen“, Aktionen ausgeblendet (Vorlage 2.3.0)
    setupPrivilege: 'ld_proba.admin', // Einrichtungseinträge (setup: true) nur mit Administrator-Recht (Vorlage 4.4.0); derzeit gibt es keine
    privilegePrefix: 'ld_proba.',
    allowedForeign: [],
    routes: [JUMP_ROUTE],
    title: 'ld-proba.workspace.title',
    icon: 'regular-file-text',
    adminRoute: 'ld.proba.index',
    order: 20,
    // Einträge der linken Leiste (Vorlage 3.0.0): die früheren Reiter
    entries: AREAS.map(({ name, icon }) => ({ name, icon, label: `ld-proba.workspace.areas.${name}.title` })),
    // Zähler und Warnton aller Einträge in EINER leichten Abfrage (workspace/counts); das Archiv zählt nicht
    counts: async () => {
        const areas = (await probaApi.counts())?.areas || {};

        return Object.fromEntries(AREAS.filter(({ name }) => name !== 'archiv').map(({ name }) => {
            const area = areas[name] || {};

            return [name, { count: area.total || 0, warn: (area.overdue || 0) > 0 || (area.paymentHold || 0) > 0 || (area.requests || 0) > 0 }];
        }));
    },
    // Hinweise für Streifen und Glocke; ohne Zahlen im Text, damit der Streifen nicht ständig zurückkehrt
    notices: async () => {
        const areas = (await probaApi.counts())?.areas || {};
        const text = (key) => {
            const root = Shopware.Application.getApplicationRoot?.();
            const tc = root?.$tc || root?.config?.globalProperties?.$tc;

            return tc ? tc.call(root, key) : key;
        };
        const notices = [];
        if ((areas.pruefung?.overdue || 0) > 0) {
            notices.push({ key: 'proba.overdue.pruefung', level: 'warn', text: text('ld-proba.workspace.notice.overdueCheck'), to: { name: WORKSPACE_ROUTE, params: { area: 'pruefung' }, query: { urgency: 'overdue' } } });
        }
        if ((areas.freigabe?.overdue || 0) > 0) {
            notices.push({ key: 'proba.overdue.freigabe', level: 'warn', text: text('ld-proba.workspace.notice.overdueApproval'), to: { name: WORKSPACE_ROUTE, params: { area: 'freigabe' }, query: { urgency: 'overdue' } } });
        }

        return notices;
    },
});

// Stationen Stufe 2 (Ordo-Vertrag 1.22): eigene Stationstypen Eingang, Prüfen (Filter, Auffangstation), Kundenfreigabe, Übergabe
registerProbaStationTypes();
