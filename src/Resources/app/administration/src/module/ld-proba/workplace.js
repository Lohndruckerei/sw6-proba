import { profilesFilter } from './station-rules';
import { AREA_STATUSES, CHECK_OPTIONS, PAGE_LIMIT, PAYMENT_HOLD_AREAS, PAYMENT_HOLD_VALUES, SORTS, URGENCIES, URGENCY_ALL, URGENCY_DUE, DUE_URGENCIES } from './constants';

/**
 * Reine Hilfen des Arbeitsplatzes ohne Shopware (getestet in tests/Admin/workplace.test.mjs):
 * Listenanfrage aus der Adresse, „Automatisch weiter“ (P1), Einsprung aus anderen Arbeitsplätzen (Ü1, DESIGN 7.15),
 * Teile einer zusammengeführten Version (Admin-API 0.13) und Übergabe-Modus.
 */

/** Sortierung aus der Adresse; Vorgabe urgency */
export function activeSort(query = {}) {
    return SORTS.includes(query.sort) ? query.sort : 'urgency';
}

/** Seite aus der Adresse (ab 1) */
export function pageOf(query = {}) {
    return Math.max(1, parseInt(query.page || '1', 10) || 1);
}

/**
 * Dringlichkeitsfilter der Warteschlange. Korrektur P1 (2026-12-14): ohne Angabe in der Adresse gilt KEIN Filter, damit Zähler und
 * Liste übereinstimmen; `due` (Kundenservice, überfällig, heute fällig) und die einzelnen Werte gelten nur auf Wunsch. `dueDefault`
 * bleibt als Schalter für spätere Vorgaben (Vorgabe: aus).
 */
export function effectiveUrgency(area, query = {}, dueDefault = false) {
    if (query.urgency === URGENCY_ALL) {
        return null;
    }
    if (query.urgency === URGENCY_DUE || (dueDefault && area !== 'archiv' && !URGENCIES.includes(query.urgency))) {
        return URGENCY_DUE;
    }

    return URGENCIES.includes(query.urgency) ? query.urgency : null;
}

/** Body für POST workspace/{area} aus dem Zustand der Adresse (status, option, urgency, paymentHold, term, sort, page) */
export function listRequest(area, query = {}, { dueDefault = false } = {}) {
    const filter = {};
    if (query.status && (AREA_STATUSES[area] || []).includes(query.status)) {
        filter.status = [query.status];
    }
    if (CHECK_OPTIONS.includes(query.option)) {
        filter.checkOption = [query.option];
    }
    const urgency = effectiveUrgency(area, query, dueDefault);
    if (urgency === URGENCY_DUE) {
        filter.urgency = DUE_URGENCIES;
    } else if (urgency) {
        filter.urgency = [urgency];
    }
    if (PAYMENT_HOLD_AREAS.includes(area) && PAYMENT_HOLD_VALUES.includes(query.paymentHold)) {
        filter.paymentHold = query.paymentHold === 'yes';
    }
    // Prüfstation aus Ordo (P3): nur bestimmte Prüfprofile bzw. Auffangstation (alle außer denen der anderen Prüfstationen)
    if (area === 'pruefung') {
        Object.assign(filter, profilesFilter(query.profiles));
    }

    return { page: pageOf(query), limit: PAGE_LIMIT, term: query.term || undefined, sort: activeSort(query), filter };
}

/** P1: Nach diesen Aktionen geht es (wenn eingeschaltet) zur nächsten Akte: Freigeben bzw. Fehlermeldung („Neue Daten nötig“). */
/**
 * Filter „Zahlung“ nur, wo er wirkt (Eingang, Archiv); im Eingang nur, wenn gerade etwas wartet oder er gesetzt ist (Q51).
 */
export function paymentHoldFilterShown(area, query = {}, paymentHoldCount = 0) {
    if (!PAYMENT_HOLD_AREAS.includes(area)) {
        return false;
    }

    return area !== 'eingang' || paymentHoldCount > 0 || !!query.paymentHold;
}

