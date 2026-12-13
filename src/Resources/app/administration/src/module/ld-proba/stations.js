/**
 * Stationen Stufe 2 (Ordo-Vertrag 1.22, admin-api.md 5.13; DESIGN.md 7.20): Probas Stationstypen im Browser, gleiche Schlüssel wie
 * am Server (StationService::collectTypes). Ohne Ordo-Arbeitsplätze bleibt alles wie bisher (registerWorkspace).
 *
 * - Ziel jeder Station ist die passende Liste im Proba-Arbeitsplatz; Prüfstationen (P3) filtern nach Prüfprofil (`?profiles=`),
 *   die Auffangstation zeigt alles, was keine andere Prüfstation nimmt (`?profiles=!<ids>`).
 * - Zähler: eine Abfrage je Typ (Prüfen: `stations/check-counts`, sonst `workspace/counts`).
 * - Fachaktionen (P4) für Ordos Leiste: „Korrigierte Version hochladen“ öffnet den Upload der Akte, „Herunterladen“ lädt die
 *   aktuelle Version. Ordo ruft sie über `actions(station, context)` mit `{ lineItemId, positionId }`.
 */
import { registerStationType } from '../../ld-admin-design/workspace';
import { probaApi, fileBlob, post } from './api';
import { JUMP_ROUTE, WORKSPACE_ROUTE } from './constants';
import { STATION_TYPES, profilesQuery } from './station-rules';

/** Zuletzt gezählte Prüfstationen (für die Auffangstation: was nehmen die anderen?) */
const knownCheckStations = new Map();

/**
 * Brücke zur offenen Akte: Zeigt der Arbeitsplatz gerade die Akte dieser Position, startet die Fachaktion dort (ohne Neuladen);
 * sonst führt sie über den Einsprung (Ü1) mit `action` dorthin.
 */
export const fileBridge = { current: null };

function router() {
    return Shopware.Application.getApplicationRoot?.()?.$router || null;
}

async function artworkIdOf(lineItemId) {
    const repository = Shopware.Service('repositoryFactory').create('ld_proba_artwork');
    const criteria = new Shopware.Data.Criteria(1, 1);
    criteria.addFilter(Shopware.Data.Criteria.equals('orderLineItemId', lineItemId));
    const ids = (await repository.searchIds(criteria, Shopware.Context.api)).data || [];

    return ids[0] || null;
}

/** Korrigierte Version hochladen (P4): in der offenen Akte bzw. über den Einsprung mit `action=upload` */
export async function openUpload(context) {
    const lineItemId = context?.lineItemId;
    if (fileBridge.current && fileBridge.current.lineItemId === lineItemId) {
        fileBridge.current.run('upload');

        return;
    }
    const orderId = context?.orderId || null;
    const artworkId = !orderId && lineItemId ? await artworkIdOf(lineItemId) : null;
    if (orderId) {
        router()?.push({ name: JUMP_ROUTE, query: { order: orderId, lineItem: lineItemId, action: 'upload' } });
    } else if (artworkId) {
        const artwork = await probaApi.artwork(artworkId);
        router()?.push({ name: JUMP_ROUTE, query: { order: artwork.order.id, lineItem: lineItemId, action: 'upload' } });
    }
}

/** Aktuelle Version herunterladen (P4), Name wie der interne Dateiname */
export async function downloadCurrent(context) {
    const artworkId = context?.lineItemId ? await artworkIdOf(context.lineItemId) : null;
    if (!artworkId) {
        return;
    }
    const artwork = await probaApi.artwork(artworkId);
    const file = (artwork.files || []).find((item) => item.id === artwork.currentVersionId);
    if (!file) {
        return;
    }
    const { blob, fileName } = await fileBlob(file.fileUrl, true);
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = fileName || file.internalName || file.fileName;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(link.href), 10000);
}

/** Fachaktionen für Ordos Leiste (Schlüssel wie StationRules::SPECIFIC) */
function actions() {
    return Promise.resolve([
        { key: 'specific:upload', handlerName: 'proba.upload', label: 'ld-proba.station.upload', icon: 'regular-upload', handler: openUpload },
        { key: 'specific:download', handlerName: 'proba.download', label: 'ld-proba.station.download', icon: 'regular-download', handler: downloadCurrent },
    ]);
}

/** Zähler aller Stationen eines Typs aus den Bereichszählern (eine Abfrage) */
async function areaCounts(stations, area) {
    const counts = (await probaApi.counts())?.areas?.[area] || {};
    const value = { count: counts.total || 0, warn: (counts.overdue || 0) > 0 || (area === 'eingang' && (counts.requests || 0) > 0) };

    return Object.fromEntries(stations.map((station) => [station.id, value]));
}

export function registerProbaStationTypes() {
    Object.entries(STATION_TYPES).forEach(([key, { area, icon }]) => {
        registerStationType({
            key,
            plugin: 'LdProba',
            label: `ld-proba.station.types.${key.split('.')[1]}`,
            icon,
            kind: 'flow',
            privilege: 'ld_proba.viewer',
            editPrivilege: 'ld_proba.editor',
            list: (station) => {
                if (key !== 'proba.check') {
                    return { name: WORKSPACE_ROUTE, params: { area } };
                }
                const profiles = profilesQuery(station, [...knownCheckStations.values()]);

                return { name: WORKSPACE_ROUTE, params: { area }, query: profiles ? { profiles } : {} };
            },
            counts: (stations) => {
                if (key !== 'proba.check') {
                    return areaCounts(stations, area);
                }
                stations.forEach((station) => knownCheckStations.set(station.id, { id: station.id, config: station.config || {} }));

                return post('/stations/check-counts', { stations: stations.map((station) => ({ id: station.id, config: station.config || {} })) });
            },
            actions,
        });
    });
}
