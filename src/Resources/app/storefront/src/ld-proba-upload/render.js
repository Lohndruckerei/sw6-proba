/**
 * HTML des Upload-Bausteins (reine Funktionen, Texte über `t`). Gestaltung = Shopware-Theme (Bootstrap-Klassen,
 * --bs-*-Variablen), eigenes Layout mit Präfix lp- in scss/base.scss. Status nie nur als Farbe: Symbol + Text.
 */
import { percent } from './file-list.js';
import { renderCheck } from './render-check.js';
import { renderPreview } from './preview.js';
import { renderPages } from './render-pages.js';
import { renderContour } from './render-contour.js';
import { overallStatus, shownUpload } from './quick-check.js';
import { acceptAttribute, DATA_OPTION_TAKEOVER, formatBytes } from './validate.js';
import { maxFilesOf } from './parts.js';

const ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ESC[c]);

/** Übersetzer: Snippet-Text mit %platzhalter% ersetzen; fehlt der Schlüssel, steht der Schlüssel da (fällt im Test auf). */
export function translator(texts = {}) {
    return (key, params = {}) => {
        let s = texts[key] ?? key;
        for (const [k, v] of Object.entries(params)) s = s.split(`%${k}%`).join(String(v));
        return s;
    };
}

/** Kurzliste der Formate für Kunden: Standardformate mit Typnamen, offene Daten mit allen Endungen. */
export function formatList(formats, t, { takeover = false } = {}) {
    return formats.filter((f) => f.takeover === takeover).map((f) => {
        const label = takeover || !f.type || f.type === 'other' ? f.extensions.map((e) => e.toUpperCase()).join(', ') : f.type.toUpperCase();
        return f.preferred ? `${label} (${t('preferred')})` : label;
    }).join(', ');
}

const ICON = { queued: '…', uploading: '⇪', done: '✓', failed: '!', rejected: '✕', interrupted: '⏸' };
/** Fertige Datei: Symbol und Farbe nach dem Ergebnis der Schnellprüfung (kein grünes ✓ vor einer fehlerhaften Datei). */
const DONE_CHECK = { ok: ['✓', 'ok'], skipped: ['✓', 'ok'], warning: ['!', 'warning'], error: ['✕', 'error'], not_checked: ['○', 'later'] };

/** Upload-Symbol als Strich-Icon (currentColor, Farbe aus dem Theme), Wunsch Theme 04.12. statt des Zeichens ⇪. */
export const UPLOAD_ICON = '<svg class="lp-upload__drop-svg" viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 15V4"/><path d="m7 9 5-5 5 5"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>';

/** Platzhalter beim Laden: schon die gestrichelte Fläche in voller Höhe, damit die Seite nicht springt. */
export function renderLoading(t, { compact = false } = {}) {
    // Warenkorb/Kasse: flache Zeile in der Höhe der fertigen Zeile (Gesamttest G24)
    if (compact) return `<div class="lp-row lp-row--loading" aria-busy="true"><div class="lp-row__thumb"></div><p class="lp-upload__loading">${esc(t('loadingRow'))}</p></div>`;
    return `<div class="lp-upload__drop lp-upload__drop--loading" aria-busy="true"><p class="lp-upload__loading">${esc(t('loading'))}</p></div>`;
}

