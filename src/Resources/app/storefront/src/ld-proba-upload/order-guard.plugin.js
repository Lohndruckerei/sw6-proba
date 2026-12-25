/**
 * Shopware-Storefront-Plugin „LdProbaOrderGuard“ (F4): zeigt im Warenkorb und auf der Bestellbestätigung, bei welchen
 * Positionen Angaben zu den Druckdaten fehlen (mit Sprung zur Position), und sperrt auf der Bestellbestätigung
 * „Zahlungspflichtig bestellen“, solange etwas fehlt (mode: block). Im Warenkorb nur Erinnerung (mode: remind).
 *
 * Stand aus /ld-proba/cart/artwork; neu geladen, sobald ein Upload-Baustein etwas an einer Position speichert
 * (Ereignis `ldProba:artworkChanged` auf document). Das Backend sperrt zusätzlich serverseitig.
 */
import { StorefrontClient } from './api-client.js';
import { anchorId, evaluate } from './order-guard.js';
import { esc, translator } from './render.js';

export const CHANGED_EVENT = 'ldProba:artworkChanged';

export default class LdProbaOrderGuardPlugin extends window.PluginBaseClass {
    static options = {
        storefrontUrl: '',
        /** block = Bestellknopf sperren (Bestellbestätigung), remind = nur Hinweis (Warenkorb) */
        mode: 'remind',
        /** Positionen der Seite [{ id, label }] */
        lineItems: [],
        submitSelector: '#confirmFormSubmit',
        texts: {},
        fake: false,
    };

    init() {
        this.t = translator(this.options.texts);
        this.state = { canOrder: true, blockers: [] };
        this.ready = this.start().catch((e) => console.error('[LdProbaOrderGuard]', e));
    }

    async start() {
        this.client = await this.createClient();
        this.submit = document.querySelector(this.options.submitSelector);
        // Vom Server gesperrt (z. B. blockResubmit): nie von uns freigeben
        if (this.submit?.disabled) this.submit.setAttribute('data-lp-server-disabled', '');
        this.form = this.submit?.form || (this.submit?.getAttribute('form') ? document.getElementById(this.submit.getAttribute('form')) : null);
        if (this.options.mode === 'block' && this.form) {
            // Auch Enter im Formular oder ein anderer Weg zum Absenden wird abgefangen
            this.form.addEventListener('submit', (e) => {
                if (this.state.canOrder) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                this.el.querySelector('[data-lp-guard-alert]')?.focus();
            }, true);
        }
        this.el.addEventListener('click', (e) => {
            const link = e.target.closest('[data-lp-guard-jump]');
            if (!link) return;
            e.preventDefault();
            this.jump(link.getAttribute('data-lp-guard-jump'), link.getAttribute('data-lp-guard-reason'));
        });
        let timer = null;
        document.addEventListener(CHANGED_EVENT, () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => this.refresh(), 250);
        });
        await this.refresh();
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        const { default: fixtures } = await import('./fake-fixtures.js');
        const { FakeClient } = await import('./fake-client.js');
        let storage = null;
        try { storage = window.localStorage; } catch (e) { storage = null; }
        return new FakeClient({ fixtures, storage });
    }

    async refresh() {
        let cart;
        try {
            cart = await this.client.cartArtwork();
        } catch (e) {
            // Ohne Stand nichts sperren – das Backend sperrt im Zweifel selbst
            console.warn('[LdProbaOrderGuard] Stand laden', e);
            return;
        }
        this.state = evaluate(cart, { lineItems: this.options.lineItems, assumeMissing: !!this.client.isFake });
        this.render();
        this.$emitter?.publish('ldProbaOrderGuard/change', { ...this.state });
    }

    reasonText(b) {
        if (b.reason === 'other') return this.t('guard.reason.other');
        return b.reminder && b.reason !== 'choice' ? b.reminder : this.t(`guard.reason.${b.reason}`);
    }

    render() {
        const { canOrder, blockers } = this.state;
        const block = this.options.mode === 'block';
        if (canOrder) {
            this.el.innerHTML = '';
        } else {
            const items = blockers.map((b) => `
                <li>${b.lineItemId ? `<a href="#${esc(anchorId(b.lineItemId))}" data-lp-guard-jump="${esc(b.lineItemId)}" data-lp-guard-reason="${esc(b.reason)}">${esc(b.label || this.t('guard.position'))}</a>: ` : ''}${esc(this.reasonText(b))}</li>`).join('');
            this.el.innerHTML = `
                <div class="alert ${block ? 'alert-danger' : 'alert-info'} lp-guard" role="${block ? 'alert' : 'status'}" tabindex="-1" data-lp-guard-alert id="lp-guard-alert">
                    <div class="alert-content-container">
                        <p class="lp-guard__title"><strong>${esc(this.t(block ? 'guard.titleBlock' : (blockers.length === 1 ? 'guard.titleRemindOne' : 'guard.titleRemind'), { count: blockers.length }))}</strong></p>
                        <ul class="lp-guard__list">${items}</ul>
                    </div>
                </div>`;
        }
        // Die Meldung des Servers stammt vom Seitenaufruf; der Kasten hier zeigt den aktuellen Stand
        document.querySelectorAll('.lp-server-error').forEach((el) => {
            const alert = el.closest('.alert');
            if (alert) alert.hidden = true;
        });
        if (block && this.submit) {
            this.submit.disabled = !canOrder || this.submit.hasAttribute('data-lp-server-disabled');
            if (canOrder) this.submit.removeAttribute('aria-describedby');
            else this.submit.setAttribute('aria-describedby', 'lp-guard-alert');
        }
    }

    /** Zur Position springen; Fokus dorthin, wo etwas fehlt (Lieferweg, Dienst, offenes Häkchen). */
    jump(lineItemId, reason) {
        const target = document.getElementById(anchorId(lineItemId));
        if (!target) return;
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        const q = (sel) => target.querySelector(sel);
        let focusable = null;
        if (reason === 'approval') focusable = q('[data-lp-ack]:not(:checked)');
        if (reason === 'contour') focusable = q('[data-lp-contour-choice]');
        if (reason === 'question') focusable = q('[data-lp-answer]');
        if (reason === 'choice') {
            // Kompakte Zeile: „Jetzt hochladen“; ist der Kasten offen, die offene Angabe darin
            const channel = q('[data-lp-ext-channel]');
            focusable = q('[data-lp-nofile] button') || (channel && !channel.value && !channel.closest('[hidden]') ? channel : (q('[data-lp-delivery-choice]:checked') || q('[data-lp-delivery-choice]')));
        }
        (focusable || target).focus({ preventScroll: true });
    }
}
