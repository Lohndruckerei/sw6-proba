/**
 * HTML des Upload-Bausteins (reine Funktionen, Texte über `t`). Gestaltung = Shopware-Theme (Bootstrap-Klassen,
 * --bs-*-Variablen), eigenes Layout mit Präfix lp- in scss/base.scss. Status nie nur als Farbe: Symbol + Text.
 */
import { acceptAttribute, formatBytes } from './validate.js';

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

const ICON = { ready: '✓', rejected: '✕' };

/** Grundgerüst: Ablagefläche mit Dateiauswahl, Liste, Live-Region. */
export function renderShell({ formats, options, t, locale, fake = false, inputId }) {
    const hasTakeover = formats.some((f) => f.takeover);
    return `
<div class="lp-upload">
    <div class="lp-upload__drop" data-lp-drop>
        <span class="lp-upload__drop-icon" aria-hidden="true">⇪</span>
        <p class="lp-upload__drop-text">${esc(t('drop'))}</p>
        <button type="button" class="btn btn-outline-primary btn-sm" data-lp-choose aria-describedby="${esc(inputId)}-hint">${esc(t('choose'))}</button>
        <input type="file" id="${esc(inputId)}" class="lp-sr" multiple tabindex="-1" aria-hidden="true" accept="${esc(acceptAttribute(formats))}" data-lp-input>
        <p class="lp-upload__hint" id="${esc(inputId)}-hint">
            ${esc(t('formats', { formats: formatList(formats, t) }))} · ${esc(t('maxSize', { size: formatBytes(options.maxSize, locale) }))}
            ${hasTakeover ? `<br>${esc(t('takeoverFormats', { formats: formatList(formats, t, { takeover: true }) }))} ${esc(t('takeoverNoCheck'))}` : ''}
        </p>
    </div>
    <ul class="lp-upload__list" data-lp-list hidden aria-label="${esc(t('listLabel'))}"></ul>
    <div class="lp-sr" aria-live="polite" data-lp-live></div>
    ${fake ? `<p class="lp-upload__fake">${esc(t('fake'))}</p>` : ''}
</div>`;
}

/** Fehlertext zu einer abgelehnten Datei (Codes aus validate.js). */
export function rejectMessage(entry, { formats, options, t, locale }) {
    switch (entry.code) {
    case 'format': return t('error.format', { formats: formatList(formats, t) });
    case 'empty': return t('error.empty');
    case 'duplicate': return t('error.duplicate');
    case 'tooLarge': return t('error.tooLarge', { maxSize: formatBytes(options.maxSize, locale), mail: options.external?.mail ?? '' });
    default: return t('error.generic');
    }
}

/** Eine Zeile der Dateiliste. entry: { id, name, size, status: 'ready'|'rejected', code } */
export function renderItem(entry, ctx) {
    const { t, locale, options } = ctx;
    const rejected = entry.status === 'rejected';
    const statusText = rejected ? rejectMessage(entry, ctx) : t('status.ready');
    const external = rejected && entry.code === 'tooLarge' && options.external?.hint
        ? `<p class="lp-upload__item-extra">${esc(options.external.hint)}</p>` : '';
    return `
<li class="lp-upload__item is-${esc(entry.status)}" data-lp-item="${esc(entry.id)}">
    <span class="lp-upload__item-icon" aria-hidden="true">${ICON[entry.status] || ''}</span>
    <div class="lp-upload__item-body">
        <span class="lp-upload__item-name">${esc(entry.name)}</span>
        <span class="lp-upload__item-size">${esc(formatBytes(entry.size, locale))}</span>
        <p class="lp-upload__item-status${rejected ? ' text-danger' : ''}">
            <span class="lp-sr">${esc(rejected ? t('status.rejected') : '')}</span>${esc(statusText)}
        </p>
        ${external}
    </div>
    <button type="button" class="btn btn-link btn-sm lp-upload__remove" data-lp-remove="${esc(entry.id)}" aria-label="${esc(t('removeLabel', { name: entry.name }))}">${esc(t('remove'))}</button>
</li>`;
}