/**
 * Filtergruppen der Stationsleiste (Welle 5, DESIGN 7.30): Sortierung, Stand, Datencheck, Fälligkeit, Zahlung. Gibt Schlüssel
 * statt Texte zurück (`label`, `snippet` = Präfix der Werte), die Seite übersetzt. `value` = gewählter Wert bzw. null („Alle“).
 */
export function filterGroups(area, query = {}, { customerService = true, paymentHoldCount = 0 } = {}) {
    const groups = [{
        name: 'sort', label: 'ld-proba.queue.sortLabel', values: SORTS, snippet: 'ld-proba.queue.sort.',
        value: activeSort(query) === 'urgency' ? null : activeSort(query), all: 'ld-proba.queue.sort.urgency',
    }];
    const statuses = AREA_STATUSES[area] || [];
    if (statuses.length > 1) {
        groups.push({ name: 'status', label: 'ld-proba.queue.filter.status', values: statuses, snippet: 'ld-proba.status.',
            value: statuses.includes(query.status) ? query.status : null });
    }
    groups.push({ name: 'option', label: 'ld-proba.queue.filter.option', values: CHECK_OPTIONS, snippet: 'ld-proba.queue.checkOption.',
        value: CHECK_OPTIONS.includes(query.option) ? query.option : null });
    const urgencies = ['due'].concat(customerService || query.urgency === 'customer_service'
        ? URGENCIES
        : URGENCIES.filter((value) => value !== 'customer_service'));
    groups.push({ name: 'urgency', label: 'ld-proba.queue.filter.urgency', values: urgencies, snippet: 'ld-proba.queue.urgency.',
        value: effectiveUrgency(area, query) });
    if (paymentHoldFilterShown(area, query, paymentHoldCount)) {
        groups.push({
            name: 'paymentHold',
            label: 'ld-proba.queue.filter.paymentHold',
            help: 'ld-proba.queue.filter.paymentHoldHelp',
            values: PAYMENT_HOLD_VALUES,
            snippet: 'ld-proba.queue.paymentHold.',
            counts: area === 'eingang' ? { yes: paymentHoldCount } : null,
            value: PAYMENT_HOLD_VALUES.includes(query.paymentHold) ? query.paymentHold : null,
        });
    }

    return groups;
}

/** Gesetzte Filter (Sortierung abweichend von „Dringlichkeit“ zählt mit, damit nichts verdeckt wirkt) */
export function activeFilters(groups) {
    return groups.filter((group) => group.value);
}

/** Adress-Änderung für „Zurücksetzen“: alle Filter und die Sortierung zurück, Suchbegriff bleibt */
export const FILTER_RESET = { sort: null, status: null, option: null, urgency: null, paymentHold: null };

export const AUTO_NEXT_ACTIONS = ['approve', 'reject'];

/**
 * Nächste Akte nach einer Aktion (P1). `items` ist die neu geladene Liste mit demselben Filter und derselben
 * Sortierung, `previousIds` die Reihenfolge der Liste, aus der die Akte geöffnet wurde (leer bei direktem Aufruf).
 * Gesucht wird die erste Akte, die in der alten Liste hinter der bearbeiteten stand und noch offen ist; sonst die
 * oberste der neuen Liste. Die bearbeitete Akte selbst nie. null = nichts mehr zu tun.
 */
export function nextArtworkId(items, currentId, previousIds = []) {
    const open = (items || []).map((item) => item.artworkId).filter((id) => id && id !== currentId);
    if (!open.length) {
        return null;
    }
    const at = previousIds.indexOf(currentId);
    if (at >= 0) {
        const after = previousIds.slice(at + 1).find((id) => open.includes(id));
        if (after) {
            return after;
        }
    }

    return open[0];
}

const AUTO_NEXT_KEY = 'ld-proba.autoNext';

