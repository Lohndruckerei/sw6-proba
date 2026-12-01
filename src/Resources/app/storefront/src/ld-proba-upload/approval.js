/**
 * Seite „Druckfreigabe“ aus dem Link der Druckfreigabe-Mail (K2, Vertrag 0.5: approval.schema.json).
 * Rein funktional: Zustand der Seite, Sperrgründe, Body für POST …/decide und HTML der Abschnitte.
 *
 * Der Kunde wählt „Freigeben“ (Hinweise bestätigen, Wortlaut bestätigen, Name optional) oder „Änderung gewünscht“
 * (Kommentar und/oder neue Datei über den gewohnten Upload-Baustein, Ziel { approvalToken }). Der Upload-Baustein
 * meldet seinen Stand wie auf der Link-Seite mit `ldProba:linkArtwork` (link.js).
 */
import { esc } from './render.js';
import { renderPreview } from './preview.js';
import { extensionOf } from './validate.js';

export const APPROVE = 'approve';
/** Vorsilbe der IDs; im Kundenkonto je Position eigene (ctx.uid), damit mehrere Freigaben auf einer Seite gehen */
export const UID = 'lp-approval';
export const REJECT = 'reject';

/** Zustand der Seite: invalid (unbekannt), open, approved, rejected, expired, superseded. */
export function pageState(approval) {
    if (!approval) return 'invalid';
    if (['approved', 'rejected', 'expired', 'superseded'].includes(approval.state)) return approval.state;
    return approval.canDecide === false ? 'expired' : 'open';
}

/** Leerer Stand des Formulars; der Name ist mit dem Namen aus der Bestellung vorbelegt (Q26, Vertrag 0.5.2). */
export function emptyForm(approval = null) {
    return { choice: null, acks: [], confirmed: false, name: String(approval?.customerName || '').trim(), comment: '' };
}

/** Dateityp für die Vorschau aus dem Dateinamen (wie upload.type). */
export function proofType(fileName) {
    const ext = extensionOf(fileName || '');
    if (ext === 'jpeg') return 'jpg';
    return ext;
}

/**
 * Der Korrekturabzug in der Form eines Uploads, damit renderPreview() (preview.js) ihn zeichnen kann.
 * Vorschaubilder des Servers kommen von /ld-proba/approval/{token}/preview/{page}.
 */
export function proofAsUpload(approval, token) {
    const p = approval?.proof;
    if (!p) return null;
    return {
        id: p.versionId,
        fileName: p.fileName,
        type: proofType(p.fileName),
        pageCount: p.pageCount,
        pageList: p.pageList || [],
        // Im Kundenkonto (ohne Token) gibt es keine Route für Vorschaubilder (Vertrag 0.7): dann über die Datei im Browser
        preview: {
            server: !!p.preview?.server && !!token,
            browser: !!p.preview?.browser,
            fileUrl: p.preview?.fileUrl || null,
            previewBase: token ? `/ld-proba/approval/${encodeURIComponent(token)}/preview` : null,
        },
    };
}

/** Hinweise, die noch nicht bestätigt sind (Schlüssel). */
export function openAcknowledgements(approval, form) {
    return (approval?.acknowledgements || []).map((a) => a.key).filter((k) => !(form?.acks || []).includes(k));
}

/**
 * Warum der Knopf gesperrt ist: 'choose' | 'acknowledgement' | 'confirm' | 'uploading' | 'approval' | 'question' |
 * 'comment' | null. `artwork` = Stand des Upload-Bausteins { uploadIds, uploading, openApprovals, questionOpen }.
 */
export function decisionBlocker(approval, form, artwork = {}) {
    if (form?.choice === APPROVE) {
        if (openAcknowledgements(approval, form).length) return 'acknowledgement';
        if (!form.confirmed) return 'confirm';
        return null;
    }
    if (form?.choice === REJECT) {
        if (artwork.uploading) return 'uploading';
        const file = approval?.canUpload !== false && (artwork.uploadIds || []).length > 0;
        if (file && (artwork.openApprovals || 0) > 0) return 'approval';
        if (file && artwork.questionOpen) return 'question';
        if (!file && !String(form.comment || '').trim()) return 'comment';
        return null;
    }
    return 'choose';
}

