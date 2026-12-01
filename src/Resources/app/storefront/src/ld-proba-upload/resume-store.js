/**
 * Merkt sich einen unterbrochenen Upload je Position im Browser (localStorage), damit er nach Neuladen oder
 * Verbindungsabbruch weitergehen kann (F1c, U7). Nur Komfort für diesen Browser: fehlt der Speicher (privates
 * Fenster, gesperrt), geht der Upload eben von vorn los.
 *
 * Browser geben nach dem Neuladen keinen Zugriff mehr auf die Datei; der Kunde wählt sie erneut. Erkannt wird sie an
 * Name, Größe und Änderungsdatum. Gespeichert werden nur Verwaltungsdaten, nie Dateiinhalt.
 *
 * Eintrag: { uploadId, name, size, lastModified, chunkSize, chunks, done: [Indizes], savedAt }
 */
export const STORAGE_KEY = 'ldProbaUploadResume';
/** Wie lange ein gemerkter Upload gilt; das Backend löscht nicht bestellte Uploads nach 30 Tagen (KONZEPT 3.1). */
export const MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000;

/** Schlüssel einer Stelle aus dem Ziel (z. B. { lineItemId }); ohne Ziel kein Merken. */
export function targetKey(target) {
    if (!target || typeof target !== 'object') return null;
    if (target.lineItemId) return `lineItem:${target.lineItemId}`;
    if (target.productId) return `product:${target.productId}`;
    if (target.linkToken) return `link:${target.linkToken}`;
    if (target.approvalToken) return `approval:${target.approvalToken}`;
    if (target.orderLineItemId) return `order-line:${target.orderLineItemId}`;
    return null;
}

function readAll(storage) {
    try {
        const raw = storage?.getItem(STORAGE_KEY);
        const data = raw ? JSON.parse(raw) : {};
        return data && typeof data === 'object' ? data : {};
    } catch (e) {
        return {};
    }
}

function writeAll(storage, data) {
    try {
        if (Object.keys(data).length) storage?.setItem(STORAGE_KEY, JSON.stringify(data));
        else storage?.removeItem(STORAGE_KEY);
    } catch (e) { /* Speicher nicht verfügbar */ }
}

export function createResumeStore(storage, { now = () => Date.now(), maxAgeMs = MAX_AGE_MS } = {}) {
    return {
        /** Gemerkter Stand der Stelle oder null (abgelaufene werden dabei entfernt). */
        get(key) {
            if (!key) return null;
            const all = readAll(storage);
            const entry = all[key];
            if (!entry) return null;
            if (!entry.uploadId || !(entry.size > 0) || now() - (entry.savedAt || 0) > maxAgeMs) {
                delete all[key];
                writeAll(storage, all);
                return null;
            }
            return entry;
        },
        set(key, entry) {
            if (!key) return;
            const all = readAll(storage);
            all[key] = { ...entry, done: [...new Set(entry.done || [])].sort((a, b) => a - b), savedAt: now() };
            writeAll(storage, all);
        },
        /** Ein angekommenes Teilstück nachtragen. */
        addDone(key, index) {
            const entry = this.get(key);
            if (entry) this.set(key, { ...entry, done: [...entry.done, index] });
        },
        clear(key) {
            if (!key) return;
            const all = readAll(storage);
            if (!(key in all)) return;
            delete all[key];
            writeAll(storage, all);
        },
    };
}

/** Ist `file` dieselbe Datei wie die gemerkte? */
export function sameFile(entry, file) {
    if (!entry || !file) return false;
    const lm = entry.lastModified ?? null;
    return entry.name === file.name && entry.size === file.size && (lm === null || !file.lastModified || lm === file.lastModified);
}
