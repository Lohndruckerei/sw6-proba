/**
 * Mehrere Dateien je Position (Store-API 0.9 (1), Entscheidung p25-1 a „Zusammenführen“). Rein funktional.
 *
 * Bis `options.maxFiles` Dateien (fehlt das Feld: 1 = eine Datei wie bis 0.8, eine neue ersetzt die alte). Die Reihenfolge
 * der Liste ist die Reihenfolge der Teile a, b, c …; ihre Seiten zählen fortlaufend (Teil a Seiten 1–n, dann Teil b).
 * Mehr als ein Teil nur mit PDF (`PROBA__PARTS_PDF_ONLY`), zu viele Teile → `PROBA__TOO_MANY_FILES`.
 * Unterschiedliches Endformat der Teile = Fehler `files.size_mismatch` am abweichenden Teil (wie PartsCheck im Backend:
 * erste Seite, TrimBox, gedreht gleich, Toleranz 1 mm). Aufteilung, Bestätigungen und Antworten bleiben je
 * `uploadId` + Seite des Teils; nur die Anzeige zählt fortlaufend.
 */
import { validateFile } from './validate.js';

export const SIZE_RULE = 'files.size_mismatch';
export const SIZE_TOLERANCE_MM = 1;
/** Fehlercodes des Backends beim Anhängen (Vertrag 0.9) → Snippet unter ldProba.upload.error.* */
export const PART_ERRORS = {
    PROBA__TOO_MANY_FILES: 'tooMany', PROBA__PARTS_PDF_ONLY: 'partsPdfOnly', PROBA__ONE_FILE_ONLY: 'multiple',
};

/** Höchstzahl der Dateien je Position aus den Einstellungen; fehlt oder ungültig = 1. */
export function maxFilesOf(options) {
    const n = Math.trunc(Number(options?.maxFiles));
    return Number.isFinite(n) && n >= 1 ? Math.min(n, 26) : 1;
}

/** Schlüssel des Teils: 0 → a, 1 → b … */
export const partKey = (index) => String.fromCharCode(97 + index);
/** Für Kunden: Datei A, B … */
export const partLabel = (index) => partKey(index).toUpperCase();

/** Einträge, die als Teil zählen (alles außer abgelehnten Dateien, die nur mit ihrem Grund stehen bleiben). */
export function partEntries(entries) {
    return (entries || []).filter((e) => e.status !== 'rejected');
}

let seq = 0;
const nextId = () => `lp${Date.now().toString(36)}p${(seq++).toString(36)}`;

/**
 * Dateien an die Liste anhängen (maxFiles > 1). Ergebnis: { entries, added, tooMany }.
 * - Unterbrochener oder fehlgeschlagener Upload derselben Datei geht an seiner Stelle weiter (Wiederaufnehmen).
 * - Was über maxFiles hinausgeht, wird nicht übernommen (`tooMany` = Anzahl).
 * - Sind danach mehrere Teile da, wird jede neue Datei, die kein PDF ist, mit `partsPdfOnly` abgelehnt; ist schon ein
 *   Teil kein PDF, ebenso jede weitere Datei.
 */
export function addFiles(entries, files, options, { dataOption = null, idFn = nextId, sameFile = () => false } = {}) {
    const max = maxFilesOf(options);
    let list = [...(entries || [])];
    const added = [];
    let tooMany = 0;
    for (const file of files || []) {
        const resumable = list.find((e) => ['interrupted', 'failed'].includes(e.status) && e.resume && sameFile(e.resume, file));
        const v = validateFile(file, options, { dataOption });
        if (resumable && v.ok) {
            const entry = { ...resumable, file, status: 'queued', code: null, meta: { type: v.format.type } };
            list = list.map((e) => (e.id === resumable.id ? entry : e));
            added.push(entry);
            continue;
        }
        if (v.ok && partEntries(list).length >= max) { tooMany++; continue; }
        const entry = {
            id: idFn(), name: file.name, size: file.size, file,
            status: v.ok ? 'queued' : 'rejected', code: v.ok ? null : v.code, meta: v.ok ? { type: v.format.type } : v.meta,
            uploadId: null, loaded: 0, upload: null, resume: null,
        };
        list.push(entry);
        added.push(entry);
    }
    const ids = added.map((e) => e.id);
    const result = pdfOnly(list, ids);
    return { entries: result, added: result.filter((e) => ids.includes(e.id)), tooMany };
}

/** Typ eines Eintrags (Vorprüfung bzw. Upload). */
const typeOf = (e) => e.upload?.type || e.meta?.type || null;

/** Mehr als ein Teil, aber nicht alle PDF: die neu hinzugekommenen Nicht-PDF bzw. alle neuen ablehnen. */
function pdfOnly(list, newIds) {
    const parts = partEntries(list);
    if (parts.length < 2) return list;
    const oldNonPdf = parts.some((e) => !newIds.includes(e.id) && typeOf(e) !== 'pdf');
    return list.map((e) => {
        if (!newIds.includes(e.id) || e.status === 'rejected') return e;
        if (typeOf(e) === 'pdf' && !oldNonPdf) return e;
        return { ...e, status: 'rejected', code: 'partsPdfOnly', meta: {} };
    });
}