/** Body für POST /ld-proba/approval/{token}/decide (Vertrag 0.5). */
export function decidePayload(approval, form, artwork = {}) {
    const name = String(form.name || '').trim() || null;
    const comment = String(form.comment || '').trim() || null;
    if (form.choice === APPROVE) {
        return {
            decision: APPROVE,
            versionId: approval.proof.versionId,
            approvalTextHash: approval.approvalText.hash,
            acknowledgements: (approval.acknowledgements || []).filter((a) => form.acks.includes(a.key)).map((a) => ({ key: a.key })),
            name,
        };
    }
    const uploadId = approval.canUpload !== false ? (artwork.uploadIds || [])[0] : undefined;
    return {
        decision: REJECT,
        versionId: approval.proof.versionId,
        name,
        comment,
        ...(uploadId ? {
            uploadId,
            // Hinweise der neuen Datei wie beim attach (S9)
            acknowledgements: (artwork.acknowledgements || []).filter((a) => a.uploadId === uploadId).map((a) => ({ key: a.key })),
            ...(artwork.distribution?.length ? { distribution: artwork.distribution } : {}),
            ...(artwork.answers?.length ? { answers: artwork.answers } : {}),
        } : {}),
    };
}

/**
 * Antwort auf einen Fehler von decide: { state } = Seite neu zeichnen mit diesem Zustand, { reload: true } = Stand neu
 * laden (Korrekturabzug überholt oder Wortlaut geändert, meta.approval wenn vorhanden), sonst { message }.
 */
export function errorOutcome(error) {
    const code = error?.code || error?.errors?.[0]?.code || null;
    if (code === 'PROBA__APPROVAL_EXPIRED') return { state: 'expired' };
    if (code === 'PROBA__APPROVAL_DECIDED') return { reload: true, notice: 'approval.decidedMeanwhile' };
    if (code === 'PROBA__APPROVAL_SUPERSEDED' || code === 'PROBA__APPROVAL_TEXT_CHANGED') {
        return { reload: true, approval: error?.errors?.[0]?.meta?.approval || null, notice: 'approval.changed' };
    }
    if (code === 'PROBA__APPROVAL_INVALID' || error?.status === 404) return { state: 'invalid' };
    return { message: error?.errors?.[0]?.detail || null };
}

const fmtDate = (iso, locale, withTime = false) => {
    try {
        return new Intl.DateTimeFormat(locale, withTime ? { dateStyle: 'long', timeStyle: 'short' } : { dateStyle: 'long' }).format(new Date(iso));
    } catch (e) { return iso; }
};
const fmtNum = (n, locale) => new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(n);
const paragraphs = (text) => String(text || '').split(/\n{2,}/).map((p) => `<p>${esc(p).replace(/\n/g, '<br>')}</p>`).join('');
const alert = (type, html, role = type === 'success' ? 'status' : 'alert') =>
    `<div class="alert alert-${type}" role="${role}"><div class="alert-content-container">${html}</div></div>`;

/** Kopf: Bestellung, Position, Artikel. */
export function renderHead(approval, { t }) {
    if (!approval) return '';
    const pos = approval.lineItem?.position ? `${t('approval.position', { position: approval.lineItem.position })} · ` : '';
    return `<p class="lp-approval__order">${esc(t('approval.order', { number: approval.orderNumber }))} · ${esc(pos)}${esc(approval.lineItem?.label || '')}</p>`;
}

/** Hinweis zum Zustand (alles außer open). */
export function renderStatus(state, approval, { t, locale }, mail) {
    const contact = esc(t('approval.contact', { mail: approval?.contactEmail || mail }));
    switch (state) {
        case 'invalid': return alert('warning', `${esc(t('approval.invalid'))} ${contact}`);
        case 'expired': {
            const until = approval?.expiresAt ? ` ${esc(t('approval.expiredAt', { date: fmtDate(approval.expiresAt, locale) }))}` : '';
            // Wie bekommt der Kunde einen neuen Link? Mailadresse anklickbar, Bestellnummer im Betreff
            const address = approval?.contactEmail || mail;
            const number = approval?.orderNumber || '';
            const subject = encodeURIComponent(t('approval.mailSubject', { number }));
            const link = `<a href="mailto:${esc(address)}?subject=${esc(subject)}">${esc(address)}</a>`;
            const newLink = esc(t('approval.expiredNewLink', { mail: '%LP_MAIL%', number })).replace('%LP_MAIL%', link);
            return alert('warning', `${esc(t('approval.expired'))}${until} ${newLink}`);
        }
        case 'superseded': return alert('info', esc(t('approval.superseded')), 'status');
        case 'approved': {
            const d = approval?.decision;
            const who = d?.name ? ` ${esc(t('approval.approvedBy', { name: d.name }))}` : '';
            const when = d?.decidedAt ? ` ${esc(t('approval.decidedAt', { date: fmtDate(d.decidedAt, locale, true) }))}` : '';
            return alert('success', `<strong>${esc(t('approval.approved'))}</strong>${when}${who} ${esc(t('approval.approvedNext'))}`);
        }
        case 'rejected': {
            const d = approval?.decision;
            const when = d?.decidedAt ? ` ${esc(t('approval.decidedAt', { date: fmtDate(d.decidedAt, locale, true) }))}` : '';
            const next = esc(t(d?.newVersion ? 'approval.rejectedNewFile' : 'approval.rejectedComment'));
            const comment = d?.comment ? `<blockquote class="lp-approval__comment">${paragraphs(d.comment)}</blockquote>` : '';
            return alert('success', `<strong>${esc(t('approval.rejected'))}</strong>${when} ${next}${comment}`);
        }
        default: return '';
    }
}

