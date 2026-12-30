/**
 * Anzeige der Schnellprüfung einer hochgeladenen Datei (F2): Zusammenfassung, Ampel je Prüfpunkt mit Text und
 * „Was tun?“, Häkchen für Hinweise mit Kundenfreigabe (S9). Status nie nur als Farbe: Symbol + Text (sr).
 * Punkte in Ordnung stehen eingeklappt darunter, damit der Kunde zuerst sieht, was zu tun ist.
 */
import { esc } from './render.js';
import { formatUnknown, groupResults, openApprovals, overallStatus, shownUpload } from './quick-check.js';
import { holeMotifs } from './analysis.js';

const ICON = { ok: '✓', warning: '!', error: '✕', not_checked: '○', skipped: '–' };
const CLS = { ok: 'is-ok', warning: 'is-warning', error: 'is-error', not_checked: 'is-later', skipped: 'is-later' };

/** Zusammenfassung über der Liste (Text je Gesamtstatus, offene Bestätigungen dazu). */
export function checkSummary(entry, { t }) {
    const status = overallStatus(shownUpload(entry));
    if (!status) return '';
    const open = openApprovals(entry).length;
    const text = status === 'not_checked' && formatUnknown(entry.upload) ? t('check.format.unknown') : t(`check.summary.${status}`);
    return open ? `${text} ${t('check.approvalsOpen', { count: open })}` : text;
}

/** Bei diesem Prüfpunkt steht die Liste „Bohrungen je Motiv“ (F20): Abweichung vor „verschieden“ vor „erkannt“. */
const HOLE_ANCHORS = ['hole.count_mismatch', 'hole.count_differs', 'hole.contour'];

/** Schlüssel des Prüfpunkts, unter dem die Bohrungen je Motiv stehen; null = keine Liste (nur ein Motiv). */
export function holeAnchor(upload) {
    if (holeMotifs(upload?.contours).length < 2) return null;
    const keys = (upload?.quickCheck?.results || []).map((r) => r.key);
    return HOLE_ANCHORS.find((k) => keys.includes(k)) || null;
}

/**
 * Bohrungen je Motiv (contours.hole.pages, Vertrag 0.8.2) als kurze Liste; Motive, die von der gewählten Zahl
 * abweichen (expected des Hinweises hole.count_mismatch), sind markiert – mit Text, nicht nur farbig.
 */
export function renderHoleMotifs(upload, { t }) {
    const motifs = holeMotifs(upload?.contours);
    if (motifs.length < 2) return '';
    const mismatch = (upload?.quickCheck?.results || []).find((r) => r.key === 'hole.count_mismatch');
    const expected = Number.isFinite(+mismatch?.expected) && mismatch?.expected !== null ? +mismatch.expected : null;
    const rows = motifs.map(({ motif, count }) => {
        let text = count === null ? t('check.holes.uncounted', { motif })
            : t(count === 1 ? 'check.holes.motifOne' : 'check.holes.motif', { motif, count });
        const off = expected !== null && count !== null && count !== expected;
        if (off) text += ` ${t('check.holes.differs', { expected })}`;
        return `<li class="lp-check__motif${off ? ' is-off' : ''}">${esc(text)}</li>`;
    }).join('');
    return `<div class="lp-check__motifs"><p class="lp-check__motifs-title">${esc(t('check.holes.title'))}</p><ul>${rows}</ul></div>`;
}

/**
 * Entscheidung bei abweichendem Format (Testtag 20.12., Store-API 0.9.4): Endformat aus der Datei übernehmen (nur im
 * Konfigurator; Mensura zeigt den neuen Preis) oder das angegebene Format beibehalten (dann nur noch ein Hinweis).
 */
