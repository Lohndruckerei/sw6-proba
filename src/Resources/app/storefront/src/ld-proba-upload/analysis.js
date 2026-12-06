/**
 * Gezählte Konturen einer Datei (F20, Vertrag 0.8/0.8.2, Mensura I8 b): Bohrungen für den Preis in Mensura.
 * Rein funktional, ohne DOM.
 *
 * Ereignis an Mensura: `ldProba:analysis` auf document, detail { productId, lineItemId, uploadId, contours }
 * (contours wie upload.schema.json → contours, null = nicht ausgewertet bzw. keine Datei mehr). Im Konfigurator und im
 * Warenkorb. Fragt Mensura nach (`ldMensura:analysisRequest` { productId }), sendet der Baustein dieses Produkts den
 * zuletzt gesendeten Stand erneut (analysisReply, wie beim previewRequest).
 *
 * Im Warenkorb gilt `contours` der Position (Payload ldProba.contours, mit den Sollwerten der Position bewertet), solange
 * sie zur angezeigten Datei gehört; sonst die Werte der Datei.
 */
export const PROBA_ANALYSIS = 'ldProba:analysis';
export const MENSURA_ANALYSIS_REQUEST = 'ldMensura:analysisRequest';

/** contours der Position, wenn sie zur Datei gehört (artwork.uploadIds[0] = uploadId), sonst null. */
export function lineContours(artwork, uploadId) {
    if (!artwork || !uploadId || !('contours' in artwork)) return null;
    return (artwork.uploadIds || [])[0] === uploadId ? (artwork.contours ?? null) : null;
}

/** Detail für `ldProba:analysis`; ohne Datei uploadId und contours null. */
export function analysisDetail(upload, { productId = null, lineItemId = null, artwork = null } = {}) {
    const uploadId = upload?.id || null;
    if (!uploadId) return { productId, lineItemId, uploadId: null, contours: null };
    const own = lineContours(artwork, uploadId);
    return { productId, lineItemId, uploadId, contours: own ?? upload.contours ?? null };
}

/** Antwort auf ldMensura:analysisRequest: der zuletzt gesendete detail; null = Anfrage gilt einem anderen Produkt. */
export function analysisReply(request, { productId = null, lineItemId = null, last = null } = {}) {
    const wanted = request?.productId || null;
    if (wanted && productId && wanted !== productId) return null;
    return last ? { ...last } : { productId, lineItemId, uploadId: null, contours: null };
}

/**
 * Bohrungen je Motiv aus contours.hole.pages[] {page, motif, count} wie im Backend (ContourCheck::motifCounts):
 * je Motiv die höchste Zahl, Seiten ohne Motiv (Rückseite bei 4/4) zählen nicht; ohne motif-Angabe die Reihenfolge.
 * → [{ motif, count }] (count null = nicht sicher gezählt), sortiert nach Motiv.
 */
export function holeMotifs(contours) {
    const pages = (contours?.hole?.pages || []).filter((p) => p && typeof p === 'object');
    const withMotif = pages.some((p) => 'motif' in p);
    const byMotif = new Map();
    pages.forEach((p, i) => {
        const motif = withMotif ? p.motif : i + 1;
        if (!Number.isInteger(+motif) || +motif < 1 || motif === null) return;
        const count = p.count === null || p.count === undefined || !Number.isFinite(+p.count) ? null : +p.count;
        const before = byMotif.has(+motif) ? byMotif.get(+motif) : undefined;
        byMotif.set(+motif, before === undefined ? count : (before === null || count === null ? null : Math.max(before, count)));
    });
    return [...byMotif.entries()].sort((a, b) => a[0] - b[0]).map(([motif, count]) => ({ motif, count }));
}
