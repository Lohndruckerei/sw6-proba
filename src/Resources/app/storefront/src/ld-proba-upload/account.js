/**
 * Druckdaten im Kundenkonto (U8, U9, Vertrag 0.7: account-artwork.schema.json).
 * Rein funktional: Text je Status, Anzeige je Position, Sperrgrund und Body für POST …/attach, Kurzstand in der
 * Bestellübersicht. Der Upload ist der gewohnte Baustein mit Ziel { orderLineItemId } (context link, meldet seinen
 * Stand mit ldProba:linkArtwork); die Freigabe im Konto nutzt die Bausteine der Freigabeseite (approval.plugin.js).
 */
import { esc } from './render.js';
import { attachBlocker as linkAttachBlocker, fileFields } from './link.js';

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
    // ab 0.9: mehrere Dateien als uploadIds[] (fileFields aus link.js, gleich für alle attach-Wege)
    const { uploadId, uploadIds, ...rest } = fileFields(artwork);
    return {
        ...(uploadIds ? { uploadIds } : { uploadId }),
        currentVersionId: item?.currentFile?.versionId ?? null,
        ...rest,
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
    if (code === 'PROBA__NO_QUESTION_OPEN') {
        return first.meta?.item ? { item: first.meta.item, notice: 'account.error.noQuestion' } : { reload: true, notice: 'account.error.noQuestion' };
    }
    if (code === 'PROBA__ORDER_NOT_FOUND' || code === 'PROBA__LINE_ITEM_NOT_FOUND') return { gone: true };
    return { message: first.detail || null };
}

const fmtDate = (iso, locale) => {
    try { return new Intl.DateTimeFormat(locale, { dateStyle: 'long', timeZone: 'Europe/Berlin' }).format(new Date(iso)); } catch (e) { return iso; }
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
        // V-5 (Store-API 0.9.9): Antwort direkt im Konto; die E-Mail bleibt als Ausweg
        const subject = encodeURIComponent(t('account.answerSubject', { position: item.position || '', label: item.label }));
        const link = `<a href="mailto:${esc(item.contactEmail)}?subject=${esc(subject)}">${esc(item.contactEmail)}</a>`;
        const id = `lp-reply-${esc(item.orderLineItemId)}`;
        answer = `<div class="lp-account__reply">
            <label class="form-label" for="${id}">${esc(t('account.replyLabel'))}</label>
            <textarea class="form-control" id="${id}" rows="4" maxlength="5000" data-lp-reply-text aria-describedby="${id}-hint"></textarea>
            <p class="lp-account__hint" id="${id}-hint">${esc(t('account.replyHint'))}</p>
            <button type="button" class="btn btn-primary btn-sm" data-lp-account-reply>${esc(t('account.replySend'))}</button>
            <p class="lp-account__answer">${esc(t('account.answerByMailAlt', { mail: '%LP_MAIL%' })).replace('%LP_MAIL%', link)}</p>
        </div>`;
    }
    return `
        <div class="lp-account__message is-${m.kind}">
            <p class="lp-account__label">${esc(t(m.kind === 'question' ? 'account.questionTitle' : 'account.rejectionTitle'))}</p>
            ${paragraphs(m.text)}
            <p class="lp-account__date">${esc(from)}</p>
            ${answer}
        </div>`;
}

/**
 * Teile einer zusammengeführten Version (Store-API 0.9, p25-1 a): „Datei A: vorderseite.pdf (1 Seite)“. Nur der eigene
 * Dateiname des Kunden – `internalName` erscheint im Shop nie (p24-1 b, nur Partnerportal).
 */
export function renderParts(parts, { t }) {
    if (!Array.isArray(parts) || parts.length < 2) return '';
    const rows = parts.map((p) => {
        const pages = Number.isInteger(p.pageCount) ? ` (${t(p.pageCount === 1 ? 'account.partPage' : 'account.partPages', { count: p.pageCount })})` : '';
        return `<li>${esc(t('account.part', { part: String(p.key || '').toUpperCase(), name: p.fileName }))}${esc(pages)}</li>`;
    }).join('');
    return `<div class="lp-account__parts"><p class="lp-account__parts-title">${esc(t('account.partsMerged', { count: parts.length }))}</p><ul>${rows}</ul></div>`;
}

/** Aktuelle Datei mit Version und Herunterladen (Q40), ab 0.9 mit ihren Teilen. */
export function renderFile(item, ctx) {
    const { t, locale, storefrontUrl = '' } = ctx;
    const f = item.currentFile;
    if (!f) return `<p class="lp-account__file is-none">${esc(t('account.noFile'))}</p>`;
    const source = f.source === 'staff' ? ` · ${t('account.sourceStaff')}` : f.source === 'reorder' ? ` · ${t('account.sourceReorder')}` : '';
    const url = withBase(f.fileUrl, storefrontUrl);
    const name = url ? `<a href="${esc(url)}" target="_blank" rel="noopener">${esc(f.fileName)}</a>` : esc(f.fileName);
    return `<p class="lp-account__file">${esc(t('account.currentFile', { version: f.versionNumber }))}: ${name} `
        + `<span class="lp-account__meta">(${esc(t('account.uploadedAt', { date: fmtDate(f.uploadedAt, locale) }))}${esc(source)})</span></p>`
        + renderParts(f.parts, ctx);
}

