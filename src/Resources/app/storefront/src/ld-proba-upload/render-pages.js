/**
 * Anzeige von Aufteilung und Frage zu den Seiten unter einer fertigen Datei (F7).
 * Eintrag (file-list.js) trägt dafür: distRows [{ page, quantity }], distSaved (gespeicherte Zeilen), answer.
 */
import { esc } from './render.js';
import { distributionStatus, needsDistribution, pagesQuestion, splitDecidable } from './distribution.js';
import { needsPartsDistribution } from './parts.js';

/** Zeile „Summe x von y“ mit Symbol + Text. */
export function sumText(status, { t }) {
    if (status.empty) return { cls: '', icon: '…', text: t('pages.sumEmpty', { quantity: status.quantity }) };
    if (status.valid) return { cls: 'is-ok', icon: '✓', text: t('pages.sumOk', { sum: status.sum, quantity: status.quantity }) };
    return status.diff > 0
        ? { cls: 'is-error', icon: '✕', text: t('pages.sumMissing', { sum: status.sum, quantity: status.quantity, diff: status.diff }) }
        : { cls: 'is-error', icon: '✕', text: t('pages.sumOver', { sum: status.sum, quantity: status.quantity, diff: -status.diff }) };
}

/** Eindeutiger Teil der Feld-ID je Zeile (bei mehreren Dateien mit dem Teil). */
const rowKey = (r) => (r.uploadId ? `${r.part || ''}${r.page}` : String(r.page));

function renderDistribution(entry, ctx) {
    const { t } = ctx;
    const pages = entry.upload.pages;
    const multi = !!entry.parts;
    const rows = entry.distRows || [];
    const status = distributionStatus(rows, pages.quantity);
    const sum = sumText(status, ctx);
    const id = `lp-dist-${entry.id}`;
    const saved = entry.distSaved && !entry.distDirty;
    const both = pages.sides === 2;
    const motifs = rows.length;
    const total = pages.total || rows.length;
    const intro = pages.mode === 'even'
        ? t(both ? 'pages.introEvenSides' : 'pages.introEven', { total, motifs, quantity: pages.quantity, each: Math.round(pages.quantity / (both ? motifs : total)) })
        : t(both ? 'pages.introManualSides' : 'pages.introManual', { total, motifs, quantity: pages.quantity });
    // Mehrere Dateien (0.9): Seiten fortlaufend über die Teile, dahinter Datei und Seite im Teil
    const label = (r) => {
        const front = multi ? r.globalPage : r.page;
        const back = multi ? r.globalBack : r.back;
        const main = !both ? t('pages.page', { page: front })
            : (back ? t('pages.motifBoth', { motif: r.motif, front, back }) : t('pages.motifFront', { motif: r.motif, front }));
        return multi ? `${main} ${t('parts.pageOfPart', { part: r.part, page: r.page })}` : main;
    };
    return `
        <fieldset class="lp-pages" data-lp-dist="${esc(entry.id)}">
            <legend class="lp-pages__legend">${esc(t('pages.title'))}</legend>
            <p class="lp-pages__intro">${esc(intro)}</p>
            <div class="lp-pages__rows">
                ${rows.map((r) => `
                <div class="lp-pages__row">
                    <label for="${esc(id)}-${rowKey(r)}">${esc(label(r))}</label>
                    <input type="text" inputmode="numeric" pattern="[0-9]*" class="form-control form-control-sm" id="${esc(id)}-${rowKey(r)}"
                        value="${r.quantity === null ? '' : r.quantity}" data-lp-dist-qty="${esc(entry.id)}" data-lp-dist-page="${r.page}"${r.uploadId ? ` data-lp-dist-upload="${esc(r.uploadId)}"` : ''}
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
    // Mehrere Dateien: Seitenfrage und Aufteilung gelten für die ganze Position (renderPartsDistribution), nicht je Datei
    if (ctx.multiPart) return '';
    if (pagesQuestion(entry.upload.pages)) parts.push(renderQuestion(entry, ctx));
    if (needsDistribution(entry.upload.pages)) parts.push(renderDistribution(entry, ctx));
    return parts.join('');
}

/**
 * Seitenfrage und Aufteilung über alle Teile einer Position (Store-API 0.9, Entscheidung Hauptsitzung 2026-12-07:
 * Gesamtseiten aus /quick-check über alle uploadIds). `dist` = { id, pages, distRows, distSaved, distDirty, answer }
 * aus upload.plugin.js; leer, wenn es nichts zu fragen und nichts aufzuteilen gibt.
 */
export function renderPartsDistribution(dist, ctx) {
    if (!dist?.pages || ctx.pagesDisabled) return '';
    const owner = { id: dist.id, parts: true, upload: { pages: dist.pages }, distRows: dist.distRows, distSaved: dist.distSaved, distDirty: dist.distDirty, answer: dist.answer || null };
    const html = [];
    if (pagesQuestion(dist.pages)) html.push(renderQuestion(owner, ctx));
    if (needsPartsDistribution(dist.pages, dist.distRows)) html.push(renderDistribution(owner, ctx));
    if (!html.length) return '';
    // Kompakte Zeile: nichts zu entscheiden → eingeklappt (bleibt erreichbar)
    if (ctx.compact && !pagesQuestion(dist.pages) && !splitDecidable(dist.pages)) {
        return `<details class="lp-row__details"><summary>${esc(ctx.t('pages.title'))}</summary><div class="lp-parts__pages">${html.join('')}</div></details>`;
    }
    return `<div class="lp-parts__pages">${html.join('')}</div>`;
}
