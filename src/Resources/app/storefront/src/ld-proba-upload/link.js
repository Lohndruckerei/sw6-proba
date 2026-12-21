/**
 * Seite „Neue Druckdaten hochladen“ aus dem Link der Fehlermeldung (K1, Vertrag 0.3: artwork-link.schema.json).
 * Rein funktional: Zustand der Seite und HTML der Abschnitte. Der Upload selbst ist der gewohnte Baustein mit
 * Ziel { linkToken }; „Neue Daten senden“ (attach) ist ein eigener, ausdrücklicher Schritt.
 */
import { esc } from './render.js';

/** Ereignis des Upload-Bausteins auf der Link-Seite: detail { target, uploadIds, acknowledgements, openApprovals, uploading } */
export const PROBA_LINK_ARTWORK = 'ldProba:linkArtwork';

/** Gehört das Ereignis zu diesem Ziel? Ohne Ziel im Ereignis (ältere Bausteine) immer ja. */
export function sameTarget(detailTarget, target) {
    if (!detailTarget || !target) return true;
    const keys = ['orderLineItemId', 'approvalToken', 'linkToken', 'lineItemId'];
    const key = keys.find((k) => target[k]);
    return key ? detailTarget[key] === target[key] : true;
}

/** Zustand der Seite: invalid (unbekannt), expired, used, open (Upload möglich), closed (offen, aber kein Upload). */
export function pageState(link) {
    if (!link) return 'invalid';
    if (link.state === 'used') return 'used';
    if (link.state === 'expired') return 'expired';
    return link.canUpload === false ? 'closed' : 'open';
}

/** Schon übergeben (Vertrag 0.6): ein Upload wird zur Anfrage zum Datentausch, ein Mitarbeiter entscheidet. */
export function isExchange(link) {
    return link?.exchange === true;
}

/** Hinweis vor dem Upload, wenn die Daten schon in der Produktion sind. */
export function renderExchangeNotice(link, { t }) {
    if (!isExchange(link)) return '';
    return `<div class="alert alert-info" role="status"><div class="alert-content-container">${esc(t('link.exchangeNotice'))}</div></div>`;
}

/** Darf „Neue Daten senden“? Grund, warum nicht: 'noFile' | 'uploading' | 'approval' | 'question' | null */
export function attachBlocker(artwork) {
    if (artwork?.uploading) return 'uploading';
    if (!artwork?.uploadIds?.length) return 'noFile';
    if ((artwork.openApprovals || 0) > 0) return 'approval';
    if (artwork.questionOpen) return 'question';
    return null;
}

/**
 * Datei-Felder für jeden attach-Weg (Link, Kundenkonto, Freigabe „Ändern“ mit Datei). Eine Datei wie bis 0.8: `uploadId`,
 * Bestätigungen, Aufteilung und Antworten ohne uploadId (Vertrag 0.4). Mehrere Dateien (Store-API 0.9): `uploadIds[]` in
 * der Reihenfolge der Teile, die Zeilen je `uploadId` + Seite des Teils (artwork.distributionRows/answerRows aus dem
 * Upload-Baustein).
 */
export function fileFields(artwork) {
    const ids = artwork?.uploadIds || [];
    if (ids.length > 1) {
        return {
            uploadIds: [...ids],
            acknowledgements: (artwork.acknowledgements || []).filter((a) => ids.includes(a.uploadId)).map((a) => ({ uploadId: a.uploadId, key: a.key })),
            ...(artwork.distributionRows?.length ? { distribution: artwork.distributionRows.map((r) => ({ uploadId: r.uploadId, page: r.page, quantity: r.quantity })) } : {}),
            ...(artwork.answerRows?.length ? { answers: artwork.answerRows.map((a) => ({ uploadId: a.uploadId, key: a.key, answer: a.answer })) } : {}),
        };
    }
    return {
        uploadId: ids[0],
        acknowledgements: (artwork.acknowledgements || []).filter((a) => a.uploadId === ids[0]).map((a) => ({ key: a.key })),
        ...(artwork.distribution?.length ? { distribution: artwork.distribution } : {}),
        ...(artwork.answers?.length ? { answers: artwork.answers } : {}),
    };
}

/** Body für POST …/attach (Vertrag 0.4, ab 0.9 mit uploadIds[] bei mehreren Dateien). */
export function attachPayload(artwork) {
    return fileFields(artwork);
}

const fmtDate = (iso, locale) => {
    try { return new Intl.DateTimeFormat(locale, { dateStyle: 'long', timeZone: 'Europe/Berlin' }).format(new Date(iso)); } catch (e) { return iso; }
};
const fmtNum = (n, locale) => new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(n);

/** Kopf: Bestellung und Position. */
export function renderHead(link, { t }) {
    if (!link) return '';
    const pos = link.lineItem?.position ? `${t('link.position', { position: link.lineItem.position })} · ` : '';
    return `<p class="lp-link__order">${esc(t('link.order', { number: link.orderNumber }))} · ${esc(pos)}${esc(link.lineItem?.label || '')}</p>`;
}