/** Grundgerüst: Ablagefläche mit Dateiauswahl, Liste, Live-Region. */
export function renderShell({ formats, options, t, locale, dataOption = null, fake = false, inputId }) {
    // Offene Daten hängen an der Daten-Option der Position, nicht am Format: dann prüfen wir keine Datei automatisch
    const takeover = dataOption === DATA_OPTION_TAKEOVER;
    const extra = formatList(formats, t, { takeover: true });
    // Store-API 0.9: bis maxFiles Dateien je Position (Teile a, b …, nur PDF); 1 = eine Datei wie bisher
    const max = maxFilesOf(options);
    return `
<div class="lp-upload">
    <div class="lp-upload__drop" data-lp-drop>
        <span class="lp-upload__drop-icon" aria-hidden="true">${UPLOAD_ICON}</span>
        <p class="lp-upload__drop-text">${esc(t('drop'))}</p>
        <button type="button" class="btn btn-primary btn-sm" data-lp-choose aria-describedby="${esc(inputId)}-hint">${esc(t('choose'))}</button>
        <input type="file" id="${esc(inputId)}" class="lp-sr" tabindex="-1" aria-hidden="true" accept="${esc(acceptAttribute(formats))}"${max > 1 ? ' multiple' : ''} data-lp-input>
        <p class="lp-upload__hint" id="${esc(inputId)}-hint">
            ${esc(t('formats', { formats: formatList(formats, t) }))} · ${esc(t('maxSize', { size: formatBytes(options.maxSize, locale) }))}<br>
            ${esc(max > 1 ? t('multi', { max }) : t('single'))}
            ${takeover ? `<br>${esc(t('takeoverNoCheck'))}${extra ? ` ${esc(t('takeoverFormats', { formats: extra }))}` : ''}` : ''}
        </p>
    </div>
    <p class="lp-upload__template"><button type="button" class="btn btn-link btn-sm" data-lp-template>${esc(t('template.download'))}</button> <span class="lp-upload__hint">${esc(t('template.hint'))}</span></p>
    <div class="alert alert-warning lp-upload__notice" role="alert" data-lp-notice hidden></div>
    <ul class="lp-upload__list" data-lp-list hidden aria-label="${esc(t('listLabel'))}"></ul>
    <div class="lp-parts" data-lp-parts-pages hidden></div>
    <div class="lp-sr" aria-live="polite" data-lp-live></div>
    ${fake ? `<p class="lp-upload__fake">${esc(t('fake'))}</p>` : ''}
</div>`;
}

/** Fehlertext zu einer abgelehnten oder fehlgeschlagenen Datei (Codes aus validate.js bzw. uploader.js errorCode). */
export function rejectMessage(entry, { formats, options, t, locale }) {
    switch (entry.code) {
    case 'format': return t('error.format', { formats: formatList(formats, t) });
    case 'empty': return t('error.empty');
    case 'partsPdfOnly': return t('error.partsPdfOnly');
    case 'tooLarge': return t('error.tooLarge', { maxSize: formatBytes(options.maxSize, locale), mail: options.external?.mail ?? '' });
    case 'network': return t('error.network');
    case 'server': return entry.meta?.detail || t('error.server');
    default: return t('error.generic');
    }
}

/** Fortschritt als Text: „45 % · 32 MB von 70 MB“. */
export function progressText(entry, { t, locale }) {
    return t('progress', { percent: percent(entry), loaded: formatBytes(entry.loaded, locale), total: formatBytes(entry.size, locale) });
}

function statusLine(entry, ctx) {
    const { t } = ctx;
    switch (entry.status) {
    case 'queued': return { text: t('status.queued') };
    case 'uploading': return { text: t('status.uploading') };
    case 'done': return { text: t('status.done'), cls: ['ok', 'skipped', null].includes(overallStatus(shownUpload(entry))) ? 'text-success' : '' };
    case 'interrupted': return { text: t('status.interrupted', { percent: percent(entry) }) };
    case 'failed': return {
        sr: t('status.failed'),
        text: entry.loaded > 0 && entry.resume ? `${rejectMessage(entry, ctx)} ${t('status.resumeAt', { percent: percent(entry) })}` : rejectMessage(entry, ctx),
        cls: 'text-danger',
    };
    default: return { sr: t('status.rejected'), text: rejectMessage(entry, ctx), cls: 'text-danger' };
    }
}

/** Fortschrittsbalken (Bootstrap .progress) mit Text daneben; aktualisiert in place über data-lp-progress. */
export function renderProgressBar(entry, ctx) {
    const p = percent(entry);
    return `
        <div class="lp-upload__progress">
            <div class="progress" role="progressbar" aria-label="${esc(ctx.t('progressLabel', { name: entry.name }))}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${p}" data-lp-progress>
                <div class="progress-bar" style="width: ${p}%"></div>
            </div>
            <span class="lp-upload__progress-text" data-lp-progress-text>${esc(progressText(entry, ctx))}</span>
        </div>`;
}

/** Vorschau unter einer fertigen Datei, im Warenkorb eingeklappt (ctx.previewOpen im Konfigurator/auf der Link-Seite). */
function renderPreviewToggle(entry, ctx) {
    const html = renderPreview(entry.upload, { ...ctx, contour: entry.contour });
    if (!html) return '';
    return `<details class="lp-preview-toggle"${ctx.previewOpen ? ' open' : ''}><summary>${esc(ctx.t('preview.show'))}</summary>${html}</details>`;
}

