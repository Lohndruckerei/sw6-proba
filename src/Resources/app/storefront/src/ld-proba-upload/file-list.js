/**
 * Datei einer Position (rein funktional). **Je Position genau eine Datei** (mehrseitige PDF möglich, Entscheidung
 * 2026-11-30); eine neu gewählte Datei ersetzt die bisherige. Die Liste hat deshalb höchstens einen Eintrag, bleibt
 * aber eine Liste, damit Anzeige und `uploadIds` (Vertrag) gleich bleiben.
 * Jede gewählte Datei wird sofort vorgeprüft (validate.js); eine abgelehnte bleibt mit Grund stehen, bis der Kunde
 * eine andere wählt oder sie entfernt.
 *
 * Eintrag: { id, name, size, status, code, meta, file, uploadId, loaded, upload, resume }
 *   status: queued (wartet) → uploading → done | failed;  rejected = Vorprüfung nicht bestanden (bleibt so);
 *           interrupted = nach Neuladen gemerkter, unfertiger Upload ohne Datei (Kunde wählt sie erneut)
 *   file   = File-Objekt für den Upload, loaded = übertragene Bytes, upload = Antwort von complete (upload.schema.json)
 *   resume = { uploadId, chunkSize, chunks, done, name, size, lastModified } zum Wiederaufnehmen (F1c)
 */
import { distributionRows, savedAnswer } from './distribution.js';
import { savedContour } from './contour.js';
import { sameFile } from './resume-store.js';
import { validateFile } from './validate.js';

let seq = 0;
const nextId = () => `lp${Date.now().toString(36)}${(seq++).toString(36)}`;

/**
 * Datei für die Position setzen. Ergebnis: { entries, entry, replaced, resumed } – `replaced` ist der bisherige
 * Eintrag (laufender Upload abbrechen, fertiger beim Backend verwerfen) oder null.
 * Ist der bisherige Eintrag ein unterbrochener oder fehlgeschlagener Upload derselben Datei, geht es dort weiter
 * (`resumed: true`, nichts wird verworfen).
 */
export function setFile(entries, file, options, { dataOption = null, idFn = nextId } = {}) {
    const v = validateFile(file, options, { dataOption });
    const prev = entries[0] || null;
    const resumed = v.ok && !!prev?.resume && ['interrupted', 'failed'].includes(prev.status) && sameFile(prev.resume, file);
    const entry = {
        id: idFn(), name: file.name, size: file.size, file,
        status: v.ok ? 'queued' : 'rejected', code: v.ok ? null : v.code, meta: v.ok ? { type: v.format.type } : v.meta,
        uploadId: resumed ? prev.resume.uploadId : null, loaded: resumed ? prev.loaded : 0, upload: null,
        resume: resumed ? prev.resume : null,
    };
    return { entries: [entry], entry, replaced: resumed ? null : prev, resumed };
}

/**
 * Eintrag für eine schon an der Position hängende Datei (nach Neuladen aus /cart/artwork → uploads), mit den
 * gespeicherten Bestätigungen (artwork.acknowledgements) dieser Datei.
 */
export function uploadedEntry(upload, acknowledgements = [], { idFn = nextId, distribution = [], answers = [], cutContourColor = null } = {}) {
    const savedRows = (distribution || []).filter((r) => r.uploadId === upload.id);
    return {
        id: idFn(), name: upload.fileName, size: upload.size, file: null,
        status: 'done', code: null, meta: { type: upload.type }, uploadId: upload.id, loaded: upload.size, upload,
        resume: null, acks: acknowledgements.filter((a) => a.uploadId === upload.id).map((a) => a.key),
        // „Angegebenes Format beibehalten“ steht an der Position: auch nach dem Neuladen so zeigen
        formatKept: acknowledgements.some((a) => a.uploadId === upload.id && a.key === 'format.size'),
        ...pagesState(upload, savedRows, answers),
        contour: savedContour(upload, cutContourColor),
    };
}

/** Aufteilung und Antwort einer fertigen Datei (F7): Zeilen, gespeicherter Stand, Antwort. */
export function pagesState(upload, savedRows = [], answers = []) {
    const distRows = distributionRows(upload, savedRows);
    return { distRows, distSaved: savedRows.length ? distRows : null, distDirty: false, answer: savedAnswer(upload, answers) };
}

/** Antworten aller fertigen Dateien für den Payload (answers). */
export function answersPayload(entries) {
    return entries.filter((e) => e.status === 'done' && e.upload?.id && e.answer && e.upload.pages?.question)
        .map((e) => ({ uploadId: e.upload.id, key: e.upload.pages.question.key, answer: e.answer }));
}

/** Eintrag für einen gemerkten, unterbrochenen Upload (nach Neuladen, ohne Datei). */
export function restoredEntry(stored, loaded, { idFn = nextId } = {}) {
    return {
        id: idFn(), name: stored.name, size: stored.size, file: null,
        status: 'interrupted', code: null, meta: {}, uploadId: stored.uploadId, loaded, upload: null,
        resume: { ...stored },
    };
}

export function removeEntry(entries, id) {
    return entries.filter((e) => e.id !== id);
}

export function updateEntry(entries, id, patch) {
    return entries.map((e) => (e.id === id ? { ...e, ...patch } : e));
}

/** Nächste wartende Datei, null wenn keine. */
export function nextQueued(entries) {
    return entries.find((e) => e.status === 'queued') || null;
}

/** ID der fertig hochgeladenen Datei als Liste – geht als `uploadIds` an die Position (Vertrag). */
export function uploadIds(entries) {
    return entries.filter((e) => e.status === 'done' && e.upload?.id).map((e) => e.upload.id);
}

/** Fortschritt in ganzen Prozent (0–100). */
export function percent(entry) {
    if (entry.status === 'done') return 100;
    if (!(entry.size > 0)) return 0;
    return Math.min(100, Math.floor((entry.loaded / entry.size) * 100));
}
