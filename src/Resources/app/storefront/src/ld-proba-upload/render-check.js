/**
 * Anzeige der Schnellprüfung einer hochgeladenen Datei (F2): Zusammenfassung, Ampel je Prüfpunkt mit Text und
 * „Was tun?“, Häkchen für Hinweise mit Kundenfreigabe (S9). Status nie nur als Farbe: Symbol + Text (sr).
 * Punkte in Ordnung stehen eingeklappt darunter, damit der Kunde zuerst sieht, was zu tun ist.
 */
import { esc } from './render.js';
import { groupResults, openApprovals, overallStatus } from './quick-check.js';

const ICON = { ok: '✓', warning: '!', error: '✕', not_checked: '○', skipped: '–' };
const CLS = { ok: 'is-ok', warning: 'is-warning', error: 'is-error', not_checked: 'is-later', skipped: 'is-later' };

/** Zusammenfassung über der Liste (Text je Gesamtstatus, offene Bestätigungen dazu). */
export function checkSummary(entry, { t }) {
    const status = overallStatus(entry.upload);
    if (!status) return '';
    const open = openApprovals(entry).length;
    const text = t(`check.summary.${status}`);
    return open ? `${text} ${t('check.approvalsOpen', { count: open })}` : text;
}

function renderResult(entry, r, idx, { t }) {
    const id = `lp-ack-${entry.id}-${idx}`;
    const acked = (entry.acks || []).includes(r.key);
    const pages = r.pages?.length ? ` <span class="lp-check__pages">(${esc(t('check.pages', { pages: r.pages.join(', ') }))})</span>` : '';
    const fix = r.fix ? `<p class="lp-check__fix"><strong>${esc(t('check.fix'))}</strong> ${esc(r.fix)}</p>` : '';
    const approval = r.customerApproval ? `
            <div class="form-check lp-check__approval">
                <input class="form-check-input" type="checkbox" id="${esc(id)}" data-lp-ack="${esc(entry.id)}" data-lp-ack-key="${esc(r.key)}"${acked ? ' checked' : ''}>
                <label class="form-check-label" for="${esc(id)}">${esc(t('check.approve'))}</label>
            </div>` : '';
    return `
        <li class="lp-check__item ${CLS[r.status] || ''}" data-lp-check-key="${esc(r.key)}">
            <span class="lp-check__icon" aria-hidden="true">${ICON[r.status] || ''}</span>
            <div class="lp-check__body">
                <p class="lp-check__message"><span class="lp-sr">${esc(t(`check.status.${r.status}`))}: </span>${esc(r.message)}${pages}</p>
                ${fix}${approval}
            </div>
        </li>`;
}

/** Block unter einer fertig hochgeladenen Datei. */
export function renderCheck(entry, ctx) {
    const { t } = ctx;
    const status = overallStatus(entry.upload);
    if (!status) return '';
    const { attention, ok } = groupResults(entry.upload);
    const results = entry.upload.quickCheck.results || [];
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
