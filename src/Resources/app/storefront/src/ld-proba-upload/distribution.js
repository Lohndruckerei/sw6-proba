/**
 * Aufteilung mehrseitiger Daten auf die Stückzahl und Fragen zu den Seiten (F7, KONZEPT M1–M5, Q6).
 * Rein funktional. Grundlage: upload.pages (upload.schema.json), gespeichert an der Position als
 * `distribution` [{ uploadId, page, quantity }] und `answers` [{ uploadId, key, answer }] (line-item-artwork.schema.json).
 *
 * Modus: match (Seiten = Motive, nichts zu tun), single (eine Seite für alle), even (Vorschlag zum Bestätigen),
 * manual (Kunde verteilt selbst), ask (Unstimmigkeit, Kunde beantwortet `question`).
 */

/** Braucht die Datei eine Aufteilung durch den Kunden? */
export function needsDistribution(pages) {
    return !!pages && (pages.mode === 'even' || pages.mode === 'manual') && (pages.total || 0) > 1;
}

/** Offene oder beantwortete Frage zu den Seiten. */
export function pagesQuestion(pages) {
    return pages?.question && Array.isArray(pages.question.answers) && pages.question.answers.length ? pages.question : null;
}

/**
 * Zeilen der Aufteilung je Seite: gespeichert (distribution dieser Datei) vor Vorschlag (suggestion) vor leer.
 * Ergebnis: [{ page, quantity }] für alle Seiten 1..total.
 */
export function distributionRows(upload, saved = []) {
    const pages = upload?.pages || {};
    const total = Math.max(1, pages.total || upload?.pageCount || 1);
    const mine = (saved || []).filter((r) => r.uploadId === upload?.id);
    const source = mine.length ? mine : (pages.suggestion || []).filter((r) => !r.uploadId || r.uploadId === upload?.id);
    const rows = [];
    for (let page = 1; page <= total; page++) {
        const hit = source.find((r) => r.page === page);
        rows.push({ page, quantity: hit ? Math.max(0, Math.trunc(hit.quantity) || 0) : (mine.length ? 0 : null) });
    }
    return rows;
}

/** Eingabe in eine ganze Zahl ≥ 0 umwandeln; leer/ungültig = null. */
export function parseQuantity(value) {
    const s = String(value ?? '').trim();
    if (!/^\d+$/.test(s)) return null;
    return parseInt(s, 10);
}

/** Summe, Soll und ob gespeichert werden kann. */
export function distributionStatus(rows, quantity) {
    const empty = rows.some((r) => r.quantity === null);
    const sum = rows.reduce((n, r) => n + (r.quantity || 0), 0);
    const diff = quantity - sum;
    return { sum, quantity, diff, empty, valid: !empty && diff === 0 };
}

/** Body-Teil für PATCH (distribution) zu einer Datei. */
export function distributionPayload(uploadId, rows) {
    return rows.map((r) => ({ uploadId, page: r.page, quantity: r.quantity || 0 }));
}

/** Gespeicherte Antwort auf die Frage dieser Datei oder null. */
export function savedAnswer(upload, answers = []) {
    const q = pagesQuestion(upload?.pages);
    if (!q) return null;
    return (answers || []).find((a) => a.uploadId === upload.id && a.key === q.key)?.answer || null;
}

/** Gleiche Aufteilung? (für „gespeichert“) */
export function sameRows(a, b) {
    return JSON.stringify((a || []).map((r) => [r.page, r.quantity])) === JSON.stringify((b || []).map((r) => [r.page, r.quantity]));
}
