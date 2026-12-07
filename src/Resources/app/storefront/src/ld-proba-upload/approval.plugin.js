/**
 * Shopware-Storefront-Plugin „LdProbaApproval“: Seite „Druckfreigabe“ aus dem Link der Druckfreigabe-Mail
 * (K2, Vertrag 0.5, Route frontend.ld-proba.approval.page, ohne Login). Zeigt Begleittext, Korrekturabzug mit
 * Vorschau, was gedruckt wird, und die Entscheidung: Freigeben oder Änderung gewünscht (Kommentar und/oder neue Datei
 * über den Upload-Baustein mit Ziel { approvalToken }). Den Stand liefert die Seitenroute gleich mit (Option
 * `approval`, null = unbekannt).
 *
 * Im Kundenkonto (Vertrag 0.7, Option `orderLineItemId` statt `token`): Stand und Entscheidung über die Position
 * (/ld-proba/account/line-item/{id}/approval…), Upload mit Ziel { orderLineItemId }; nach der Entscheidung meldet das
 * Plugin ldProba:accountApprovalDecided, damit die Position im Konto ihren Stand neu lädt.
 */
import { StorefrontClient } from './api-client.js';
import {
    APPROVE, decidePayload, decisionBlocker, emptyForm, errorOutcome, pageState, REJECT,
    renderApprovePanel, renderChoice, renderComment, renderHead, renderMessage, renderProof, renderStatus, renderSubmit, renderSummary,
} from './approval.js';
import { PROBA_ACCOUNT_APPROVAL_DECIDED } from './account.js';
import { PROBA_LINK_ARTWORK, sameTarget } from './link.js';
import { renderPdfPage } from './pdf-render.js';
import { esc, translator } from './render.js';

export default class LdProbaApprovalPlugin extends window.PluginBaseClass {
    static options = {
        storefrontUrl: '',
        token: '',
        /** Kundenkonto: Bestellposition statt Token (Vertrag 0.7) */
        orderLineItemId: null,
        /** Stand aus der Seitenroute (approval.schema.json) oder null */
        approval: null,
        locale: 'de-DE',
        texts: {},
        /** Mailadresse für Rückfragen, falls der Stand keine mitbringt */
        mail: 'daten@lohndruckerei.eu',
        fake: false,
    };

    init() {
        this.t = translator(this.options.texts);
        this.approval = this.options.approval;
        this.form = emptyForm();
        this.artwork = { uploadIds: [], openApprovals: 0, uploading: false, acknowledgements: [] };
        this.pdfImages = new Map();
        const q = (s) => this.el.querySelector(s);
        this.dom = {
            head: q('[data-lp-approval-head]'),
            status: q('[data-lp-approval-status]'),
            message: q('[data-lp-approval-message]'),
            proof: q('[data-lp-approval-proof]'),
            summary: q('[data-lp-approval-summary]'),
            decision: q('[data-lp-approval-decision]'),
            choice: q('[data-lp-approval-choice-area]'),
            approve: q('[data-lp-approval-approve]'),
            reject: q('[data-lp-approval-reject]'),
            comment: q('[data-lp-approval-comment-area]'),
            upload: q('[data-lp-approval-upload]'),
            submit: q('[data-lp-approval-submit-area]'),
        };
        this.ready = this.start().catch((e) => console.error('[LdProbaApproval]', e));
    }

    async start() {
        this.client = await this.createClient();
        // Im Testbetrieb, im Konto oder wenn die Route keinen Stand mitgibt selbst laden
        if (this.client.isFake || this.approval === undefined || this.options.orderLineItemId) await this.reload();
        const target = this.options.orderLineItemId ? { orderLineItemId: this.options.orderLineItemId } : { approvalToken: this.options.token };
        document.addEventListener(PROBA_LINK_ARTWORK, (e) => {
            if (!sameTarget(e.detail?.target, target)) return;
            if (e.detail?.sourceEl && !this.el.contains(e.detail.sourceEl)) return;
            this.artwork = { ...this.artwork, ...(e.detail || {}) };
            this.renderSubmit();
        });
        this.el.addEventListener('change', (e) => this.onInput(e));
        this.el.addEventListener('input', (e) => this.onInput(e));
        this.el.addEventListener('click', (e) => {
            if (e.target.closest('[data-lp-approval-submit]')) this.submit();
        });
        this.render();
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        const { default: fixtures } = await import('./fake-fixtures.js');
        const { FakeClient } = await import('./fake-client.js');
        let storage = null;
        try { storage = window.localStorage; } catch (e) { storage = null; }
        return new FakeClient({ fixtures, storage, delayMs: 150 });
    }

    async reload() {
        const id = this.options.orderLineItemId;
        try {
            this.approval = id ? await this.client.accountApproval(id) : await this.client.approval(this.options.token);
        } catch (e) { this.approval = null; }
    }

    decide(payload) {
        const id = this.options.orderLineItemId;
        return id ? this.client.decideAccountApproval(id, payload) : this.client.decideApproval(this.options.token, payload);
    }

    ctx() {
        // Im Konto eigene ID-Vorsilbe je Position, damit zwei offene Freigaben einer Bestellung sich nicht stören
        const uid = this.options.orderLineItemId ? `lp-approval-${this.options.orderLineItemId}` : undefined;
        return { t: this.t, locale: this.options.locale, storefrontUrl: this.options.storefrontUrl, uid };
    }