/** Eintrag um `delta` Plätze verschieben (−1 = nach oben, +1 = nach unten); außerhalb der Liste bleibt alles gleich. */
export function moveEntry(entries, id, delta) {
    const i = entries.findIndex((e) => e.id === id);
    const j = i + delta;
    if (i < 0 || j < 0 || j >= entries.length) return entries;
    const next = [...entries];
    [next[i], next[j]] = [next[j], next[i]];
    return next;
}

/** Seitenzahl eines Teils (fertiger Upload), sonst null. */
const pagesOf = (e) => {
    const n = Number(e?.upload?.pageCount ?? e?.upload?.pages?.total ?? (e?.upload?.pageList || []).length);
    return Number.isFinite(n) && n > 0 ? n : null;
};

/**
 * Teile in Reihenfolge: [{ id, index, key, label, pageCount, pageOffset, firstPage, lastPage }] für alle Einträge, die als
 * Teil zählen. pageOffset = Seiten der Teile davor (unbekannte Seitenzahl zählt wie im Backend als 1).
 */
export function partsOf(entries) {
    let offset = 0;
    return partEntries(entries).map((e, index) => {
        const pageCount = pagesOf(e);
        const part = { id: e.id, index, key: partKey(index), label: partLabel(index), pageCount, pageOffset: offset,
            firstPage: offset + 1, lastPage: offset + (pageCount || 1) };
        offset += pageCount || 1;
        return part;
    });
}

/** Teil eines Eintrags oder null (abgelehnte Datei bzw. nur ein Teil). */
export function partOf(entries, id) {
    const parts = partsOf(entries);
    return parts.length > 1 ? parts.find((p) => p.id === id) || null : null;
}

/** Endformat der ersten Seite (TrimBox) als [Breite, Höhe] in mm oder null. */
function trimOf(upload) {
    const p = (upload?.pageList || [])[0];
    const w = Number(p?.trimMm?.width);
    const h = Number(p?.trimMm?.height);
    return w > 0 && h > 0 ? [w, h] : null;
}

const sameSize = (a, b, tol) => (Math.abs(a[0] - b[0]) <= tol && Math.abs(a[1] - b[1]) <= tol)
    || (Math.abs(a[0] - b[1]) <= tol && Math.abs(a[1] - b[0]) <= tol);

/**
 * Teile mit anderem Endformat als Teil a: [{ id, key, value: {widthMm, heightMm}, expected }] (fertige Uploads, Reihenfolge
 * der Liste). Teile ohne lesbares Format zählen nicht; ohne Format von Teil a gibt es nichts zu vergleichen.
 */
export function sizeMismatches(entries, tolerance = SIZE_TOLERANCE_MM) {
    const done = partEntries(entries).filter((e) => e.status === 'done' && e.upload);
    if (done.length < 2) return [];
    const ref = trimOf(done[0].upload);
    if (!ref) return [];
    const keys = new Map(partsOf(entries).map((p) => [p.id, p.key]));
    return done.slice(1).flatMap((e) => {
        const size = trimOf(e.upload);
        if (!size || sameSize(size, ref, tolerance)) return [];
        return [{ id: e.id, key: keys.get(e.id), value: { widthMm: size[0], heightMm: size[1] }, expected: { widthMm: ref[0], heightMm: ref[1] } }];
    });
}

const ORDER = ['error', 'warning', 'not_checked', 'ok', 'skipped'];
const worst = (list) => list.slice().sort((a, b) => ORDER.indexOf(a) - ORDER.indexOf(b))[0] || null;

/** quickCheck mit genau diesem Ergebnis für files.size_mismatch (null = keins); Gesamtstand neu wie im Backend. */
export function withSizeResult(quickCheck, result) {
    const q = quickCheck || {};
    const results = (q.results || []).filter((r) => r?.key !== SIZE_RULE);
    if (result) results.push(result);
    const next = { ...q, results };
    if (q.skipped) return next;
    if (results.length || q.status) next.status = worst(results.map((r) => r.status || 'not_checked')) || 'ok';
    return next;
}

/**
 * Formatvergleich der Teile auf die Einträge anwenden: am abweichenden Teil ein Fehler `files.size_mismatch` (Text aus
 * `t`), sonst wird ein altes Ergebnis entfernt. Ein Ergebnis vom Backend (`serverResults`: uploadId → Ergebnis) hat
 * Vorrang, weil es dessen Wortlaut trägt.
 */
export function applySizeCheck(entries, t, serverResults = null) {
    const fmt = (n) => String(Math.round(n * 10) / 10).replace('.', ',');
    const byId = new Map(sizeMismatches(entries).map((m) => [m.id, m]));
    return entries.map((e) => {
        if (e.status !== 'done' || !e.upload) return e;
        const m = byId.get(e.id);
        const server = serverResults && e.upload.id ? serverResults[e.upload.id] : undefined;
        const had = (e.upload.quickCheck?.results || []).some((r) => r?.key === SIZE_RULE);
        if (!m && !had && !server) return e;
        const result = m ? (server || {
            key: SIZE_RULE, status: 'error', customerApproval: false,
            message: t('error.sizeMismatch', { part: m.key.toUpperCase(), width: fmt(m.value.widthMm), height: fmt(m.value.heightMm), expectedWidth: fmt(m.expected.widthMm), expectedHeight: fmt(m.expected.heightMm) }),
            fix: t('error.sizeMismatchFix'), value: { ...m.value, part: m.key }, expected: m.expected,
        }) : null;
        return { ...e, upload: { ...e.upload, quickCheck: withSizeResult(e.upload.quickCheck, result) } };
    });
}

