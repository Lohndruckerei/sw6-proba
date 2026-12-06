/**
 * Nachbestellung „Dieselben Druckdaten“ (Store-API 0.8.4, cart-artwork.schema.json → state reuse, item.reuse).
 * Rein funktional.
 *
 * Liefert /ld-proba/cart/artwork für eine Position `state: reuse` mit `reuse` {sourceOrderNumber, sourceLineItemId,
 * fileName, versionNumber}, übernimmt Proba beim Bestellabschluss die freigegebene Datei der alten Position. Der
 * Druckdaten-Block zeigt dann statt der Pflichtfrage nach dem Lieferweg und der Ablagefläche nur einen Hinweis; die
 * Position sperrt das Bestellen nicht. Einen Weg „doch neue Daten liefern“ sieht der Vertrag nicht vor.
 *
 * Ist `reuse` null (Quellposition fremd oder ohne freigegebene Daten), ist alles wie ohne Nachbestellung; der
 * `reminder` des Backends erklärt dann, warum neu geliefert werden muss. Ob die Position überhaupt als Nachbestellung
 * mit „Dieselben Druckdaten“ angelegt wurde, sagt das Payload `ldPartnerportalReorder.artwork` (Twig-Option `reorder`).
 */

/** Übernahme-Angaben der Position oder null, wenn die Position nicht übernommen wird. */
export function reuseOf(item) {
    if (item?.state !== 'reuse') return null;
    const r = item.reuse;
    if (!r || typeof r !== 'object' || !r.sourceOrderNumber) return null;
    return {
        sourceOrderNumber: String(r.sourceOrderNumber),
        fileName: r.fileName ? String(r.fileName) : '',
        versionNumber: Number.isInteger(r.versionNumber) ? r.versionNumber : null,
    };
}

/**
 * Hinweis, warum bei einer Nachbestellung mit „Dieselben Druckdaten“ doch neue Daten nötig sind (reminder vom
 * Backend), oder null. `reorder` = Wert von `ldPartnerportalReorder.artwork` der Position ('reuse'|'new'|null).
 */
export function reuseFallbackReminder(item, reorder) {
    if (reorder !== 'reuse' || !item || reuseOf(item)) return null;
    return item.reminder ? String(item.reminder) : null;
}