/** Fehlermeldung des Mitarbeiters (Absätze bleiben erhalten), abgelehnte Datei und Sollwerte. */
export function renderProblem(link, ctx) {
    const { t, locale } = ctx;
    const paragraphs = String(link.message?.text || '').split(/\n{2,}/).map((p) => `<p>${esc(p).replace(/\n/g, '<br>')}</p>`).join('');
    // Bei der abgelehnten Datei nur, was nicht in Ordnung war – ein „Alles in Ordnung“ der Schnellprüfung würde
    // verwirren, wenn ein Mitarbeiter sie von Hand abgelehnt hat
    const problems = (link.rejectedFile?.quickCheck?.results || []).filter((r) => r.status === 'error' || r.status === 'warning')
        .map((r) => ({ ...r, customerApproval: false }));
    const rejected = link.rejectedFile ? `
        <div class="lp-link__rejected">
            <p class="lp-link__label">${esc(t('link.rejectedFile', { name: link.rejectedFile.fileName }))}</p>
            ${problems.length ? `<ul class="lp-check__list">${problems.map((r) => `
                <li class="lp-check__item ${r.status === 'error' ? 'is-error' : 'is-warning'}">
                    <span class="lp-check__icon" aria-hidden="true">${r.status === 'error' ? '✕' : '!'}</span>
                    <div class="lp-check__body"><p class="lp-check__message"><span class="lp-sr">${esc(t(`check.status.${r.status}`))}: </span>${esc(r.message)}</p>
                    ${r.fix ? `<p class="lp-check__fix"><strong>${esc(t('check.fix'))}</strong> ${esc(r.fix)}</p>` : ''}</div>
                </li>`).join('')}</ul>` : ''}
        </div>` : '';
    const tg = link.target || {};
    const rows = [];
    if (tg.widthMm && tg.heightMm) rows.push([t('link.targetFormat'), `${fmtNum(tg.widthMm, locale)} × ${fmtNum(tg.heightMm, locale)} mm`]);
    if (tg.bleedMm != null) rows.push([t('link.targetBleed'), t('link.targetBleedValue', { mm: fmtNum(tg.bleedMm, locale), width: fmtNum(tg.widthMm + 2 * tg.bleedMm, locale), height: fmtNum(tg.heightMm + 2 * tg.bleedMm, locale) })]);
    if (tg.safetyMm != null) rows.push([t('link.targetSafety'), t('link.targetSafetyValue', { mm: fmtNum(tg.safetyMm, locale) })]);
    if (tg.quantity) rows.push([t('link.targetQuantity'), String(tg.quantity)]);
    if (tg.sides) rows.push([t('link.targetSides'), t(tg.sides > 1 ? 'link.sidesBoth' : 'link.sidesOne')]);
    const target = rows.length ? `
        <div class="lp-link__target">
            <p class="lp-link__label">${esc(t('link.targetTitle'))}</p>
            <dl>${rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>
        </div>` : '';
    return `
        <section class="lp-link__problem" aria-labelledby="lp-link-problem-title">
            <h2 class="h5" id="lp-link-problem-title">${esc(t('link.problemTitle'))}</h2>
            <div class="lp-link__message">${paragraphs}<p class="lp-link__date">${esc(t('link.messageDate', { date: fmtDate(link.message?.createdAt, locale) }))}</p></div>
            ${rejected}${target}
        </section>`;
}

/** Hinweis für Zustände ohne Upload. */
export function renderClosed(state, link, { t, locale }, mail) {
    const key = state === 'used' && isExchange(link) ? 'link.exchangeRequested'
        : { invalid: 'link.invalid', expired: 'link.expired', used: 'link.used', closed: 'link.closed' }[state];
    const type = state === 'used' ? 'success' : 'warning';
    const contact = state === 'used' ? '' : ` ${t('link.contact', { mail })}`;
    const until = state === 'expired' && link?.expiresAt ? ` ${t('link.expiredAt', { date: fmtDate(link.expiresAt, locale) })}` : '';
    return `<div class="alert alert-${type}" role="${type === 'success' ? 'status' : 'alert'}"><div class="alert-content-container">${esc(t(key) + until + contact)}</div></div>`;
}

/** Bereich „Neue Daten senden“. */
export function renderAttach(artwork, { t }, expiresAt, locale, exchange = false) {
    const blocker = attachBlocker(artwork);
    const reason = blocker ? `<p class="lp-link__attach-reason" id="lp-link-attach-reason">${esc(t(`link.attachBlocked.${blocker}`))}</p>` : '';
    const until = expiresAt ? `<p class="lp-link__until">${esc(t('link.validUntil', { date: fmtDate(expiresAt, locale) }))}</p>` : '';
    return `
        <div class="lp-link__attach">
            <button type="button" class="btn btn-primary" data-lp-link-attach${blocker ? ' disabled aria-describedby="lp-link-attach-reason"' : ''}>${esc(t(exchange ? 'link.attachExchange' : 'link.attach'))}</button>
            ${reason}
            <p class="lp-link__attach-hint">${esc(t(exchange ? 'link.attachHintExchange' : 'link.attachHint'))}</p>
            ${until}
        </div>`;
}
