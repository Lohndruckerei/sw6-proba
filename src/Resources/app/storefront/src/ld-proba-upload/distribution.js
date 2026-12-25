/**
 * Aufteilung mehrseitiger Daten auf die Stückzahl und Fragen zu den Seiten (F7, KONZEPT M1–M5, Q6).
 * Rein funktional. Grundlage: upload.pages (upload.schema.json), gespeichert an der Position als
 * `distribution` [{ uploadId, page, quantity }] und `answers` [{ uploadId, key, answer }] (line-item-artwork.schema.json).
 *
 * Modus: match (Seiten = Motive, nichts zu tun), single (eine Seite für alle), even (Vorschlag zum Bestätigen),
 * manual (Kunde verteilt selbst), ask (Unstimmigkeit, Kunde beantwortet `question`).
 *
 * Beidseitig (pages.sides = 2, Entscheidung 2026-11-30): Seite 1 + 2, 3 + 4 … sind je ein Motiv (Vorder- und
 * Rückseite). Aufgeteilt wird nur auf die Vorderseiten (page 1, 3, …), die Summe ist die Stückzahl; eine Zeile für
 * eine Rückseite lehnt das Backend ab (PROBA__DISTRIBUTION_INVALID).
 */

/** Seiten je Motiv (1 = einseitig, 2 = Vorder- und Rückseite). */
export function sidesOf(pages) {
    return pages?.sides === 2 ? 2 : 1;
}

/** Motive der Datei: [{ motif, page (Vorderseite), back (Rückseite oder null) }]. */
export function motifsOf(pages, totalPages) {
    const total = Math.max(1, totalPages || 1);
    const sides = sidesOf(pages);
    const list = [];
    for (let page = 1, motif = 1; page <= total; page += sides, motif++) {
        list.push({ motif, page, back: sides === 2 && page + 1 <= total ? page + 1 : null });
    }
    return list;
}

/** Braucht die Datei eine Aufteilung durch den Kunden? */
export function needsDistribution(pages) {
    return !!pages && (pages.mode === 'even' || pages.mode === 'manual') && motifsOf(pages, pages.total).length > 1;
}

/**
 * Gibt es beim Aufteilen etwas zu entscheiden? Nicht, wenn die Stückzahl nicht für jedes Motiv reicht (z. B. 1 Stück,
 * 2 Seiten): dann bleibt die Aufteilung in der kompakten Zeile eingeklappt (Benutzer 25.12.).
 */
export function splitDecidable(pages) {
    return !!pages && pages.quantity >= motifsOf(pages, pages.total).length;
}

/** Offene oder beantwortete Frage zu den Seiten. */
export function pagesQuestion(pages) {
    return pages?.question && Array.isArray(pages.question.answers) && pages.question.answers.length ? pages.question : null;
}

/**
 * Zeilen der Aufteilung je Motiv: gespeichert (distribution dieser Datei) vor Vorschlag (suggestion) vor leer.
 * Ergebnis: [{ page, back, motif, quantity }] – page ist die (Vorder-)Seite, die das Backend erwartet.
 */
export function distributionRows(upload, saved = []) {
    const pages = upload?.pages || {};
    const total = Math.max(1, pages.total || upload?.pageCount || 1);
    const mine = (saved || []).filter((r) => r.uploadId === upload?.id);
    const source = mine.length ? mine : (pages.suggestion || []).filter((r) => !r.uploadId || r.uploadId === upload?.id);
    return motifsOf(pages, total).map(({ motif, page, back }) => {
        const hit = source.find((r) => r.page === page);
        return { page, back, motif, quantity: hit ? Math.max(0, Math.trunc(hit.quantity) || 0) : (mine.length ? 0 : null) };
    });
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
