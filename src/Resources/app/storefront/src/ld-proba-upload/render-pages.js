/**
 * Anzeige von Aufteilung und Frage zu den Seiten unter einer fertigen Datei (F7).
 * Eintrag (file-list.js) trägt dafür: distRows [{ page, quantity }], distSaved (gespeicherte Zeilen), answer.
 */
import { esc } from './render.js';
import { distributionStatus, needsDistribution, pagesQuestion } from './distribution.js';

/** Zeile „Summe x von y“ mit Symbol + Text. */
export function sumText(status, { t }) {
    if (status.empty) return { cls: '', icon: '…', text: t('pages.sumEmpty', { quantity: status.quantity }) };
    if (status.valid) return { cls: 'is-ok', icon: '✓', text: t('pages.sumOk', { sum: status.sum, quantity: status.quantity }) };
    return status.diff > 0
        ? { cls: 'is-error', icon: '✕', text: t('pages.sumMissing', { sum: status.sum, quantity: status.quantity, diff: status.diff }) }
        : { cls: 'is-error', icon: '✕', text: t('pages.sumOver', { sum: status.sum, quantity: status.quantity, diff: -status.diff }) };
}

function renderDistribution(entry, ctx) {
    const { t } = ctx;
    const pages = entry.upload.pages;
    const rows = entry.distRows || [];
    const status = distributionStatus(rows, pages.quantity);
    const sum = sumText(status, ctx);
    const id = `lp-dist-${entry.id}`;
    const saved = entry.distSaved && !entry.distDirty;
    const both = pages.sides === 2;
    const motifs = rows.length;
    const intro = pages.mode === 'even'
        ? t(both ? 'pages.introEvenSides' : 'pages.introEven', { total: pages.total, motifs, quantity: pages.quantity, each: Math.round(pages.quantity / (both ? motifs : pages.total)) })
        : t(both ? 'pages.introManualSides' : 'pages.introManual', { total: pages.total, motifs, quantity: pages.quantity });
    const label = (r) => {
        if (!both) return t('pages.page', { page: r.page });
        return r.back ? t('pages.motifBoth', { motif: r.motif, front: r.page, back: r.back }) : t('pages.motifFront', { motif: r.motif, front: r.page });
    };
    return `
        <fieldset class="lp-pages" data-lp-dist="${esc(entry.id)}">
            <legend class="lp-pages__legend">${esc(t('pages.title'))}</legend>
            <p class="lp-pages__intro">${esc(intro)}</p>
            <div class="lp-pages__rows">
                ${rows.map((r) => `
                <div class="lp-pages__row">
                    <label for="${esc(id)}-${r.page}">${esc(label(r))}</label>
                    <input type="text" inputmode="numeric" pattern="[0-9]*" class="form-control form-control-sm" id="${esc(id)}-${r.page}"
                        value="${r.quantity === null ? '' : r.quantity}" data-lp-dist-qty="${esc(entry.id)}" data-lp-dist-page="${r.page}"
                        aria-describedby="${esc(id)}-sum"><span class="lp-pages__unit">${esc(t('pages.pieces'))}</span>
                </div>`).join('')}
            </div>
            <p class="lp-pages__sum ${sum.cls}" id="${esc(id)}-sum" data-lp-dist-sum aria-live="polite"><span aria-hidden="true">${sum.icon}</span> ${esc(sum.text)}</p>
            <div class="lp-pages__actions">
                <button type="button" class="btn btn-outline-primary btn-sm" data-lp-dist-save="${esc(entry.id)}"${status.valid && !saved ? '' : ' disabled'}>${esc(t('pages.save'))}</button>
                <span class="lp-pages__saved" data-lp-dist-saved${saved ? '' : ' hidden'}><span aria-hidden="true">✓</span> ${esc(t('pages.saved'))}</span>
            </div>
        </fieldset>`;
}

function renderQuestion(entry, ctx) {
    const { t } = ctx;
    const q = pagesQuestion(entry.upload.pages);
    const name = `lp-answer-${entry.id}`;
    return `
        <fieldset class="lp-pages lp-pages--question" data-lp-question="${esc(entry.id)}">
            <legend class="lp-pages__legend">${esc(q.text)}</legend>
            ${q.answers.map((a, i) => `
            <div class="form-check">
                <input class="form-check-input" type="radio" name="${esc(name)}" id="${esc(name)}-${i}" value="${esc(a.key)}" data-lp-answer="${esc(entry.id)}"${entry.answer === a.key ? ' checked' : ''}>
                <label class="form-check-label" for="${esc(name)}-${i}">${esc(a.label)}</label>
            </div>`).join('')}
            ${entry.answer ? '' : `<p class="lp-pages__open">${esc(t(ctx.linkPage ? 'pages.questionOpenLink' : 'pages.questionOpen'))}</p>`}
            ${entry.answer === 'upload_more' ? `<p class="lp-pages__hint">${esc(t('pages.uploadMore'))}</p>` : ''}
        </fieldset>`;
}

/** Block unter der Datei (leer, wenn es nichts aufzuteilen und nichts zu fragen gibt). */
export function renderPages(entry, ctx) {
    if (entry.status !== 'done' || !entry.upload?.pages || ctx.pagesDisabled) return '';
    const parts = [];
    if (pagesQuestion(entry.upload.pages)) parts.push(renderQuestion(entry, ctx));
    if (needsDistribution(entry.upload.pages)) parts.push(renderDistribution(entry, ctx));
    return parts.join('');
}