    render() {
        const state = pageState(this.approval);
        const ctx = this.ctx();
        this.dom.head.innerHTML = renderHead(this.approval, ctx);
        this.dom.status.innerHTML = state === 'open' ? '' : renderStatus(state, this.approval, ctx, this.options.mail);
        // Bei abgelaufenen und überholten Links nur den Hinweis zeigen, damit niemand den alten Abzug für gültig hält
        const showProof = this.approval && ['open', 'approved', 'rejected'].includes(state);
        this.dom.message.innerHTML = state === 'open' ? renderMessage(this.approval, ctx) : '';
        this.dom.proof.innerHTML = showProof ? renderProof(this.approval, this.options.token, ctx) : '';
        this.dom.summary.innerHTML = showProof ? renderSummary(this.approval, ctx) : '';
        this.hydratePdfPreviews();
        const open = state === 'open';
        this.dom.decision.hidden = !open;
        if (open) {
            this.form = emptyForm(this.approval);
            this.dom.choice.innerHTML = renderChoice(ctx);
            this.dom.approve.innerHTML = renderApprovePanel(this.approval, ctx);
            this.dom.comment.innerHTML = renderComment(this.approval, ctx);
            this.dom.upload.hidden = this.approval.canUpload === false;
        }
        this.showPanels();
        this.renderSubmit();
    }

    showPanels() {
        this.dom.approve.hidden = this.form.choice !== APPROVE;
        this.dom.reject.hidden = this.form.choice !== REJECT;
    }

    renderSubmit() {
        const open = pageState(this.approval) === 'open';
        this.dom.submit.innerHTML = open && this.form.choice ? renderSubmit(this.approval, this.form, this.artwork, this.ctx()) : '';
    }

    onInput(e) {
        const el = e.target;
        if (el.matches('[data-lp-approval-choice]')) {
            this.form.choice = el.value;
            this.showPanels();
        } else if (el.matches('[data-lp-approval-ack]')) {
            const acks = new Set(this.form.acks);
            if (el.checked) acks.add(el.value); else acks.delete(el.value);
            this.form.acks = [...acks];
        } else if (el.matches('[data-lp-approval-confirm]')) {
            this.form.confirmed = el.checked;
        } else if (el.matches('[data-lp-approval-name]')) {
            this.form.name = el.value;
            return; // Name ändert nichts an der Sperre
        } else if (el.matches('[data-lp-approval-comment]')) {
            // Knopf nur neu zeichnen, wenn der Kommentar leer bzw. nicht mehr leer wird (nicht bei jedem Zeichen)
            const before = !!this.form.comment.trim();
            this.form.comment = el.value;
            if (before === !!this.form.comment.trim()) return;
        } else {
            return;
        }
        this.renderSubmit();
    }

    /** Platzhalter der PDF-Vorschau durch die mit pdf.js gezeichnete Seite ersetzen (einmal je Seite). */
    hydratePdfPreviews() {
        for (const g of this.dom.proof.querySelectorAll('[data-lp-preview-pdf]')) {
            const url = g.getAttribute('data-lp-preview-pdf');
            const page = Number(g.getAttribute('data-lp-preview-page')) || 1;
            const key = `${url}#${page}`;
            if (!this.pdfImages.has(key)) this.pdfImages.set(key, renderPdfPage(url, { page }));
            const note = g.closest('[data-lp-preview]')?.querySelector('[data-lp-preview-note]');
            Promise.resolve(this.pdfImages.get(key)).then((src) => {
                this.pdfImages.set(key, src);
                if (!g.isConnected) return;
                g.innerHTML = `<image href="${esc(src)}" x="0" y="0" width="${g.getAttribute('data-lp-preview-w')}" height="${g.getAttribute('data-lp-preview-h')}" preserveAspectRatio="none"/>`;
                g.removeAttribute('data-lp-preview-pdf');
                if (note) note.remove();
            }).catch((err) => {
                this.pdfImages.delete(key);
                console.warn('[LdProbaApproval] PDF-Vorschau', err);
                if (note) note.textContent = this.t('preview.pdfError');
            });
        }
    }

    focusStatus() {
        const box = this.dom.status.querySelector('.alert');
        if (!box) return;
        box.setAttribute('tabindex', '-1');
        box.focus();
    }

    async submit() {
        if (decisionBlocker(this.approval, this.form, this.artwork)) return;
        const button = this.el.querySelector('[data-lp-approval-submit]');
        if (button) { button.disabled = true; button.textContent = this.t('approval.sending'); }
        try {
            this.approval = await this.decide(decidePayload(this.approval, this.form, this.artwork));
            this.render();
            if (this.options.orderLineItemId) {
                document.dispatchEvent(new CustomEvent(PROBA_ACCOUNT_APPROVAL_DECIDED, { detail: { orderLineItemId: this.options.orderLineItemId, approval: this.approval } }));
            }
            this.focusStatus();
        } catch (e) {
            const out = errorOutcome(e);
            if (out.state) {
                this.approval = this.approval ? { ...this.approval, state: out.state, canDecide: false } : null;
                if (out.state === 'invalid') this.approval = null;
                this.render();
                this.focusStatus();
                return;
            }
            if (out.reload) {
                if (out.approval) this.approval = out.approval; else await this.reload();
                this.render();
                this.dom.status.insertAdjacentHTML('afterbegin', `<div class="alert alert-warning" role="alert"><div class="alert-content-container">${esc(this.t(out.notice))}</div></div>`);
                this.focusStatus();
                return;
            }
            this.renderSubmit();
            const detail = out.message || this.t('approval.sendError');
            this.dom.submit.insertAdjacentHTML('afterbegin', `<div class="alert alert-danger" role="alert"><div class="alert-content-container">${esc(detail)}</div></div>`);
        }
    }
}