/** Eine Zeile der Dateiliste (Eintrag aus file-list.js). */
export function renderItem(entry, ctx) {
    const { t, locale, options } = ctx;
    const line = statusLine(entry, ctx);
    const external = entry.code === 'tooLarge' && options.external?.hint
        ? `<p class="lp-upload__item-extra">${esc(options.external.hint)}</p>` : '';
    const uploading = entry.status === 'uploading';
    const actions = [];
    if (entry.status === 'interrupted') {
        actions.push(`<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-choose aria-label="${esc(t('chooseAgainLabel', { name: entry.name }))}">${esc(t('chooseAgain'))}</button>`);
        actions.push(`<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-remove="${esc(entry.id)}" aria-label="${esc(t('discardLabel', { name: entry.name }))}">${esc(t('discard'))}</button>`);
        return renderRow(entry, ctx, line, '', external, actions);
    }
    if (entry.code === 'tooLarge') {
        // Über der Größengrenze den anderen Lieferweg vorschlagen (U5)
        actions.push(`<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-suggest-external>${esc(t('delivery.suggestExternal'))}</button>`);
    }
    if (entry.status === 'failed' && entry.code !== 'tooLarge' && entry.code !== 'format') {
        actions.push(`<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-retry="${esc(entry.id)}" aria-label="${esc(t('retryLabel', { name: entry.name }))}">${esc(t('retry'))}</button>`);
    }
    if (ctx.part && ctx.partCount > 1) {
        // Reihenfolge der Teile (a, b …) ändern; Knöpfe am Rand gesperrt statt versteckt, damit die Zeilen gleich bleiben
        const { index } = ctx.part;
        actions.unshift(
            `<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-move="${esc(entry.id)}" data-lp-move-dir="-1" aria-label="${esc(t('parts.upLabel', { name: entry.name, part: ctx.part.label }))}"${index === 0 ? ' disabled' : ''}><span aria-hidden="true">↑</span></button>`,
            `<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-move="${esc(entry.id)}" data-lp-move-dir="1" aria-label="${esc(t('parts.downLabel', { name: entry.name, part: ctx.part.label }))}"${index === ctx.partCount - 1 ? ' disabled' : ''}><span aria-hidden="true">↓</span></button>`,
        );
    }
    actions.push(uploading
        ? `<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-remove="${esc(entry.id)}" aria-label="${esc(t('cancelLabel', { name: entry.name }))}">${esc(t('cancel'))}</button>`
        : `<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-remove="${esc(entry.id)}" aria-label="${esc(t('removeLabel', { name: entry.name }))}">${esc(t('remove'))}</button>`);
    const below = uploading ? renderProgressBar(entry, ctx) : (entry.status === 'done' ? renderCheck(entry, ctx) + renderContour(entry, ctx) + renderPages(entry, ctx) + renderPreviewToggle(entry, ctx) : '');
    return renderRow(entry, ctx, line, below, external, actions);
}

/** „Datei A · Seiten 1–3“ vor dem Namen, wenn die Position mehrere Dateien hat (Store-API 0.9). */
export function partText(part, partCount, t) {
    if (!part || !(partCount > 1)) return '';
    const pages = part.pageCount === null ? '' : (part.firstPage === part.lastPage
        ? t('parts.page', { page: part.firstPage }) : t('parts.pages', { from: part.firstPage, to: part.lastPage }));
    return pages ? `${t('parts.file', { part: part.label })} · ${pages}` : t('parts.file', { part: part.label });
}

function renderRow(entry, { locale, part, partCount, t }, line, progress, external, actions) {
    const check = entry.status === 'done' ? DONE_CHECK[overallStatus(shownUpload(entry))] || DONE_CHECK.ok : null;
    const label = t ? partText(part, partCount, t) : '';
    return `
<li class="lp-upload__item is-${esc(entry.status)}${check ? ` is-check-${check[1]}` : ''}" data-lp-item="${esc(entry.id)}">
    <span class="lp-upload__item-icon" aria-hidden="true">${check ? check[0] : (ICON[entry.status] || '')}</span>
    <div class="lp-upload__item-body">
        ${label ? `<span class="lp-upload__item-part">${esc(label)}</span>` : ''}<span class="lp-upload__item-name">${esc(entry.name)}</span>
        <span class="lp-upload__item-size">${esc(formatBytes(entry.size, locale))}</span>
        <p class="lp-upload__item-status${line.cls ? ` ${line.cls}` : ''}">${line.sr ? `<span class="lp-sr">${esc(line.sr)} </span>` : ''}${esc(line.text)}</p>
        ${progress}
        ${external}
    </div>
    <div class="lp-upload__actions">${actions.join('')}</div>
</li>`;
}
