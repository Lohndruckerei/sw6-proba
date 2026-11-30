/**
 * Schneidlinie bei Freiformschnitt (F8, KONZEPT S7, V3; upload.schema.json → cutContour, Payload cutContourColor).
 * Rein funktional. status: found (erkannt, nichts zu tun), choose (mehrere/unklare Volltonfarben → Kunde wählt),
 * missing (keine Schneidlinie → neue Datei nötig, Anleitung). Das Backend sperrt das Bestellen bei choose ohne Wahl.
 */
export const NONE = '__none__';

/** Muss der Kunde die Konturfarbe wählen? */
export function needsContourChoice(upload) {
    const c = upload?.cutContour;
    return c?.status === 'choose' && Array.isArray(c.candidates) && c.candidates.length > 0;
}

/** Fehlt die Schneidlinie ganz? */
export function contourMissing(upload) {
    return upload?.cutContour?.status === 'missing';
}

/** Gespeicherte Wahl (nur, wenn sie eine der gefundenen Farben ist). */
export function savedContour(upload, color) {
    return needsContourChoice(upload) && upload.cutContour.candidates.includes(color) ? color : null;
}

/** Fehlt noch die Wahl? (sperrt das Bestellen) */
export function contourOpen(entry) {
    return entry?.status === 'done' && needsContourChoice(entry.upload) && !savedContour(entry.upload, entry.contour);
}
