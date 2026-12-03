/**
 * Druckdaten im Kundenkonto (U8, U9, Vertrag 0.7: account-artwork.schema.json).
 * Rein funktional: Text je Status, Anzeige je Position, Sperrgrund und Body für POST …/attach, Kurzstand in der
 * Bestellübersicht. Der Upload ist der gewohnte Baustein mit Ziel { orderLineItemId } (context link, meldet seinen
 * Stand mit ldProba:linkArtwork); die Freigabe im Konto nutzt die Bausteine der Freigabeseite (approval.plugin.js).
 */
import { esc } from './render.js';
import { attachBlocker as linkAttachBlocker } from './link.js';

/** Ereignis nach einer Entscheidung über den Korrekturabzug im Konto: detail { orderLineItemId, approval } */
export const PROBA_ACCOUNT_APPROVAL_DECIDED = 'ldProba:accountApprovalDecided';

const STATUS_ICON = {
    missing: '!', external_pending: '…', in_work: '…', checking: '…', manual_review: '…', customer_action: '!',
    question: '?', awaiting_approval: '!', approved: '✓', released: '✓', exchange_requested: '…',
};
const STATUS_TONE = {
    missing: 'warning', customer_action: 'warning', question: 'warning', awaiting_approval: 'warning',
    approved: 'ok', released: 'ok',
};

/** Sperrgrund für „senden“: wie auf der Link-Seite, dazu 'blocked', wenn canUpload false ist. */
export function attachBlocker(item, artwork) {
    if (!item?.canUpload) return 'blocked';
    return linkAttachBlocker(artwork);
}

/** Body für POST /ld-proba/account/line-item/{id}/attach (Vertrag 0.7: currentVersionId Pflicht, null ohne Datei). */
export function attachPayload(item, artwork) {
    const uploadId = artwork.uploadIds[0];
    return {
        uploadId,
        currentVersionId: item?.currentFile?.versionId ?? null,
        acknowledgements: (artwork.acknowledgements || []).filter((a) => a.uploadId === uploadId).map((a) => ({ key: a.key })),
        ...(artwork.distribution?.length ? { distribution: artwork.distribution } : {}),
        ...(artwork.answers?.length ? { answers: artwork.answers } : {}),
    };
}

/**
 * Antwort auf einen Fehler von attach: { item } = neuer Stand (meta.item bei 409), { reload: true } = Stand neu laden,
 * { gone: true } = Position nicht (mehr) sichtbar, sonst { message }.
 */
export function errorOutcome(error) {
    const first = error?.errors?.[0] || {};
    const code = error?.code || first.code || null;
    if (code === 'PROBA__VERSION_OUTDATED' || code === 'PROBA__UPLOAD_NOT_ALLOWED') {
        return first.meta?.item ? { item: first.meta.item, notice: `account.error.${code === 'PROBA__VERSION_OUTDATED' ? 'outdated' : 'notAllowed'}` }
            : { reload: true, notice: `account.error.${code === 'PROBA__VERSION_OUTDATED' ? 'outdated' : 'notAllowed'}` };
    }
    if (code === 'PROBA__ORDER_NOT_FOUND' || code === 'PROBA__LINE_ITEM_NOT_FOUND') return { gone: true };
    return { message: first.detail || null };
}

