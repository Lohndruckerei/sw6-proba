/**
 * Kompakte Ansicht der Druckdaten je Position (Warenkorb und Bestellbestätigung): eine Zeile mit kleiner Vorschau,
 * Dateiname, Prüfergebnis in einem Wort, „Vorschau“ und „Ersetzen“; ohne Datei eine Zeile „Noch keine Druckdatei“.
 * Offene Punkte (Hinweis bestätigen, Seitenfrage, Aufteilung, Schneidlinie) stehen aufgeklappt darunter, alles andere
 * unter „Details“ – nichts wird versteckt. Rein funktional.
 */
import { esc, renderProgressBar, rejectMessage } from './render.js';
import { renderCheck } from './render-check.js';
import { renderContour } from './render-contour.js';
import { renderPages } from './render-pages.js';
import { renderPreview } from './preview.js';
import { formatUnknown, openApprovals, overallStatus, shownUpload } from './quick-check.js';
import { needsContourChoice, contourMissing } from './contour.js';
import { distributionStatus, needsDistribution, pagesQuestion, splitDecidable } from './distribution.js';

/** Was der Kunde an dieser Datei noch tun muss: Teilmenge von ['check', 'contour', 'pages']. */
export function openSections(entry, { multiPart = false } = {}) {
    if (entry.status !== 'done') return [];
    const open = [];
    if (openApprovals(entry).length || overallStatus(shownUpload(entry)) === 'error') open.push('check');
    if (needsContourChoice(entry.upload) && !entry.contour) open.push('contour');
    else if (contourMissing(entry.upload) && !open.includes('check')) open.push('check');
    const pages = entry.upload?.pages;
    if (!multiPart && pages) {
        const question = !!pagesQuestion(pages) && !entry.answer;
        const split = needsDistribution(pages) && splitDecidable(pages) && !(entry.distSaved && !entry.distDirty && distributionStatus(entry.distRows || [], pages.quantity).valid);
        if (question || split) open.push('pages');
    }
    return open;
}

/** Prüfergebnis in wenigen Worten: { text, cls: ok|warning|error|later }. */
export function verdict(entry, { t, multiPart = false }) {
    const status = overallStatus(shownUpload(entry));
    const open = openSections(entry, { multiPart });
    if (status === 'error') return { text: t('row.verdict.error'), cls: 'error' };
    if (openApprovals(entry).length) return { text: t('row.verdict.confirm'), cls: 'warning' };
    if (open.includes('contour') || open.includes('pages')) return { text: t('row.verdict.missing'), cls: 'warning' };
    if (status === 'warning') {
        const n = (shownUpload(entry)?.quickCheck?.results || []).filter((r) => r.status === 'warning').length || 1;
        return { text: t(n === 1 ? 'row.verdict.hint' : 'row.verdict.hints', { count: n }), cls: 'warning' };
    }
    if (status === 'not_checked') return { text: t(formatUnknown(entry.upload) ? 'row.verdict.formatOpen' : 'row.verdict.later'), cls: 'later' };
    return { text: t('row.verdict.ok'), cls: 'ok' };
}

/** Was fehlt, als Satz neben dem Namen (leer, wenn nichts fehlt). */
export function missingText(entry, { t, multiPart = false }) {
    const open = openSections(entry, { multiPart });
    const parts = [];
    if (openApprovals(entry).length) parts.push(t('row.open.confirm'));
    if (open.includes('contour')) parts.push(t('row.open.contour'));
    if (open.includes('pages')) parts.push(t('row.open.pages'));
    if (overallStatus(shownUpload(entry)) === 'error') parts.push(t('row.open.error'));
    return parts.join(' ');
}

const ICON = { ok: '✓', warning: '!', error: '✕', later: '○' };

function button(attr, id, text, label, cls = 'btn-outline-secondary') {
    return `<button type="button" class="btn ${cls} btn-sm" ${attr}="${esc(id)}" aria-label="${esc(label)}">${esc(text)}</button>`;
}

/**
 * Zeile einer Datei. `ui`: { openShown: Set der Abschnitte, die schon aufgeklappt waren (bleiben offen, auch wenn
 * erledigt), detailsOpen: boolean, replacing: Eintrag der alten Datei, solange die neue lädt }.
 */