function autoNextKey(userId) {
    return userId ? `${AUTO_NEXT_KEY}.${userId}` : AUTO_NEXT_KEY;
}

/** Schalter „Automatisch weiter“ je Benutzer (Vorgabe an). Speicher kann fehlen oder werfen (privates Fenster). */
export function readAutoNext(storage, userId) {
    try {
        const value = storage?.getItem(autoNextKey(userId));

        return value === null || value === undefined ? true : value !== '0';
    } catch {
        return true;
    }
}

/** Schalter speichern; false, wenn der Speicher nicht geht (der Schalter gilt dann nur bis zum Neuladen). */
export function writeAutoNext(storage, userId, on) {
    try {
        storage.setItem(autoNextKey(userId), on ? '1' : '0');

        return true;
    } catch {
        return false;
    }
}

const ID = /^[0-9a-f]{32}$/;

/** Ü1: Einsprung `?order=<orderId>&lineItem=<lineItemId>` (lineItem optional); ungültige IDs zählen nicht. */
export function jumpQuery(query = {}) {
    const orderId = typeof query.order === 'string' && ID.test(query.order) ? query.order : null;
    const lineItemId = orderId && typeof query.lineItem === 'string' && ID.test(query.lineItem) ? query.lineItem : null;

    return { orderId, lineItemId };
}

/**
 * Ü1: Was der Einsprung öffnet. `hits` = Akten der Position (bzw. der Bestellung, wenn keine Position angegeben ist),
 * `orderHits` = Akten der ganzen Bestellung (nur nötig, wenn die Position keine Akte hat).
 * Genau ein Treffer → Akte; mehrere → Liste der Bestellung; die Position ohne Akte, die Bestellung aber mit → Liste
 * der Bestellung; gar nichts → leerer Zustand.
 */
export function jumpPlan(hits, orderHits = []) {
    if (hits.length === 1) {
        return { kind: 'file', artworkId: hits[0] };
    }
    if (hits.length > 1 || orderHits.length) {
        return { kind: 'list', artworkId: (hits[0] || orderHits[0]) };
    }

    return { kind: 'none' };
}

/** Adresse mit zusätzlichem Parameter (fileUrl der Akte kann schon ?part=… tragen) */
export function withParam(url, name, value) {
    return `${url}${String(url).includes('?') ? '&' : '?'}${name}=${encodeURIComponent(value)}`;
}

/** Admin-API 0.13: Download eines Teils; fileUrl des Teils, sonst die der Version mit ?part=<key> */
export function partFileUrl(file, part) {
    return part.fileUrl || withParam(file.fileUrl, 'part', part.key);
}

/** Teile einer Version (a, b …) sortiert, [] bei einer Datei */
export function partsOf(file) {
    return Array.isArray(file?.parts) ? [...file.parts].sort((a, b) => String(a.key).localeCompare(String(b.key))) : [];
}

/** Seiten eines Teils im zusammengeführten PDF, z. B. „3–4“ (pageOffset 2, pageCount 2); null ohne Seitenzahl */
export function partPages(part) {
    if (!part.pageCount) {
        return null;
    }
    const first = (part.pageOffset || 0) + 1;
    const last = first + part.pageCount - 1;

    return first === last ? String(first) : `${first}–${last}`;
}

/** Übergabe-Modus (Admin-API 0.13): merged, parts oder null (eine Datei bzw. Übergabe vor 0.13) */
export function handoverFileMode(handover) {
    if (handover?.fileMode) {
        return handover.fileMode;
    }

    return (handover?.files || []).some((file) => file.part) ? 'parts' : null;
}

/** Druckdateien einer Übergabe (ohne Auftragsblatt), nach Teil sortiert */
export function handoverArtworkFiles(handover) {
    return (handover?.files || [])
        .filter((file) => file.kind !== 'job_sheet')
        .sort((a, b) => String(a.part || '').localeCompare(String(b.part || '')));
}
