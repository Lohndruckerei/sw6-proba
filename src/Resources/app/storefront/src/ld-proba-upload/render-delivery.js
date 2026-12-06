/**
 * Auswahl des Lieferwegs (F3): drei Optionen als Radiogruppe (Pflicht), darunter je Wahl die Angaben – bei „anderer
 * Weg“ Dienst, Hinweisfeld und Mailadresse mit Bitte um die Bestellnummer; bei „später“/„anderer Weg“ der Hinweis,
 * dass der Liefertermin ab Eingang der Druckdaten gilt.
 * Die Radios werden einmal gezeichnet (Fokus bleibt), nur der Bereich darunter wird neu aufgebaut.
 */
import { esc } from './render.js';
import { deliveryMissing, dependsOnArrival } from './delivery.js';

export function renderDeliveryFieldset(state, { t }, prefix) {
    const radio = (value) => `
        <div class="form-check">
            <input class="form-check-input" type="radio" name="${esc(prefix)}-delivery" id="${esc(prefix)}-delivery-${value}" value="${value}" data-lp-delivery-choice${state.delivery === value ? ' checked' : ''}>
            <label class="form-check-label" for="${esc(prefix)}-delivery-${value}">${esc(t(`delivery.${value}`))}</label>
        </div>`;
    return `
<fieldset class="lp-delivery" data-lp-delivery aria-describedby="${esc(prefix)}-delivery-missing">
    <legend class="lp-delivery__legend">${esc(t('delivery.legend'))} <span class="lp-delivery__required" aria-hidden="true">*</span><span class="lp-sr">${esc(t('delivery.required'))}</span></legend>
    <div class="lp-delivery__choices">${['upload', 'later', 'external'].map(radio).join('')}</div>
    <p class="lp-delivery__missing" id="${esc(prefix)}-delivery-missing" data-lp-delivery-missing></p>
    <div class="lp-delivery__detail" data-lp-delivery-detail></div>
</fieldset>`;
}

/** Bereich unter den Radios je nach Wahl. */
export function renderDeliveryDetail(state, { t, options }, prefix) {
    const note = dependsOnArrival(state)
        ? `<p class="lp-delivery__date"><span aria-hidden="true">ⓘ</span> ${esc(state.deliveryNote || t('delivery.dateNote'))}</p>` : '';
    if (state.delivery === 'later') {
        return `<p class="lp-delivery__text">${esc(t('delivery.laterText'))}</p>${note}`;
    }
    if (state.delivery !== 'external') return '';
    const channels = options.external?.channels || [];
    const mail = options.external?.mail || '';
    return `
        <div class="lp-delivery__external">
            <div class="lp-delivery__field">
                <label class="form-label" for="${esc(prefix)}-ext-channel">${esc(t('delivery.channel'))} <span aria-hidden="true">*</span></label>
                <select class="form-select" id="${esc(prefix)}-ext-channel" data-lp-ext-channel required>
                    <option value=""${state.external.channel ? '' : ' selected'}>${esc(t('delivery.channelChoose'))}</option>
                    ${channels.map((c) => `<option value="${esc(c.key)}"${state.external.channel === c.key ? ' selected' : ''}>${esc(c.label)}</option>`).join('')}
                </select>
            </div>
            <div class="lp-delivery__field">
                <label class="form-label" for="${esc(prefix)}-ext-note">${esc(t('delivery.note'))}</label>
                <input type="text" class="form-control" id="${esc(prefix)}-ext-note" maxlength="500" value="${esc(state.external.note)}" placeholder="${esc(t('delivery.notePlaceholder'))}" data-lp-ext-note>
            </div>
            <p class="lp-delivery__text">${mail ? `${esc(t('delivery.externalText'))} <a class="lp-delivery__mail" href="mailto:${esc(mail)}">${esc(mail)}</a>.` : ''} ${esc(options.external?.hint || '')}</p>
        </div>${note}`;
}

/**
 * Nachbestellung mit „Dieselben Druckdaten“ (0.8.4): Hinweis statt Pflichtfrage und Ablagefläche. Kein Formularfeld,
 * daher ein Absatz mit role="status" (wird beim Laden vorgelesen) und Symbol nur für Sehende.
 */
export function renderReuse(reuse, { t }) {
    const file = reuse.fileName ? t('reuse.file', { file: reuse.fileName }) : '';
    return `
<div class="lp-reuse" role="status" data-lp-reuse>
    <span class="lp-reuse__icon" aria-hidden="true">✓</span>
    <p class="lp-reuse__text">${esc(t('reuse.text', { order: reuse.sourceOrderNumber }))}${file ? ` <span class="lp-reuse__file">${esc(file)}</span>` : ''}</p>
</div>`;
}

/** Nachbestellung, deren Daten nicht übernommen werden können: Erklärung des Backends über der Pflichtfrage. */
export function renderReuseFallback(reminder) {
    return reminder ? `<p class="lp-reuse-fallback" role="note" data-lp-reuse-fallback><span aria-hidden="true">ⓘ</span> ${esc(reminder)}</p>` : '';
}

/** Text „was fehlt noch“ (leer, wenn nichts fehlt). */
export function deliveryMissingText(state, { t }) {
    const m = deliveryMissing(state);
    return m ? t(`delivery.missing.${m}`) : '';
}