export function renderCompactItem(entry, ctx, ui = {}) {
    const { t } = ctx;
    const name = entry.name;
    const thumb = entry.status === 'done' ? renderPreview(entry.upload, { ...ctx, contour: entry.contour }) : '';
    const part = ctx.part && ctx.partCount > 1 ? `<span class="lp-upload__item-part">${esc(t('parts.file', { part: ctx.part.label }))}</span> ` : '';
    const actions = [];
    let state = '';
    let below = '';
    if (entry.status === 'done') {
        const v = verdict(entry, ctx);
        const missing = missingText(entry, ctx);
        state = `<span class="lp-row__verdict is-${v.cls}" data-lp-verdict><span aria-hidden="true">${ICON[v.cls]}</span> ${esc(v.text)}</span>${missing ? `<span class="lp-row__missing" data-lp-missing-text>${esc(missing)}</span>` : ''}`;
        if (thumb) actions.push(button('data-lp-preview-open', entry.id, t('row.preview'), t('row.previewLabel', { name })));
        actions.push(button('data-lp-replace', entry.id, t('row.replace'), t('row.replaceLabel', { name })));
        const open = new Set([...openSections(entry, ctx), ...(ui.openShown || [])]);
        const render = { check: () => renderCheck(entry, ctx), contour: () => renderContour(entry, ctx), pages: () => renderPages(entry, ctx) };
        const shown = [];
        const rest = [];
        for (const key of ['check', 'contour', 'pages']) (open.has(key) ? shown : rest).push(render[key]());
        const move = ctx.part && ctx.partCount > 1 ? (ctx.moveButtons || '') : '';
        below = `${shown.join('')}
            <details class="lp-row__details" data-lp-details="${esc(entry.id)}"${ui.detailsOpen ? ' open' : ''}>
                <summary>${esc(t('row.details'))}</summary>
                ${rest.join('')}
                <p class="lp-row__more">${move}${button('data-lp-remove', entry.id, t('row.remove'), t('removeLabel', { name }), 'btn-link')}</p>
            </details>`;
    } else if (entry.status === 'uploading' || entry.status === 'queued') {
        state = `<span class="lp-row__verdict is-later">${esc(t(`status.${entry.status}`))}</span>`;
        below = entry.status === 'uploading' ? renderProgressBar(entry, ctx) : '';
        actions.push(button('data-lp-remove', entry.id, t('cancel'), t('cancelLabel', { name })));
    } else {
        const reason = entry.status === 'interrupted' ? t('status.interrupted', { percent: entry.size ? Math.floor((entry.loaded / entry.size) * 100) : 0 }) : rejectMessage(entry, ctx);
        state = `<span class="lp-row__verdict is-error"><span aria-hidden="true">✕</span> ${esc(reason)}</span>`;
        if (entry.status === 'failed') actions.push(button('data-lp-retry', entry.id, t('retry'), t('retryLabel', { name })));
        if (entry.status === 'interrupted') actions.push(`<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-choose aria-label="${esc(t('chooseAgainLabel', { name }))}">${esc(t('chooseAgain'))}</button>`);
        actions.push(button('data-lp-remove', entry.id, t('discard'), t('discardLabel', { name })));
    }
    const keeps = ui.replacing ? `<span class="lp-row__keeps">${esc(t('row.keeps', { name: ui.replacing.name }))}</span>` : '';
    return `
<li class="lp-row is-${esc(entry.status)}" data-lp-item="${esc(entry.id)}">
    <div class="lp-row__thumb" aria-hidden="true">${thumb || '<span class="lp-row__file">▤</span>'}</div>
    <div class="lp-row__body">
        <p class="lp-row__name">${part}${esc(name)}</p>
        <p class="lp-row__state">${state}${keeps}</p>
    </div>
    <div class="lp-row__actions">${actions.join('')}</div>
    <div class="lp-row__below">${below}</div>
</li>`;
}

/** Fenster mit der großen Vorschau einer Datei. */
export function renderDialog(entry, ctx) {
    const { t } = ctx;
    return `
<div class="lp-dialog__head">
    <h2 class="lp-dialog__title" id="lp-dialog-title-${esc(entry.id)}">${esc(entry.name)}</h2>
    <button type="button" class="btn btn-outline-secondary btn-sm" data-lp-dialog-close>${esc(t('row.close'))}</button>
</div>
${renderPreview(entry.upload, { ...ctx, contour: entry.contour })}`;
}

/**
 * Zeile ohne Datei. `confirm` = Bestellbestätigung (deutlicher Hinweis), `channel` = Name des anderen Wegs.
 * Liefert '' bei „auf anderem Weg“ ohne gewählten Dienst (dann ist der Kasten offen).
 */
export function renderNoFile(delivery, { t }, { confirm = false, channel = null } = {}) {
    const choice = delivery?.delivery ?? null;
    const btn = (attr, text, cls) => `<button type="button" class="btn ${cls} btn-sm" ${attr}>${esc(text)}</button>`;
    if (choice === 'external') {
        if (!delivery.external?.channel) return '';
        return `<div class="lp-nofile"><p class="lp-nofile__text"><span aria-hidden="true">ⓘ</span> ${esc(t('row.external', { channel: channel || delivery.external.channel }))}</p>
            <div class="lp-nofile__actions">${btn('data-lp-open-panel="external"', t('row.change'), 'btn-outline-secondary')}</div></div>`;
    }
    if (choice === 'later') {
        return `<div class="lp-nofile"><p class="lp-nofile__text"><span aria-hidden="true">ⓘ</span> ${esc(t('row.later'))} ${esc(delivery.deliveryNote || t('delivery.dateNote'))}</p>
            <div class="lp-nofile__actions">${btn('data-lp-open-panel="upload"', t('row.uploadNow'), 'btn-outline-secondary')}</div></div>`;
    }
    return `<div class="lp-nofile is-missing${confirm ? ' alert alert-warning' : ''}">
        <p class="lp-nofile__text">${esc(t(confirm ? 'row.missingConfirm' : 'row.missingCart'))}</p>
        <div class="lp-nofile__actions">
            ${btn('data-lp-open-panel="upload"', t(confirm ? 'row.uploadNow' : 'row.upload'), 'btn-primary')}
            ${btn('data-lp-send-later', t('row.sendLater'), 'btn-outline-secondary')}
            ${btn('data-lp-open-panel="external"', t('row.otherWay'), 'btn-link')}
        </div>
    </div>`;
}