/** Begleittext des Mitarbeiters. */
export function renderMessage(approval, { t, locale }) {
    const m = approval?.message;
    if (!m?.text) return '';
    const from = m.author ? t('approval.messageFrom', { name: m.author, date: fmtDate(m.createdAt, locale) }) : t('approval.messageDate', { date: fmtDate(m.createdAt, locale) });
    return `
        <div class="lp-approval__message">
            ${paragraphs(m.text)}
            <p class="lp-approval__date">${esc(from)}</p>
        </div>`;
}

/** Korrekturabzug: Version, Datei, Vorschau je Seite (Linien wie beim Upload), Link zum Öffnen der Datei. */
export function renderProof(approval, token, ctx) {
    const { t, storefrontUrl = '' } = ctx;
    const u = ctx.uid || UID;
    const upload = proofAsUpload(approval, token);
    if (!upload) return '';
    const p = approval.proof;
    const pages = Math.max(1, p.pageCount || upload.pageList.length || 1);
    const figures = [];
    for (let page = 1; page <= pages; page++) {
        const html = renderPreview(upload, { ...ctx, page });
        if (!html) continue;
        const label = pages > 1 ? `<p class="lp-approval__page">${esc(t(approval.summary?.sides > 1 ? (page % 2 ? 'approval.pageFront' : 'approval.pageBack') : 'approval.page', { page }))}</p>` : '';
        figures.push(`<div class="lp-approval__figure">${label}${html}</div>`);
    }
    const base = String(storefrontUrl || '').replace(/\/$/, '');
    const url = p.preview?.browser && p.preview?.fileUrl ? (/^https?:\/\//.test(p.preview.fileUrl) ? p.preview.fileUrl : `${base}${p.preview.fileUrl}`) : null;
    const open = url ? `<p class="lp-approval__open"><a href="${esc(url)}" target="_blank" rel="noopener">${esc(t('approval.openFile', { name: p.fileName }))}</a></p>` : '';
    const none = figures.length ? '' : `<p class="lp-approval__none">${esc(t('approval.noPreview'))}</p>`;
    return `
        <section class="lp-approval__proof" aria-labelledby="${u}-proof-title">
            <h2 class="h5" id="${u}-proof-title">${esc(t('approval.proofTitle', { version: p.version }))}</h2>
            <p class="lp-approval__file">${esc(p.fileName)} · ${esc(t(pages > 1 ? 'approval.pages' : 'approval.onePage', { pages }))}</p>
            <div class="lp-approval__figures">${figures.join('')}</div>
            ${none}${open}
        </section>`;
}

const CHECK_ICON = { ok: '✓', warning: '!', info: 'i' };

/** Was gedruckt wird: Maße, Seiten, Aufteilung, Schneidlinie und Checkliste in Kundensprache. */
export function renderSummary(approval, { t, locale, uid: u = UID }) {
    const s = approval?.summary || {};
    const rows = [];
    if (s.widthMm && s.heightMm) rows.push([t('approval.format'), `${fmtNum(s.widthMm, locale)} × ${fmtNum(s.heightMm, locale)} mm`]);
    if (approval?.lineItem?.quantity) rows.push([t('approval.quantity'), String(approval.lineItem.quantity)]);
    if (s.sides) rows.push([t('approval.sides'), t(s.sides > 1 ? 'approval.sidesBoth' : 'approval.sidesOne')]);
    if ((s.distribution || []).length > 1) {
        rows.push([t('approval.distribution'), s.distribution.map((d) => t('approval.distributionRow', { page: d.page, quantity: d.quantity })).join(', ')]);
    }
    if (s.cutContourColor) rows.push([t('approval.cutContour'), s.cutContourColor]);
    const checks = (s.checks || []).map((c) => `
        <li class="lp-check__item is-${c.status === 'ok' ? 'ok' : c.status === 'warning' ? 'warning' : 'info'}">
            <span class="lp-check__icon" aria-hidden="true">${CHECK_ICON[c.status] || 'i'}</span>
            <div class="lp-check__body"><p class="lp-check__message"><span class="lp-sr">${esc(t(`approval.checkStatus.${c.status}`))}: </span>${esc(c.label)}</p>
            ${c.text ? `<p class="lp-check__fix">${esc(c.text)}</p>` : ''}</div>
        </li>`).join('');
    if (!rows.length && !checks) return '';
    return `
        <section class="lp-approval__summary" aria-labelledby="${u}-summary-title">
            <h2 class="h5" id="${u}-summary-title">${esc(t('approval.summaryTitle'))}</h2>
            ${rows.length ? `<dl>${rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>` : ''}
            ${checks ? `<ul class="lp-check lp-check__list">${checks}</ul>` : ''}
        </section>`;
}

/** Wahl „Freigeben“ / „Änderung gewünscht“ (einmal gezeichnet; Tastatur: Pfeiltasten in der Gruppe). */
export function renderChoice({ t, uid: u = UID }) {
    const opt = (value, label, hint) => `
        <label class="lp-approval__option">
            <input type="radio" name="${u}-choice" value="${value}" data-lp-approval-choice>
            <span><strong>${esc(label)}</strong><br><span class="lp-approval__hint">${esc(hint)}</span></span>
        </label>`;
    return `
        <fieldset class="lp-approval__choice">
            <legend class="h5">${esc(t('approval.choiceTitle'))}</legend>
            ${opt(APPROVE, t('approval.choiceApprove'), t('approval.choiceApproveHint'))}
            ${opt(REJECT, t('approval.choiceReject'), t('approval.choiceRejectHint'))}
        </fieldset>`;
}

/** Bereich „Freigeben“: Hinweise, Wortlaut der Freigabe, Name (vorbelegt mit customerName, änderbar). */
export function renderApprovePanel(approval, { t, uid: u = UID }) {
    const name = String(approval.customerName || '').trim();
    const acks = (approval.acknowledgements || []).map((a, i) => `
        <div class="lp-approval__ack">
            <p class="lp-approval__ack-message"><span class="lp-check__icon" aria-hidden="true">!</span> ${esc(a.message)}</p>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="${u}-ack-${i}" value="${esc(a.key)}" data-lp-approval-ack>
                <label class="form-check-label" for="${u}-ack-${i}">${esc(a.text)}</label>
            </div>
        </div>`).join('');
    return `
        ${acks ? `<div class="lp-approval__acks"><p class="lp-approval__label">${esc(t('approval.acksTitle'))}</p>${acks}</div>` : ''}
        <div class="form-check lp-approval__confirm">
            <input class="form-check-input" type="checkbox" id="${u}-confirm" data-lp-approval-confirm>
            <label class="form-check-label" for="${u}-confirm">${esc(approval.approvalText?.text || '')}</label>
        </div>
        <div class="lp-approval__name">
            <label class="form-label" for="${u}-name">${esc(t('approval.name'))}</label>
            <input class="form-control" type="text" id="${u}-name" maxlength="255" autocomplete="name" value="${esc(name)}" data-lp-approval-name aria-describedby="${u}-name-help">
            <p class="form-text" id="${u}-name-help">${esc(t(name ? 'approval.nameHelpPrefilled' : 'approval.nameHelp'))}</p>
        </div>`;
}

/** Bereich „Änderung gewünscht“: Kommentar (der Upload-Baustein steht im Twig darunter). */
export function renderComment(approval, { t, uid: u = UID }) {
    const help = approval.canUpload === false ? 'approval.commentHelpNoUpload' : 'approval.commentHelp';
    return `
        <div class="lp-approval__comment-field">
            <label class="form-label" for="${u}-comment">${esc(t('approval.comment'))}</label>
            <textarea class="form-control" id="${u}-comment" rows="4" maxlength="5000" data-lp-approval-comment aria-describedby="${u}-comment-help"></textarea>
            <p class="form-text" id="${u}-comment-help">${esc(t(help))}</p>
        </div>`;
}

/** Knopf zum Absenden mit Sperrgrund und Gültigkeit des Links. */
export function renderSubmit(approval, form, artwork, { t, locale, uid: u = UID }) {
    const blocker = decisionBlocker(approval, form, artwork);
    const label = form.choice === REJECT ? 'approval.submitReject' : 'approval.submitApprove';
    const reason = blocker ? `<p class="lp-approval__reason" id="${u}-reason">${esc(t(`approval.blocked.${blocker}`))}</p>` : '';
    const until = approval.expiresAt ? `<p class="lp-approval__until">${esc(t('approval.validUntil', { date: fmtDate(approval.expiresAt, locale) }))}</p>` : '';
    return `
        <div class="lp-approval__submit">
            <button type="button" class="btn btn-primary" data-lp-approval-submit${blocker ? ` disabled aria-describedby="${u}-reason"` : ''}>${esc(t(label))}</button>
            ${reason}${until}
        </div>`;
}
