/**
 * Shopware-Storefront-Plugin „LdProbaUpload“ (registriert in main.js über den PluginManager).
 * Ein Baustein für jede Stelle (Warenkorb, später Konfigurator, Kundenkonto, Link-Seite); die Stelle bestimmt nur
 * `target`. Optionen kommen aus dem Twig-Template (data-ld-proba-upload-options).
 *
 * Stand F1a: Dateien wählen oder ablegen, Vorprüfung von Format und Größe, Liste mit Entfernen.
 * Das Hochladen in Teilstücken folgt in F1b.
 */
import { FakeClient, StorefrontClient } from './api-client.js';
import { addFiles, removeEntry } from './file-list.js';
import { allowedFormats } from './validate.js';
import { esc, rejectMessage, renderItem, renderShell, translator } from './render.js';

export default class LdProbaUploadPlugin extends window.PluginBaseClass {
    static options = {
        /** Storefront-URL inkl. Sprachpräfix (Basis für /ld-proba/…) */
        storefrontUrl: '',
        /** Ziel für Schnellprüfung und Zuordnung (Target im Vertrag), z. B. { lineItemId } */
        target: {},
        /** Daten-Option der Position (Mensura „Daten“): null/'check'/'none'/'takeover' */
        dataOption: null,
        locale: 'de-DE',
        texts: {},
        /** Beispielfälle statt Backend (solange die Routen fehlen) */
        fake: false,
    };

    init() {
        this.entries = [];
        this.t = translator(this.options.texts);
        this.el.innerHTML = `<p class="lp-upload__loading">${esc(this.t('loading'))}</p>`;
        this.ready = this.start().catch((e) => {
            this.el.innerHTML = `<div class="alert alert-warning" role="alert">${esc(this.t('loadError'))}</div>`;
            console.error('[LdProbaUpload]', e);
        });
    }

    async start() {
        this.client = await this.createClient();
        this.settings = await this.client.options();
        this.dataOption = this.resolveDataOption();
        this.formats = allowedFormats(this.settings, { dataOption: this.dataOption });
        this.inputId = `lp-upload-${Math.random().toString(36).slice(2, 9)}`;
        this.el.innerHTML = renderShell({ ...this.ctx(), fake: !!this.client.isFake, inputId: this.inputId });
        this.dom = {
            drop: this.el.querySelector('[data-lp-drop]'),
            input: this.el.querySelector('[data-lp-input]'),
            list: this.el.querySelector('[data-lp-list]'),
            live: this.el.querySelector('[data-lp-live]'),
            choose: this.el.querySelector('[data-lp-choose]'),
        };
        this.bind();
        this.$emitter?.publish('ldProbaUpload/ready', { plugin: this });
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        const { default: fixtures } = await import('./fake-fixtures.js');
        return new FakeClient({ fixtures, delayMs: 150 });
    }

    /** Im Testbetrieb lässt sich „Übernahme offener Daten“ über ?ldProbaDataOption=takeover ausprobieren. */
    resolveDataOption() {
        if (this.client.isFake) {
            const forced = new URLSearchParams(window.location.search).get('ldProbaDataOption');
            if (forced) return forced;
        }
        return this.options.dataOption;
    }

    ctx() {
        return { formats: this.formats, options: this.settings, t: this.t, locale: this.options.locale };
    }

    bind() {
        const { drop, input } = this.dom;
        this.el.addEventListener('click', (e) => {
            if (e.target.closest('[data-lp-choose]')) { input.click(); return; }
            const remove = e.target.closest('[data-lp-remove]');
            if (remove) this.remove(remove.getAttribute('data-lp-remove'));
        });
        input.addEventListener('change', () => {
            this.add(input.files);
            input.value = '';
        });

        // Ziehen & Ablegen: Zähler, weil dragenter/dragleave auch beim Wechsel auf Kindelemente feuern
        let depth = 0;
        const hasFiles = (e) => Array.from(e.dataTransfer?.types || []).includes('Files');
        drop.addEventListener('dragenter', (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            depth++;
            drop.classList.add('is-dragover');
        });
        drop.addEventListener('dragover', (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'copy';
        });
        drop.addEventListener('dragleave', () => {
            depth = Math.max(0, depth - 1);
            if (!depth) drop.classList.remove('is-dragover');
        });
        drop.addEventListener('drop', (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            depth = 0;
            drop.classList.remove('is-dragover');
            this.add(e.dataTransfer.files);
        });
        guardWindowDrop();
    }

    add(files) {
        const result = addFiles(this.entries, files, this.settings, { dataOption: this.dataOption });
        this.entries = result.entries;
        this.renderList();
        const messages = [];
        if (result.added.length) messages.push(this.t('live.added', { count: result.added.length }));
        for (const r of result.rejected) messages.push(this.t('live.rejected', { name: r.name, reason: rejectMessage(r, this.ctx()) }));
        this.announce(messages.join(' '));
        this.$emitter?.publish('ldProbaUpload/change', { entries: this.entries });
    }

    remove(id) {
        const entry = this.entries.find((e) => e.id === id);
        if (!entry) return;
        this.entries = removeEntry(this.entries, id);
        this.renderList();
        this.dom.choose.focus();
        this.announce(this.t('live.removed', { name: entry.name }));
        this.$emitter?.publish('ldProbaUpload/change', { entries: this.entries });
    }

    renderList() {
        const ctx = this.ctx();
        this.dom.list.innerHTML = this.entries.map((e) => renderItem(e, ctx)).join('');
        this.dom.list.hidden = this.entries.length === 0;
    }

    announce(text) {
        // Erst leeren, damit gleiche Meldungen erneut vorgelesen werden
        this.dom.live.textContent = '';
        window.setTimeout(() => { this.dom.live.textContent = text; }, 50);
    }
}

/** Daneben abgelegte Dateien sollen die Seite nicht verlassen (Browser öffnet sie sonst und der Warenkorb ist weg). */
let windowGuarded = false;
function guardWindowDrop() {
    if (windowGuarded) return;
    windowGuarded = true;
    const isFileDrag = (e) => Array.from(e.dataTransfer?.types || []).includes('Files');
    window.addEventListener('dragover', (e) => { if (isFileDrag(e) && !e.target.closest?.('[data-lp-drop]')) e.preventDefault(); });
    window.addEventListener('drop', (e) => { if (isFileDrag(e) && !e.target.closest?.('[data-lp-drop]')) e.preventDefault(); });
}
