/**
 * Reine Regeln der Proba-Stationstypen (Ordo-Vertrag 1.22, P3), ohne Shopware: Bereich je Typ, Filter der Prüfstationen
 * (wie StationRules::profileFilter am Server) und ihr Adress-Wert `profiles`. Getestet in tests/Admin/stations.test.mjs.
 */
/** Typ-Schlüssel => Bereich des Proba-Arbeitsplatzes (wie StationRules::STEPS) */
export const STATION_TYPES = {
    'proba.inbox': { area: 'eingang', icon: 'regular-inbox' },
    'proba.check': { area: 'pruefung', icon: 'regular-search' },
    'proba.customer': { area: 'ausgang', icon: 'regular-user' },
    'proba.release': { area: 'freigabe', icon: 'regular-upload' },
};

const ID = /^[0-9a-f]{32}$/i;

/** Prüfprofile einer Prüfstation (klein); leer = Auffangstation (catchAll oder ohne Filter), wie StationRules::profileFilter */
export function profileFilter(config) {
    if (!config || typeof config !== 'object' || config.catchAll) {
        return [];
    }
    const ids = (Array.isArray(config.checkProfileIds) ? config.checkProfileIds : [])
        .filter((id) => typeof id === 'string' && ID.test(id))
        .map((id) => id.toLowerCase());

    return [...new Set(ids)];
}

/**
 * Adress-Wert `profiles` einer Prüfstation: `a,b` (nur diese Prüfprofile), `!a,b` (alle außer diesen, Auffangstation) bzw. null.
 *
 * @param {object} station  `{ id, config }`
 * @param {Array} siblings  alle Prüfstationen
 */
export function profilesQuery(station, siblings = []) {
    const own = profileFilter(station?.config);
    if (own.length) {
        return own.join(',');
    }
    const others = [...new Set(siblings.filter((other) => other.id !== station?.id).flatMap((other) => profileFilter(other.config)))];

    return others.length ? `!${others.join(',')}` : null;
}

/** `profiles` aus der Adresse → Filter der Listenabfrage (Admin-API workspace/pruefung) */
export function profilesFilter(value) {
    if (typeof value !== 'string' || value === '' || value === '!') {
        return {};
    }
    const exclude = value.startsWith('!');
    const ids = value.replace(/^!/, '').split(',').filter((id) => ID.test(id)).map((id) => id.toLowerCase());
    if (!ids.length) {
        return {};
    }

    return exclude ? { excludeCheckProfileIds: ids } : { checkProfileIds: ids };
}

