/**
 * Prüfung vor dem Hochladen (FRONTEND.md F1, KONZEPT U2/U5/U7): Endung gegen die erlaubten Formate aus
 * `/ld-proba/options` und Größe gegen `maxSize`. Nur eine Vorprüfung für schnelle Rückmeldung – die echte Prüfung
 * am Dateiinhalt macht das Backend beim Abschluss. Rein funktional, ohne DOM (Tests in tests/Frontend).
 */

/** Daten-Option der Position (Mensura-Option „Daten“, KONZEPT 3.8). Nur `takeover` erlaubt zusätzliche Formate. */
export const DATA_OPTION_TAKEOVER = 'takeover';

/** Endung in Kleinbuchstaben ohne Punkt, '' ohne Endung. */
export function extensionOf(fileName) {
    const name = String(fileName || '').trim();
    const dot = name.lastIndexOf('.');
    if (dot <= 0 || dot === name.length - 1) return '';
    return name.slice(dot + 1).toLowerCase();
}

/**
 * Erlaubte Formate für eine Position: `formats`, bei „Übernahme offener Daten“ zusätzlich `takeoverFormats`.
 * Ergebnis: [{ type, extensions: ['pdf'], preferred, takeover }] in Reihenfolge der Einstellungen.
 */
export function allowedFormats(options, { dataOption = null } = {}) {
    const list = (options?.formats || []).map((f) => ({ type: f.type, extensions: normExt(f.extensions), preferred: !!f.preferred, takeover: false }));
    if (dataOption === DATA_OPTION_TAKEOVER) {
        // Nur Endungen, die nicht schon erlaubt sind (ZIP steht seit Vertrag 0.3 in beiden Listen)
        const known = new Set(list.flatMap((f) => f.extensions));
        for (const f of options?.takeoverFormats || []) {
            const extensions = normExt(f.extensions).filter((e) => !known.has(e));
            if (extensions.length) list.push({ type: f.type, extensions, preferred: false, takeover: true });
        }
    }
    return list;
}

function normExt(extensions) {
    return (extensions || []).map((e) => String(e).toLowerCase().replace(/^\./, '')).filter(Boolean);
}

/** Wert für das `accept`-Attribut des Dateifelds, z. B. ".pdf,.ai,.jpg". */
export function acceptAttribute(formats) {
    return formats.flatMap((f) => f.extensions.map((e) => `.${e}`)).join(',');
}

/**
 * Prüft eine Datei ({ name, size }) vor dem Hochladen.
 * Ergebnis: { ok: true, format } oder { ok: false, code, meta }.
 * Codes: `empty`, `format` (Endung nicht erlaubt), `tooLarge` (über maxSize → anderer Lieferweg).
 */
export function validateFile(file, options, { dataOption = null } = {}) {
    const formats = allowedFormats(options, { dataOption });
    const ext = extensionOf(file?.name);
    const format = formats.find((f) => f.extensions.includes(ext)) || null;

    if (!format) return { ok: false, code: 'format', meta: { extension: ext } };
    if (!(file.size > 0)) return { ok: false, code: 'empty', meta: {} };
    const maxSize = Number(options?.maxSize) || 0;
    if (maxSize > 0 && file.size > maxSize) return { ok: false, code: 'tooLarge', meta: { maxSize, size: file.size } };
    return { ok: true, format };
}

/**
 * Größe für Kunden lesbar, Basis 1024 mit den gewohnten Einheiten (2147483648 → „2 GB“).
 * Ganze Zahlen ohne Nachkommastelle, sonst eine Stelle.
 */
export function formatBytes(bytes, locale = 'de-DE') {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let value = Math.max(0, Number(bytes) || 0);
    let i = 0;
    while (value >= 1024 && i < units.length - 1) { value /= 1024; i++; }
    const rounded = Math.round(value * 10) / 10;
    const digits = i === 0 || Number.isInteger(rounded) ? 0 : 1;
    return `${new Intl.NumberFormat(locale, { maximumFractionDigits: digits, minimumFractionDigits: digits }).format(rounded)} ${units[i]}`;
}
