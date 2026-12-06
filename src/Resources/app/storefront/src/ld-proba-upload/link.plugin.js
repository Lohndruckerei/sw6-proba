/**
 * Shopware-Storefront-Plugin „LdProbaArtworkLink“: Seite „Neue Druckdaten hochladen“ aus dem Link der Fehlermeldung
 * (K1, Route frontend.ld-proba.artwork-link.page, ohne Login). Zeigt Fehlermeldung, abgelehnte Datei und Sollwerte,
 * darunter den Upload-Baustein (context: link, Ziel { linkToken }) und „Neue Daten senden“ (attach).
 * Den Stand des Links liefert die Seitenroute gleich mit (Option `link`, null = unbekannt).
 */
import { StorefrontClient } from './api-client.js';
import { attachBlocker, attachPayload, isExchange, pageState, PROBA_LINK_ARTWORK, renderAttach, renderClosed, renderExchangeNotice, renderHead, renderProblem } from './link.js';
import { esc, translator } from './render.js';

export default class LdProbaArtworkLinkPlugin extends window.PluginBaseClass {
    static options = {
        storefrontUrl: '',
        token: '',
        /** Stand aus der Seitenroute (artwork-link.schema.json) oder null */
        link: null,
        locale: 'de-DE',
        texts: {},
        /** Mailadresse für den anderen Weg (aus den Einstellungen, Rückfall Standard) */
        mail: 'daten@lohndruckerei.eu',
        fake: false,
    };

    init() {
        this.t = translator(this.options.texts);
        this.link = this.options.link;
        this.artwork = { uploadIds: [], openApprovals: 0, uploading: false, acknowledgements: [] };
        this.dom = {
            head: this.el.querySelector('[data-lp-link-head]'),
            problem: this.el.querySelector('[data-lp-link-problem]'),
            status: this.el.querySelector('[data-lp-link-status]'),
            upload: this.el.querySelector('[data-lp-link-upload]'),
            attach: this.el.querySelector('[data-lp-link-attach-area]'),
        };
        this.ready = this.start().catch((e) => console.error('[LdProbaArtworkLink]', e));
    }

    async start() {
        this.client = await this.createClient();
        // Im Testbetrieb (oder wenn die Route keinen Stand mitgibt) selbst laden
        if (this.client.isFake || this.link === undefined) {
            try { this.link = await this.client.artworkLink(this.options.token); } catch (e) { this.link = null; }
        }
        document.addEventListener(PROBA_LINK_ARTWORK, (e) => {
            this.artwork = { ...this.artwork, ...(e.detail || {}) };
            this.renderAttach();
        });
        this.el.addEventListener('click', (e) => {
            if (e.target.closest('[data-lp-link-attach]')) this.attach();
        });
        this.render();
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        const { default: fixtures } = await import('./fake-fixtures.js');
        const { FakeClient } = await import('./fake-client.js');
        let storage = null;
        try { storage = window.localStorage; } catch (e) { storage = null; }
        return new FakeClient({ fixtures, storage });
    }

    ctx() {
        return { t: this.t, locale: this.options.locale };
    }

    render() {
        const state = pageState(this.link);
        this.dom.head.innerHTML = renderHead(this.link, this.ctx());
        this.dom.problem.innerHTML = this.link && state !== 'used' ? renderProblem(this.link, this.ctx()) : '';
        // Vertrag 0.6: schon übergeben → Hinweis, dass der Upload eine Anfrage zum Datentausch wird
        this.dom.status.innerHTML = state === 'open' ? renderExchangeNotice(this.link, this.ctx()) : renderClosed(state, this.link, this.ctx(), this.options.mail);
        this.dom.upload.hidden = state !== 'open';
        this.renderAttach();
    }

    renderAttach() {
        const open = pageState(this.link) === 'open';
        this.dom.attach.innerHTML = open ? renderAttach(this.artwork, this.ctx(), this.link?.expiresAt, this.options.locale, isExchange(this.link)) : '';
    }

    /** Neue Daten an die Position hängen (ersetzt die abgelehnte Version, Link danach verbraucht). */
    async attach() {
        if (attachBlocker(this.artwork)) return;
        const button = this.el.querySelector('[data-lp-link-attach]');
        if (button) { button.disabled = true; button.textContent = this.t('link.attaching'); }
        try {
            const exchange = isExchange(this.link);
            const res = await this.client.attachArtworkLink(this.options.token, attachPayload(this.artwork));
            // Fehlt exchange in der Antwort, gilt der Stand vor dem Senden (für die passende Bestätigung)
            this.link = { ...res, exchange: res?.exchange ?? exchange };
            this.render();
            this.dom.status.querySelector('.alert')?.setAttribute('tabindex', '-1');
            this.dom.status.querySelector('.alert')?.focus();
        } catch (e) {
            const code = e?.code || e?.errors?.[0]?.code;
            if (code === 'PROBA__LINK_USED' || code === 'PROBA__LINK_EXPIRED') {
                this.link = { ...(this.link || {}), exchange: false, state: code === 'PROBA__LINK_USED' ? 'used' : 'expired', canUpload: false };
                this.render();
                return;
            }
            const detail = e?.errors?.[0]?.detail || this.t('link.attachError');
            this.renderAttach();
            this.dom.attach.insertAdjacentHTML('afterbegin', `<div class="alert alert-danger" role="alert"><div class="alert-content-container">${esc(detail)}</div></div>`);
        }
    }
}