const fmtDate = (iso, locale) => {
    try { return new Intl.DateTimeFormat(locale, { dateStyle: 'long' }).format(new Date(iso)); } catch (e) { return iso; }
};
const paragraphs = (text) => String(text || '').split(/\n{2,}/).map((p) => `<p>${esc(p).replace(/\n/g, '<br>')}</p>`).join('');
const withBase = (url, base) => (!url ? null : /^https?:\/\//.test(url) ? url : `${String(base || '').replace(/\/$/, '')}${url}`);

/** Status als Zeile mit Symbol und Text (nie nur Farbe). */
export function renderStatus(item, { t }) {
    const tone = STATUS_TONE[item.status] || 'info';
    return `<p class="lp-account__status is-${tone}"><span class="lp-account__icon" aria-hidden="true">${STATUS_ICON[item.status] || 'i'}</span> `
        + `<span class="lp-sr">${esc(t('account.statusLabel'))}: </span>${esc(t(`account.status.${item.status}`))}</p>`;
}

/** Nachricht an den Kunden (Fehlermeldung oder Rückfrage); bei der Rückfrage mit Antwort per Mail (Q38). */
export function renderMessage(item, { t, locale }) {
    const m = item.message;
    if (!m?.text) return '';
    const from = m.author ? t('account.messageFrom', { name: m.author, date: fmtDate(m.createdAt, locale) }) : t('account.messageDate', { date: fmtDate(m.createdAt, locale) });
    let answer = '';
    if (m.kind === 'question') {
        const subject = encodeURIComponent(t('account.answerSubject', { position: item.position || '', label: item.label }));
        const link = `<a href="mailto:${esc(item.contactEmail)}?subject=${esc(subject)}">${esc(item.contactEmail)}</a>`;
        answer = `<p class="lp-account__answer">${esc(t('account.answerByMail', { mail: '%LP_MAIL%' })).replace('%LP_MAIL%', link)}</p>`;
    }
    return `
        <div class="lp-account__message is-${m.kind}">
            <p class="lp-account__label">${esc(t(m.kind === 'question' ? 'account.questionTitle' : 'account.rejectionTitle'))}</p>
            ${paragraphs(m.text)}
            <p class="lp-account__date">${esc(from)}</p>
            ${answer}
        </div>`;
}

/** Aktuelle Datei mit Version und Herunterladen (Q40). */
export function renderFile(item, { t, locale, storefrontUrl = '' }) {
    const f = item.currentFile;
    if (!f) return `<p class="lp-account__file is-none">${esc(t('account.noFile'))}</p>`;
    const source = f.source === 'staff' ? ` · ${t('account.sourceStaff')}` : f.source === 'reorder' ? ` · ${t('account.sourceReorder')}` : '';
    const url = withBase(f.fileUrl, storefrontUrl);
    const name = url ? `<a href="${esc(url)}" target="_blank" rel="noopener">${esc(f.fileName)}</a>` : esc(f.fileName);
    return `<p class="lp-account__file">${esc(t('account.currentFile', { version: f.versionNumber }))}: ${name} `
        + `<span class="lp-account__meta">(${esc(t('account.uploadedAt', { date: fmtDate(f.uploadedAt, locale) }))}${esc(source)})</span></p>`;
}

/** Nachbestellung mit übernommenen Druckdaten (Store-API 0.7.2, Q49): deutlicher Hinweis mit Quelle und Dateiname. */
export function renderReuse(item, { t }) {
    const r = item.reuse;
    if (!r || !r.sourceOrderNumber) return '';
    const text = t('account.reuse.text', { order: r.sourceOrderNumber, file: r.fileName || '' });
    const more = r.sameTarget === false ? ` ${t('account.reuse.changed')}` : '';
    return `<div class="alert alert-info lp-account__reuse" role="note"><div class="alert-content-container">`
        + `<strong>${esc(t('account.reuse.title'))}</strong> ${esc(text)}${esc(more)}</div></div>`;
}

/** Stand einer Anfrage zum Datentausch (U9). */
export function renderExchange(item, { t, locale }) {
    const x = item.exchangeRequest;
    if (!x) return '';
    const date = fmtDate(x.decidedAt || x.requestedAt, locale);
    const text = x.text ? `<p class="lp-account__exchange-text">${esc(x.text)}</p>` : '';
    return `<div class="lp-account__exchange is-${x.status}"><p>${esc(t(`account.exchange.${x.status}`, { name: x.fileName, date }))}</p>${text}</div>`;
}

/** Hinweise: Liefertermin, warum gerade nichts hochgeladen werden kann, Datentausch vor dem Upload. */
export function renderNotes(item, { t }) {
    const notes = [];
    if (item.deliveryNote) notes.push(`<p class="lp-account__note">${esc(item.deliveryNote)}</p>`);
    if (!item.canUpload && item.uploadBlockedReason) notes.push(`<p class="lp-account__note">${esc(t(`account.blocked.${item.uploadBlockedReason}`))}</p>`);
    if (item.canUpload && item.status === 'approved') notes.push(`<p class="lp-account__note">${esc(t('account.approvedUploadNote'))}</p>`);
    return notes.join('');
}

/** Knöpfe: Freigabe öffnen (awaiting_approval), Upload aufklappen (canUpload). */
export function renderActions(item, { t }, open = false) {
    const buttons = [];
    if (item.nextAction === 'approve') {
        buttons.push(`<button type="button" class="btn btn-primary btn-sm" data-lp-account-approve>${esc(t('account.openApproval'))}</button>`);
    }
    if (item.canUpload) {
        const key = item.exchange ? 'account.openExchange' : item.currentFile ? 'account.openUpload' : 'account.openFirstUpload';
        const primary = item.nextAction === 'upload' ? 'btn-primary' : 'btn-outline-primary';
        buttons.push(`<button type="button" class="btn ${primary} btn-sm" data-lp-account-toggle aria-expanded="${open ? 'true' : 'false'}">${esc(t(key))}</button>`);
    }
    return buttons.length ? `<div class="lp-account__actions">${buttons.join('')}</div>` : '';
}

/** Ganze Position (ohne Upload-Baustein, der steht im Twig darunter). */
export function renderLine(item, ctx, open = false) {
    return `
        <div class="lp-account__head">
            <p class="lp-account__title">${esc(ctx.t('account.title'))}</p>
            ${renderStatus(item, ctx)}
        </div>
        ${renderReuse(item, ctx)}
        ${renderMessage(item, ctx)}
        ${renderFile(item, ctx)}
        ${renderExchange(item, ctx)}
        ${renderNotes(item, ctx)}
        ${renderActions(item, ctx, open)}`;
}

/** Bereich „senden“ unter dem Upload: Knopf mit Sperrgrund. */
export function renderSend(item, artwork, { t }) {
    const blocker = attachBlocker(item, artwork);
    const reason = blocker && blocker !== 'blocked' ? `<p class="lp-account__reason" id="lp-account-reason-${esc(item.orderLineItemId)}">${esc(t(`link.attachBlocked.${blocker}`))}</p>` : '';
    const label = item.exchange ? 'account.sendExchange' : 'account.send';
    const hint = item.exchange ? 'link.attachHintExchange' : 'account.sendHint';
    return `
        <div class="lp-account__send">
            <button type="button" class="btn btn-primary" data-lp-account-send${blocker ? ` disabled aria-describedby="lp-account-reason-${esc(item.orderLineItemId)}"` : ''}>${esc(t(label))}</button>
            ${reason}
            <p class="lp-account__hint">${esc(t(hint))}</p>
        </div>`;
}

/** Bestätigung nach dem Senden. */
export function renderSent(item, { t }) {
    const key = item.status === 'exchange_requested' ? 'account.sentExchange' : 'account.sent';
    return `<div class="alert alert-success" role="status" tabindex="-1"><div class="alert-content-container">${esc(t(key))}</div></div>`;
}

/** Stände ohne Handlungsbedarf in der Übersicht (Store-API 0.7.1, F5/Q45); released = erledigt aus Kundensicht. */
const BADGE_STAGE = { in_work: 'info', checking: 'info', manual_review: 'info', approved: 'ok', exchange_requested: 'info', released: 'ok' };

/**
 * Kurzstand in der Bestellübersicht: Handlungsbedarf mit „!“; sonst der Stand der Bestellung (sichtbar, nicht grau),
 * leer ohne Stand (Server vor 0.7.1).
 */
export function renderBadge(summary, { t }) {
    if (!summary) return '';
    if (summary.open && summary.nextAction) {
        const text = t(`account.badge.${summary.nextAction}`) + (summary.open > 1 ? ` ${t('account.badgeMore', { count: summary.open - 1 })}` : '');
        return `<span class="lp-account-badge"><span aria-hidden="true">!</span> ${esc(text)}</span>`;
    }
    const tone = BADGE_STAGE[summary.status];
    if (!tone) return '';
    return `<span class="lp-account-badge lp-account-badge--${tone}"><span class="lp-sr">${esc(t('account.statusLabel'))}: </span>${esc(t(`account.status.${summary.status}`))}</span>`;
}