export function renderFormatChoice(entry, suggestion, { t, adoptFormat }, { scalable = false, expected = null } = {}) {
    const w = Number(suggestion.widthMm);
    const h = Number(suggestion.heightMm);
    if (!(w > 0) || !(h > 0)) return '';
    const size = { w: String(w).replace('.', ','), h: String(h).replace('.', ',') };
    const target = expected && expected.widthMm > 0 && expected.heightMm > 0
        ? { w: String(expected.widthMm).replace('.', ','), h: String(expected.heightMm).replace('.', ',') } : null;
    if (entry.formatScaled && scalable && target) {
        return `<p class="lp-check__fix lp-check__format-scaled">${esc(t('check.format.scaledText', target))}</p>`;
    }
    if (entry.formatKept) return '';
    const adopt = adoptFormat
        ? `<button type="button" class="btn btn-sm btn-primary" data-lp-adopt-format="${esc(entry.id)}" data-lp-w="${esc(w)}" data-lp-h="${esc(h)}">${esc(t('check.format.adopt', size))}</button> `
        : '';
    // Benutzer 20.12. (F-3): Kunde entscheidet – hochskalieren (nur bei gleichem Seitenverhältnis), Format aus Datei übernehmen, beibehalten
    const scale = scalable && target
        ? `<button type="button" class="btn btn-sm btn-primary" data-lp-scale-format="${esc(entry.id)}">${esc(t('check.format.scale', target))}</button> `
        : '';
    return `<div class="lp-check__format" role="group" aria-label="${esc(t('check.format.title'))}">
                <p class="lp-check__format-title">${esc(t('check.format.title'))}</p>
                ${scale}${adopt}<button type="button" class="btn btn-sm btn-outline-secondary" data-lp-keep-format="${esc(entry.id)}">${esc(t('check.format.keep'))}</button>
            </div>`;
}

/** Beibehaltenes Format: statt der Fehlermeldung der freundliche Satz (ohne Sollwerte bleibt die Meldung der Prüfung). */
function messageOf(r, t) {
    const { widthMm: w, heightMm: h } = r.expected || {};
    if (!r.kept || r.key !== 'format.size' || !(w > 0) || !(h > 0)) return r.message;
    return t('check.format.keptText', { w: String(w).replace('.', ','), h: String(h).replace('.', ',') });
}

function renderResult(entry, r, idx, { t, adoptFormat }) {
    const id = `lp-ack-${entry.id}-${idx}`;
    const acked = (entry.acks || []).includes(r.key);
    const pages = r.pages?.length ? ` <span class="lp-check__pages">(${esc(t('check.pages', { pages: r.pages.join(', ') }))})</span>` : '';
    const fix = r.fix ? `<p class="lp-check__fix"><strong>${esc(t('check.fix'))}</strong> ${esc(r.fix)}</p>` : '';
    const approval = r.customerApproval ? `
            <div class="form-check lp-check__approval">
                <input class="form-check-input" type="checkbox" id="${esc(id)}" data-lp-ack="${esc(entry.id)}" data-lp-ack-key="${esc(r.key)}"${acked ? ' checked' : ''}>
                <label class="form-check-label" for="${esc(id)}">${esc(t('check.approve'))}</label>
            </div>` : '';
    const format = r.key === 'format.size' && r.suggestion ? renderFormatChoice(entry, r.suggestion, { t, adoptFormat }, { scalable: r.status === 'warning', expected: r.expected }) : '';
    return `
        <li class="lp-check__item ${CLS[r.status] || ''}" data-lp-check-key="${esc(r.key)}">
            <span class="lp-check__icon" aria-hidden="true">${ICON[r.status] || ''}</span>
            <div class="lp-check__body">
                <p class="lp-check__message"><span class="lp-sr">${esc(t(`check.status.${r.status}`))}: </span>${esc(messageOf(r, t))}${pages}</p>
                ${fix}${format}${r.key === holeAnchor(entry.upload) ? renderHoleMotifs(entry.upload, { t }) : ''}${approval}
            </div>
        </li>`;
}

/** Block unter einer fertig hochgeladenen Datei. */
export function renderCheck(entry, ctx) {
    const { t } = ctx;
    const upload = shownUpload(entry);
    const status = overallStatus(upload);
    if (!status) return '';
    const { attention, ok } = groupResults(upload);
    const results = upload.quickCheck.results || [];
    const row = (r) => renderResult(entry, r, results.indexOf(r), ctx);
    const okBlock = ok.length ? (attention.length
        ? `<details class="lp-check__ok"><summary>${esc(t('check.okCount', { count: ok.length }))}</summary><ul class="lp-check__list">${ok.map(row).join('')}</ul></details>`
        : `<ul class="lp-check__list">${ok.map(row).join('')}</ul>`) : '';
    return `
        <div class="lp-check ${CLS[status] || ''}" data-lp-check>
            <p class="lp-check__summary"><span class="lp-check__icon" aria-hidden="true">${ICON[status] || ''}</span>
                <span><strong>${esc(t('check.title'))}:</strong> <span data-lp-check-summary>${esc(checkSummary(entry, ctx))}</span></span></p>
            ${attention.length ? `<ul class="lp-check__list">${attention.map(row).join('')}</ul>` : ''}
            ${okBlock}
        </div>`;
}
