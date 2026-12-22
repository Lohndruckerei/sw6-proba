/**
 * Shopware-Storefront-Plugin „LdProbaAccountLine“: Druckdaten einer Bestellposition im Kundenkonto (U8, U9,
 * Vertrag 0.7). Sitzt in den Bestelldetails unter jeder Position (component/line-item/type/product.html.twig,
 * displayMode order). Alle Positionen einer Bestellung teilen sich eine Anfrage GET /ld-proba/account/order/{id}/artwork.
 * Positionen ohne Druck (nicht in der Antwort) blendet das Plugin aus.
 *
 * Neue Daten: Upload-Baustein im Twig (context link, Ziel { orderLineItemId }), „Senden“ → POST …/attach; nach der
 * Übergabe heißt das „Tausch anfragen“. Freigabe: der Baustein der Freigabeseite liegt als <template> bereit und wird
 * erst beim Klick eingesetzt (LdProbaApproval mit orderLineItemId).
 */
import { StorefrontClient } from './api-client.js';
import { attachBlocker, attachPayload, errorOutcome, PROBA_ACCOUNT_APPROVAL_DECIDED, renderLine, replyPayload, renderSend, renderSent } from './account.js';
import { PROBA_LINK_ARTWORK, sameTarget } from './link.js';
import { esc, translator } from './render.js';

const orders = new Map(); // orderId → Promise<Bestellung> (eine Anfrage je Bestellung für alle Positionen)
let fakeClient = null;

export default class LdProbaAccountLinePlugin extends window.PluginBaseClass {
    static options = {
        storefrontUrl: '',
        orderId: '',
        orderLineItemId: '',
        locale: 'de-DE',
        texts: {},
        fake: false,
    };

    init() {
        this.t = translator(this.options.texts);
        this.item = null;
        this.open = false;
        this.artwork = { uploadIds: [], openApprovals: 0, uploading: false, acknowledgements: [] };
        const q = (s) => this.el.querySelector(s);
        this.dom = {
            body: q('[data-lp-account-body]'),
            notice: q('[data-lp-account-notice]'),
            upload: q('[data-lp-account-upload]'),
            send: q('[data-lp-account-send-area]'),
            approval: q('[data-lp-account-approval]'),
            template: q('[data-lp-account-approval-template]'),
        };
        this.ready = this.start().catch((e) => console.error('[LdProbaAccountLine]', e));
    }

    async start() {
        this.client = await this.createClient();
        await this.load();
        if (!this.item) { this.el.hidden = true; return; }
        document.addEventListener(PROBA_LINK_ARTWORK, (e) => {
            if (!sameTarget(e.detail?.target, { orderLineItemId: this.options.orderLineItemId })) return;
            // Nur der eigene Upload-Baustein zählt, nicht der in der Freigabe (gleiches Ziel)
            if (e.detail?.sourceEl && !this.dom.upload.contains(e.detail.sourceEl)) return;
            this.artwork = { ...this.artwork, ...(e.detail || {}) };
            this.renderSend();
        });
        document.addEventListener(PROBA_ACCOUNT_APPROVAL_DECIDED, (e) => {
            if (e.detail?.orderLineItemId !== this.options.orderLineItemId) return;
            this.load(true).then(() => this.render());
        });
        this.el.addEventListener('click', (e) => {
            if (e.target.closest('[data-lp-account-toggle]')) this.toggle();
            if (e.target.closest('[data-lp-account-approve]')) this.openApproval();
            if (e.target.closest('[data-lp-account-send]')) this.send();
            if (e.target.closest('[data-lp-account-reply]')) this.reply();
        });
        this.el.hidden = false;
        this.render();
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        if (!fakeClient) {
            const { default: fixtures } = await import('./fake-fixtures.js');
            const { FakeClient } = await import('./fake-client.js');
            let storage = null;
            try { storage = window.localStorage; } catch (e) { storage = null; }
            fakeClient = new FakeClient({ fixtures, storage, delayMs: 150, chunkDelayMs: 120 });
        }
        return fakeClient;
    }

    /** Stand der Bestellung laden (geteilt mit den anderen Positionen); force = neu vom Server. */
    async load(force = false) {
        const id = this.options.orderId;
        if (force || !orders.has(id)) orders.set(id, this.client.accountOrder(id).catch(() => null));
        const order = await orders.get(id);
        this.item = order?.items?.find((i) => i.orderLineItemId === this.options.orderLineItemId) || null;
    }

    ctx() {
        // Ordos Auftragsstand steht in derselben Bestellung (W-6)
        return { t: this.t, locale: this.options.locale, storefrontUrl: this.options.storefrontUrl, ordo: !!this.ordoProgress('') };
    }

