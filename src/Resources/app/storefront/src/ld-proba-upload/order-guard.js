/**
 * Bestellsperre (F4, KONZEPT U6, S9, Q1): Welche Positionen verhindern das Bestellen und warum?
 * Grundlage ist /ld-proba/cart/artwork (cart-artwork.schema.json). Das Backend sperrt zusätzlich serverseitig
 * (Warenkorb-Fehler `ld-proba-artwork-missing`); das Frontend zeigt nur früh und verständlich, was fehlt.
 * Rein funktional.
 *
 * Positionen mit `state: reuse` (Nachbestellung mit übernommenen Druckdaten, Vertrag 0.8.4) sperren nie.
 *
 * Gründe: choice (Lieferweg fehlt), approval (Hinweis nicht bestätigt), question (Frage zur Datei offen),
 *         contour (Konturfarbe bei Freiformschnitt nicht gewählt),
 *         other (Backend meldet canOrder: false ohne erkennbaren Grund).
 */

/**
 * Offene Fragen zu den Seiten (pages.question) ohne Antwort in artwork.answers.
 * Mehrere Dateien (Store-API 0.9, `parts`, Kern kern/seitenfrage-teile): Die Gesamtfrage steht nur an Teil a
 * (`parts[0].uploadId`), die Antwort ebenso; Fragen an anderen Teilen zählen nicht.
 */
export function openQuestions(item) {
    const answers = item?.artwork?.answers || [];
    const first = Array.isArray(item?.parts) && item.parts.length > 1 ? item.parts[0].uploadId : null;
    return (item?.uploads || []).filter((u) => (!first || u.id === first) && u.pages?.question)
        .filter((u) => !answers.some((a) => a.uploadId === u.id && a.key === u.pages.question.key))
        .map((u) => ({ uploadId: u.id, key: u.pages.question.key, text: u.pages.question.text }));
}

/** Grund, warum eine Position das Bestellen sperrt, oder null. */
export function blockReason(item) {
    if (!item || item.requiresArtwork === false) return null;
    // Nachbestellung „Dieselben Druckdaten“ (0.8.4): Daten werden übernommen, nichts zu tun
    if (item.state === 'reuse') return null;
    if (item.state === 'choice_missing') return 'choice';
    if (item.state === 'approval_missing' || (item.openApprovals || []).length) return 'approval';
    if (openQuestions(item).length) return 'question';
    const contour = (item.uploads || []).some((u) => u.cutContour?.status === 'choose') && !item.artwork?.cutContourColor;
    if (contour) return 'contour';
    return null;
}

/**
 * Sperrende Positionen. `lineItems` = Positionen der Seite [{ id, label }] (Reihenfolge und Bezeichnung wie im
 * Warenkorb). `assumeMissing`: Positionen ohne Eintrag in der Antwort gelten als „Lieferweg fehlt“ (Testbetrieb,
 * dort kennt der Fake-Client nur bearbeitete Positionen).
 * Ergebnis: { canOrder, blockers: [{ lineItemId, label, reason, reminder }] }
 */
export function evaluate(cart, { lineItems = [], assumeMissing = false } = {}) {
    const items = cart?.items || [];
    const byId = new Map(items.map((i) => [i.lineItemId, i]));
    const order = lineItems.length ? lineItems.map((l) => l.id) : items.map((i) => i.lineItemId);
    for (const i of items) if (!order.includes(i.lineItemId)) order.push(i.lineItemId);
    const labels = new Map(lineItems.map((l) => [l.id, l.label]));

    const blockers = [];
    for (const id of order) {
        const item = byId.get(id) || (assumeMissing && labels.has(id) ? { lineItemId: id, requiresArtwork: true, state: 'choice_missing' } : null);
        const reason = blockReason(item);
        if (reason) blockers.push({ lineItemId: id, label: labels.get(id) || item.label || '', reason, reminder: item.reminder || null });
    }
    if (cart && cart.canOrder === false && !blockers.length) {
        blockers.push({ lineItemId: null, label: '', reason: 'other', reminder: null });
    }
    return { canOrder: blockers.length === 0, blockers };
}

/** Anker der Position auf der Seite (gesetzt im Twig-Template der Warenkorbposition). */
export const anchorId = (lineItemId) => `lp-line-${lineItemId}`;