/** Ergebnisse files.size_mismatch aus einer Antwort des Backends (cart/artwork item.uploads): uploadId → Ergebnis. */
export function serverSizeResults(item) {
    const out = {};
    for (const u of item?.uploads || []) {
        const r = (u.quickCheck?.results || []).find((x) => x?.key === SIZE_RULE);
        if (u.id && r) out[u.id] = r;
    }
    return out;
}

/** Snippet-Schlüssel zu einem Fehler des Backends beim Anhängen mehrerer Dateien, sonst null. */
export function partErrorKey(error) {
    const code = error?.code || error?.errors?.[0]?.code || null;
    return PART_ERRORS[code] ? `error.${PART_ERRORS[code]}` : null;
}

/**
 * Aufteilung über alle Teile (Seiten aus /quick-check mit allen uploadIds, `pages` über alle Dateien). Je Motiv eine Zeile
 * wie im Backend (PagesCheck): bei beidseitig die Vorderseiten 1, 3 … je Teil, die Seite danach im selben Teil ist die
 * Rückseite. Zeile: { uploadId, page (im Teil), back, motif, part, globalPage, globalBack, quantity }.
 * Mengen: gespeichert (distribution dieser Uploads) vor Vorschlag (pages.suggestion) vor leer.
 */
export function partsDistributionRows(entries, pages, saved = []) {
    const done = partEntries(entries).filter((e) => e.status === 'done' && e.upload?.id);
    const parts = new Map(partsOf(entries).map((p) => [p.id, p]));
    const ids = done.map((e) => e.upload.id);
    const mine = (saved || []).filter((r) => ids.includes(r.uploadId));
    const source = mine.length ? mine : (pages?.suggestion || []);
    const both = pages?.sides === 2;
    const rows = [];
    for (const e of done) {
        const part = parts.get(e.id);
        const count = part?.pageCount || 1;
        for (let page = 1; page <= count; page += both ? 2 : 1) {
            const back = both && page + 1 <= count ? page + 1 : null;
            const hit = source.find((r) => r.uploadId === e.upload.id && r.page === page);
            rows.push({
                uploadId: e.upload.id, page, back, motif: rows.length + 1, part: part?.label || 'A',
                globalPage: (part?.pageOffset || 0) + page, globalBack: back ? (part?.pageOffset || 0) + back : null,
                quantity: hit ? Math.max(0, Math.trunc(hit.quantity) || 0) : (mine.length ? 0 : null),
            });
        }
    }
    return rows;
}

/** Braucht die Position eine Aufteilung über die Teile? (Vorschlag oder freie Verteilung, mehr als ein Motiv) */
export function needsPartsDistribution(pages, rows) {
    return !!pages && (pages.mode === 'even' || pages.mode === 'manual') && (rows || []).length > 1;
}

/**
 * Antwort auf die Seitenfrage über alle Teile (Gesamt-`pages`): hängt an Teil a (`uploadIds[0]`), Form wie bisher
 * { uploadId, key, answer }; leer ohne Frage oder Antwort.
 */
export function partsAnswersPayload(firstUploadId, pages, answer) {
    const key = pages?.question?.key;
    return firstUploadId && key && answer ? [{ uploadId: firstUploadId, key, answer }] : [];
}

/** Gespeicherte Antwort auf die Gesamtfrage (an Teil a) oder null. */
export function savedPartsAnswer(firstUploadId, pages, answers = []) {
    const key = pages?.question?.key;
    if (!key) return null;
    return (answers || []).find((a) => a.uploadId === firstUploadId && a.key === key)?.answer || null;
}

/** Body-Teil für PATCH/attach: je Teil und Seite des Teils. */
export function partsDistributionPayload(rows) {
    return (rows || []).map((r) => ({ uploadId: r.uploadId, page: r.page, quantity: r.quantity || 0 }));
}

/**
 * Uploads der Warenkorbposition in der Reihenfolge der Teile aus /cart/artwork `items[].parts` (ab 0.9; null = eine
 * Datei, dann wie geliefert). Uploads ohne Teil kommen ans Ende.
 */
export function uploadsInPartOrder(item) {
    const uploads = item?.uploads || [];
    const parts = Array.isArray(item?.parts) ? item.parts : null;
    if (!parts?.length) return uploads;
    const rank = new Map(parts.map((p, i) => [p.uploadId, i]));
    return uploads.map((u, i) => [u, rank.has(u.id) ? rank.get(u.id) : parts.length + i]).sort((a, b) => a[1] - b[1]).map(([u]) => u);
}