    /** Nächstgelegener Ordo-Auftragsstand (Markierung bleibt laut Ordo stabil); filter z. B. '[data-ld-ordo-stage="question"]'. */
    ordoProgress(filter) {
        for (let node = this.el.parentElement; node; node = node.parentElement) {
            const found = node.querySelector(`li.ld-ordo-progress${filter}`);
            if (found) return found;
        }
        return null;
    }

    render() {
        if (!this.item) { this.el.hidden = true; return; }
        this.dom.body.innerHTML = renderLine(this.item, this.ctx(), this.open);
        if (!this.item.canUpload) this.open = false;
        this.dom.upload.hidden = !this.open;
        this.renderSend();
    }

    renderSend() {
        this.dom.send.innerHTML = this.open && this.item?.canUpload ? renderSend(this.item, this.artwork, this.ctx()) : '';
    }

    toggle() {
        this.open = !this.open;
        this.dom.notice.innerHTML = '';
        this.render();
        if (this.open) this.dom.upload.querySelector('[data-lp-choose], input, button')?.focus();
    }

    /** Freigabe-Baustein aus dem <template> einsetzen und Shopwares Plugins darin starten. */
    openApproval() {
        if (!this.dom.template || this.dom.approval.childElementCount) {
            this.dom.approval.hidden = false;
            this.dom.approval.scrollIntoView?.({ block: 'start', behavior: 'smooth' });
            return;
        }
        this.dom.approval.appendChild(this.dom.template.content.cloneNode(true));
        this.dom.approval.hidden = false;
        window.PluginManager?.initializePlugins?.();
        this.dom.approval.scrollIntoView?.({ block: 'start', behavior: 'smooth' });
    }

    /** V-5: Antwort auf die Rückfrage direkt im Konto senden. */
    async reply() {
        const field = this.el.querySelector('[data-lp-reply-text]');
        const button = this.el.querySelector('[data-lp-account-reply]');
        const text = (field?.value || '').trim();
        this.dom.notice.innerHTML = '';
        if (!text) {
            this.dom.notice.innerHTML = `<div class="alert alert-warning" role="alert"><div class="alert-content-container">${esc(this.t('account.replyEmpty'))}</div></div>`;
            field?.focus();
            return;
        }
        if (button) { button.disabled = true; button.textContent = this.t('account.sending'); }
        try {
            this.item = await this.client.replyAccount(this.options.orderLineItemId, replyPayload(this.item, text));
            orders.delete(this.options.orderId);
            this.render();
            // W-11: Ordos „Bitte antworten Sie uns“ ist serverseitig schon erledigt, steht aber bis zum Neuladen da
            const stale = this.ordoProgress('[data-ld-ordo-stage="question"]');
            if (stale) stale.hidden = true;
            this.dom.notice.innerHTML = `<div class="alert alert-success" role="status" tabindex="-1"><div class="alert-content-container">${esc(this.t('account.replySent'))}</div></div>`;
            this.dom.notice.querySelector('.alert')?.focus();
        } catch (e) {
            const out = errorOutcome(e);
            if (out.gone) { this.item = null; this.render(); return; }
            if (out.item || out.reload) {
                if (out.item) this.item = out.item; else await this.load(true);
                this.render();
                this.dom.notice.innerHTML = `<div class="alert alert-warning" role="alert"><div class="alert-content-container">${esc(this.t(out.notice))}</div></div>`;
                return;
            }
            if (button) { button.disabled = false; button.textContent = this.t('account.replySend'); }
            this.dom.notice.innerHTML = `<div class="alert alert-danger" role="alert"><div class="alert-content-container">${esc(out.message || this.t('account.sendError'))}</div></div>`;
        }
    }

    async send() {
        if (attachBlocker(this.item, this.artwork)) return;
        const button = this.el.querySelector('[data-lp-account-send]');
        if (button) { button.disabled = true; button.textContent = this.t('account.sending'); }
        try {
            this.item = await this.client.attachAccount(this.options.orderLineItemId, attachPayload(this.item, this.artwork));
            orders.delete(this.options.orderId);
            this.open = false;
            this.render();
            this.dom.notice.innerHTML = renderSent(this.item, this.ctx());
            this.dom.notice.querySelector('.alert')?.focus();
        } catch (e) {
            const out = errorOutcome(e);
            if (out.gone) { this.item = null; this.render(); return; }
            if (out.item || out.reload) {
                if (out.item) this.item = out.item; else await this.load(true);
                this.render();
                this.dom.notice.innerHTML = `<div class="alert alert-warning" role="alert"><div class="alert-content-container">${esc(this.t(out.notice))}</div></div>`;
                return;
            }
            this.renderSend();
            const detail = out.message || this.t('account.sendError');
            this.dom.send.insertAdjacentHTML('afterbegin', `<div class="alert alert-danger" role="alert"><div class="alert-content-container">${esc(detail)}</div></div>`);
        }
    }
}
