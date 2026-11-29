/**
 * Dateiliste einer Position (rein funktional). Jede gewählte Datei wird sofort vorgeprüft (validate.js); abgelehnte
 * bleiben mit Grund in der Liste, bis der Kunde sie entfernt – so sieht er, welche Datei nicht ging und warum.
 * Eintrag: { id, name, size, status: 'ready'|'rejected', code, meta, file }  (`file` = File-Objekt für den Upload, F1b)
 */
import { validateFile } from './validate.js';

let seq = 0;
const nextId = () => `lp${Date.now().toString(36)}${(seq++).toString(36)}`;

/** Dateien hinzufügen. Ergebnis: { entries, added: [...], rejected: [...] } (neue Liste, alte bleibt unverändert). */
export function addFiles(entries, files, options, { dataOption = null, idFn = nextId } = {}) {
    const next = [...entries];
    const added = [];
    const rejected = [];
    for (const file of Array.from(files || [])) {
        const existing = next.filter((e) => e.status === 'ready');
        const v = validateFile(file, options, { dataOption, existing });
        const entry = {
            id: idFn(), name: file.name, size: file.size, file,
            status: v.ok ? 'ready' : 'rejected', code: v.ok ? null : v.code, meta: v.ok ? { type: v.format.type } : v.meta,
        };
        next.push(entry);
        (v.ok ? added : rejected).push(entry);
    }
    return { entries: next, added, rejected };
}

export function removeEntry(entries, id) {
    return entries.filter((e) => e.id !== id);
}

/** Dateien, die hochgeladen werden können. */
export function readyEntries(entries) {
    return entries.filter((e) => e.status === 'ready');
}
