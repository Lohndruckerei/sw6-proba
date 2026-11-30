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

const clamp = (v) => Math.max(0, Math.min(255, Math.round(v)));

/**
 * Ersatzfarbe einer Volltonfarbe (spotColors[].alternate, Vertrag 0.4.1) als CSS-Farbe für ein Farbmuster.
 * Nur eine Näherung für den Bildschirm (ohne Farbprofil); null, wenn nichts Verwertbares da ist.
 */
export function swatchCss(alternate) {
    const v = alternate?.values;
    if (!alternate || !Array.isArray(v)) return null;
    switch (alternate.space) {
    case 'rgb':
        if (v.length < 3) return null;
        return `rgb(${clamp(v[0] * 255)}, ${clamp(v[1] * 255)}, ${clamp(v[2] * 255)})`;
    case 'gray':
        if (v.length < 1) return null;
        return `rgb(${clamp(v[0] * 255)}, ${clamp(v[0] * 255)}, ${clamp(v[0] * 255)})`;
    case 'cmyk': {
        if (v.length < 4) return null;
        const [c, m, y, k] = v;
        return `rgb(${clamp(255 * (1 - c) * (1 - k))}, ${clamp(255 * (1 - m) * (1 - k))}, ${clamp(255 * (1 - y) * (1 - k))})`;
    }
    case 'lab': {
        if (v.length < 3) return null;
        // CIELAB (D50) → XYZ → sRGB (Bradford-angepasst, ausreichend für ein Muster)
        const [L, a, b] = v;
        const fy = (L + 16) / 116; const fx = fy + a / 500; const fz = fy - b / 200;
        const inv = (t) => (t ** 3 > 0.008856 ? t ** 3 : (t - 16 / 116) / 7.787);
        const X = 0.9642 * inv(fx); const Y = inv(fy); const Z = 0.8249 * inv(fz);
        const lin = [
            3.1339 * X - 1.6169 * Y - 0.4906 * Z,
            -0.9788 * X + 1.9161 * Y + 0.0335 * Z,
            0.0719 * X - 0.2290 * Y + 1.4052 * Z,
        ];
        const gam = (u) => 255 * (u <= 0.0031308 ? 12.92 * u : 1.055 * u ** (1 / 2.4) - 0.055);
        return `rgb(${clamp(gam(lin[0]))}, ${clamp(gam(lin[1]))}, ${clamp(gam(lin[2]))})`;
    }
    default:
        return null;
    }
}

/** Farbmuster (CSS) je Kandidat aus spotColors. */
export function candidateSwatch(upload, name) {
    return swatchCss((upload?.spotColors || []).find((s) => s.name === name)?.alternate);
}