/** Grundnummer „Bestellnummer - Position“ (Store-API 0.9) mit Hinweis, wofür sie gut ist. */
export function renderBaseNumber(item, { t }) {
    if (!item?.baseNumber) return '';
    return `<p class="lp-account__base"><span class="lp-account__label-inline">${esc(t('account.baseNumber'))}</span> `
        + `<strong>${esc(item.baseNumber)}</strong><span class="lp-account__base-hint"> – ${esc(t('account.baseNumberHint'))}</span></p>`;
}

const VERSION_STATE_ICON = { current: '●', replaced: '○', requested: '…', declined: '✕' };

/** Versionen neueste zuerst (Server liefert so; zur Sicherheit nach Nummer sortiert). */
export function sortedVersions(versions) {
    return (Array.isArray(versions) ? [...versions] : []).sort((a, b) => (b.versionNumber || 0) - (a.versionNumber || 0));
}

/**
 * Versionsliste der Position (Store-API 0.9 (3)): je Version Kunden-Dateiname, Datum, Herkunft, Stand und Freigabe;
 * eingeklappt, damit die aktuelle Datei oben bleibt. Kein interner Name im Shop (p24-1 b).
 */
export function renderVersions(item, ctx) {
    const { t, locale, storefrontUrl = '' } = ctx;
    const list = sortedVersions(item?.versions);
    if (!list.length) return '';
    const rows = list.map((v) => {
        const names = Array.isArray(v.parts) && v.parts.length > 1 ? v.parts.map((p) => p.fileName).join(' + ') : v.fileName;
        const facts = [
            t('account.uploadedAt', { date: fmtDate(v.uploadedAt, locale) }),
            t(`account.versions.source.${v.source}`),
        ];
        const approved = v.approved
            ? `<span class="lp-account__version-approved"><span aria-hidden="true">✓</span> ${esc(t('account.versions.approved', { date: v.approvedAt ? fmtDate(v.approvedAt, locale) : '' }).trim())}${v.approvedBy ? ` ${esc(t(`account.versions.approvedBy.${v.approvedBy}`))}` : ''}</span>`
            : `<span class="lp-account__version-open">${esc(t('account.versions.notApproved'))}</span>`;
        const proof = v.proofUrl ? ` · <a href="${esc(withBase(v.proofUrl, storefrontUrl))}" target="_blank" rel="noopener">${esc(t('account.versions.proof'))}</a>` : '';
        return `<li class="lp-account__version is-${esc(v.state)}">
                <p class="lp-account__version-head"><strong>${esc(t('account.versions.label', { version: v.versionNumber }))}</strong> · ${esc(names)}</p>
                <p class="lp-account__version-meta">${esc(facts.join(' · '))}</p>
                <p class="lp-account__version-state"><span aria-hidden="true">${VERSION_STATE_ICON[v.state] || ''}</span> ${esc(t(`account.versions.state.${v.state}`))} · ${approved}${proof}</p>
            </li>`;
    }).join('');
    return `
        <details class="lp-account__versions">
            <summary>${esc(t('account.versions.title', { count: list.length }))}</summary>
            <p class="lp-account__hint">${esc(t('account.versions.hint'))}</p>
            <ul class="lp-account__version-list">${rows}</ul>
        </details>`;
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

/**
 * W-6 (Volltest 3): Führt Ordo den Auftragsstand (ctx.ordo), zeigt Proba nach der Übergabe keinen eigenen Stand mehr –
 * „In der Produktion“ bliebe sonst auch an versendeten und abgeschlossenen Bestellungen stehen.
 */
export const hidesStatus = (status, ctx) => !!ctx.ordo && status === 'released';

/** Ganze Position (ohne Upload-Baustein, der steht im Twig darunter). */
export function renderLine(item, ctx, open = false) {
    return `
        <div class="lp-account__head">
            <p class="lp-account__title">${esc(ctx.t('account.title'))}</p>
            ${hidesStatus(item.status, ctx) ? '' : renderStatus(item, ctx)}
        </div>
        ${renderBaseNumber(item, ctx)}
        ${renderReuse(item, ctx)}
        ${renderMessage(item, ctx)}
        ${renderFile(item, ctx)}
        ${renderVersions(item, ctx)}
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

/** Antwort auf eine Rückfrage: Text und Stand, auf den der Kunde antwortet (Store-API 0.9.9). */
export function replyPayload(item, text) {
    return { text: String(text || '').trim(), currentVersionId: item.currentFile?.versionId ?? null };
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
export function renderBadge(summary, { t, ordo = false }) {
    if (!summary) return '';
    if (summary.open && summary.nextAction) {
        const text = t(`account.badge.${summary.nextAction}`) + (summary.open > 1 ? ` ${t('account.badgeMore', { count: summary.open - 1 })}` : '');
        return `<span class="lp-account-badge"><span aria-hidden="true">!</span> ${esc(text)}</span>`;
    }
    const tone = BADGE_STAGE[summary.status];
    if (!tone || hidesStatus(summary.status, { ordo })) return '';
    return `<span class="lp-account-badge lp-account-badge--${tone}"><span class="lp-sr">${esc(t('account.statusLabel'))}: </span>${esc(t(`account.status.${summary.status}`))}</span>`;
}
