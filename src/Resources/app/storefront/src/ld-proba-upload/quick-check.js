/**
 * Auswertung der Schnellprüfung einer Datei (F2, KONZEPT S1–S5, S8, S9; upload.schema.json → quickCheck).
 * Rein funktional. Die Texte (`message`, `fix`) kommen fertig vom Backend in der Sprache des Kontexts.
 */

/** Reihenfolge: Wichtiges zuerst. */
const ORDER = { error: 0, warning: 1, not_checked: 2, skipped: 3, ok: 4 };

/**
 * Ergebnisse aufteilen: `attention` (Fehler, Hinweise, später geprüft – in dieser Reihenfolge, sonst wie geliefert)
 * und `ok` (in Ordnung bzw. übersprungen).
 */
export function groupResults(upload) {
    const results = upload?.quickCheck?.results || [];
    const indexed = results.map((r, i) => ({ r, i }));
    const attention = indexed.filter(({ r }) => ['error', 'warning', 'not_checked'].includes(r.status))
        .sort((a, b) => (ORDER[a.r.status] - ORDER[b.r.status]) || (a.i - b.i)).map(({ r }) => r);
    const ok = results.filter((r) => !['error', 'warning', 'not_checked'].includes(r.status));
    return { attention, ok };
}

/** Gesamtergebnis; ohne Angabe aus den Einzelergebnissen (schlechtestes). */
export function overallStatus(upload) {
    const q = upload?.quickCheck;
    if (!q) return null;
    if (q.skipped) return 'skipped';
    if (q.status) return q.status;
    const worst = (q.results || []).map((r) => r.status).sort((a, b) => ORDER[a] - ORDER[b])[0];
    return worst || 'ok';
}

/**
 * Konfigurator ohne bekannte Konfiguration (N27): Die Prüfung lief ohne Sollformat, also nie „Alles in Ordnung“,
 * sondern der Punkt „Format noch nicht geprüft“. Die nächste Nachprüfung ersetzt ihn.
 */
export function withUnknownFormat(upload, message) {
    const q = upload?.quickCheck;
    const results = q?.results || [];
    if (!results.length || q.skipped || q.status === 'skipped' || results.some((r) => r.key.startsWith('format.'))) return upload;
    const next = [...results, { key: 'format.size', status: 'not_checked', message, customerApproval: false, unknown: true }];
    const status = next.map((r) => r.status).sort((a, b) => ORDER[a] - ORDER[b])[0];
    return { ...upload, quickCheck: { ...q, status, results: next } };
}

export function formatUnknown(upload) {
    return (upload?.quickCheck?.results || []).some((r) => r.unknown);
}

/**
 * Sicht des Kunden auf eine Datei: Nach „Angegebenes Format beibehalten“ sind die Format-Punkte ein Hinweis, kein Fehler
 * (wie KeptFormat auf dem Server). Das gespeicherte Prüfergebnis bleibt unverändert.
 */
export function shownUpload(entry) {
    const upload = entry?.upload;
    const results = upload?.quickCheck?.results || [];
    if (!entry?.formatKept || !results.some((r) => r.key === 'format.size')) return upload;
    let changed = false;
    const shown = results.map((r) => {
        if (!['format.size', 'format.ratio'].includes(r.key) || !['error', 'warning'].includes(r.status)) return r;
        changed = true;
        const { fix, ...rest } = r;
        return { ...rest, status: 'warning', kept: true };
    });
    if (!changed) return upload;
    const status = shown.map((r) => r.status).sort((a, b) => ORDER[a] - ORDER[b])[0];
    return { ...upload, quickCheck: { ...upload.quickCheck, status, results: shown } };
}

/** Schlüssel der Hinweise, die der Kunde ausdrücklich bestätigen muss (S9). */
export function approvalKeys(upload) {
    return (upload?.quickCheck?.results || []).filter((r) => r.customerApproval).map((r) => r.key);
}

/**
 * Schlüssel, deren Bestätigung an der Position gespeichert wird: alle bestätigungspflichtigen und `format.size`
 * („Angegebenes Format beibehalten“, G-24; sperrt nichts, ist aber eine bewusste Entscheidung für die Druckvorstufe).
 */
export function storableKeys(results) {
    return (results || []).filter((r) => r.customerApproval || r.key === 'format.size').map((r) => r.key);
}

/** Noch nicht bestätigte Hinweise eines Eintrags (acks = Liste bestätigter Schlüssel). */
export function openApprovals(entry) {
    const acks = entry?.acks || [];
    return approvalKeys(entry?.upload).filter((k) => !acks.includes(k));
}

/** `acknowledgements` für den Payload der Position (line-item-artwork.schema.json). */
export function acknowledgements(entries) {
    return entries.filter((e) => e.status === 'done' && e.upload?.id)
        .flatMap((e) => (e.acks || []).filter((k) => storableKeys(e.upload.quickCheck?.results).includes(k)).map((key) => ({ uploadId: e.upload.id, key })));
}

/** Bestätigung umschalten: neue acks-Liste. */
export function toggleAck(acks, key, checked) {
    const set = new Set(acks || []);
    if (checked) set.add(key); else set.delete(key);
    return [...set];
}
