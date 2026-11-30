/**
 * Shopware-Storefront-Plugin „LdProbaUpload“ (registriert in main.js über den PluginManager).
 * Ein Baustein für jede Stelle (Warenkorb, später Konfigurator, Kundenkonto, Link-Seite); die Stelle bestimmt nur
 * `target`. Optionen kommen aus dem Twig-Template (data-ld-proba-upload-options).
 *
 * Je Position genau eine Datei (mehrseitige PDF möglich); eine neu gewählte Datei ersetzt die bisherige.
 * Ablauf: Datei wählen oder ablegen → Vorprüfung (Format, Größe) → Upload in Teilstücken mit Fortschritt →
 * „Hochgeladen“. Abbrechen = Entfernen während des Uploads. Mehrere Dateien auf einmal → Hinweis, nichts übernommen.
 * Wiederaufnehmen (F1c): bricht die Verbindung ab, geht „Erneut versuchen“ (oder automatisch, sobald der Browser
 * wieder online ist) bei den fehlenden Teilstücken weiter. Nach dem Neuladen zeigt der Baustein den unterbrochenen
 * Upload; wählt der Kunde dieselbe Datei erneut, geht es dort weiter (resume-store.js). Prüfergebnis je Datei: F2.
 *
 * Schnellprüfung (F2): unter der fertigen Datei Ampel je Prüfpunkt mit „Was tun?“; Hinweise mit Kundenfreigabe
 * (RGB, geringe Auflösung) bestätigt der Kunde per Häkchen, gespeichert als `acknowledgements` an der Position.
 *
 * Ereignisse ($emitter): ldProbaUpload/ready, ldProbaUpload/change { entries, uploadIds, openApprovals },
 * ldProbaUpload/uploaded { entry, upload }
 */
import { FakeClient, StorefrontClient } from './api-client.js';
import { nextQueued, percent, removeEntry, restoredEntry, setFile, updateEntry, uploadIds } from './file-list.js';
import { acknowledgements, openApprovals, toggleAck } from './quick-check.js';
import { checkSummary } from './render-check.js';
import { createResumeStore, targetKey } from './resume-store.js';
import { bytesDone, errorCode, uploadFile } from './uploader.js';
import { allowedFormats } from './validate.js';
import { esc, progressText, rejectMessage, renderItem, renderShell, translator } from './render.js';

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
        this.active = null; // { id, controller } der laufende Upload
        this.resumeStore = createResumeStore(safeStorage('localStorage'));
        this.resumeKey = targetKey(this.options.target);
        this.t = translator(this.options.texts);
        this.el.innerHTML = `<p class="lp-upload__loading">${esc(this.t('loading'))}</p>`;
        this.ready = this.start().catch((e) => {
            this.el.innerHTML = `<div class="alert alert-warning" role="alert">${esc(this.t('loadError'))}</div>`;
            console.error('[LdProbaUpload]', e);
        });
    }

    async start() {
        this.dataOption = this.resolveDataOption();
        this.client = await this.createClient();
        this.settings = await this.client.options();
        this.formats = allowedFormats(this.settings, { dataOption: this.dataOption });
        this.inputId = `lp-upload-${Math.random().toString(36).slice(2, 9)}`;
        this.el.innerHTML = renderShell({ ...this.ctx(), dataOption: this.dataOption, fake: !!this.client.isFake, inputId: this.inputId });
        this.dom = {
            drop: this.el.querySelector('[data-lp-drop]'),
            input: this.el.querySelector('[data-lp-input]'),
            list: this.el.querySelector('[data-lp-list]'),
            live: this.el.querySelector('[data-lp-live]'),
            choose: this.el.querySelector('[data-lp-choose]'),
            notice: this.el.querySelector('[data-lp-notice]'),
        };
        this.bind();
        this.restore();
        this.$emitter?.publish('ldProbaUpload/ready', { plugin: this });
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        const { default: fixtures } = await import('./fake-fixtures.js');
        // Teilstücke im Testbetrieb: 5 MiB je 120 ms, damit der Fortschritt sichtbar ist
        // Stand im localStorage, damit Neuladen und Wiederaufnehmen auch im Testbetrieb gehen
        return new FakeClient({ fixtures, delayMs: 150, chunkDelayMs: 120, dataOption: this.dataOption, storage: safeStorage('localStorage') });
    }

    /** Gemerkten, unterbrochenen Upload dieser Stelle anzeigen (nach Neuladen). */
    restore() {
        const stored = this.resumeStore.get(this.resumeKey);
        if (!stored) return;
        this.entries = [restoredEntry(stored, bytesDone(stored.size, stored.chunkSize, stored.done))];
        this.renderList();
        this.changed();
    }

    /** Im Testbetrieb lässt sich „Übernahme offener Daten“ über ?ldProbaDataOption=takeover ausprobieren. */
    resolveDataOption() {
        if (this.options.fake) {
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
            if (remove) { this.remove(remove.getAttribute('data-lp-remove')); return; }
            const retry = e.target.closest('[data-lp-retry]');
            if (retry) this.retry(retry.getAttribute('data-lp-retry'));
        });
        input.addEventListener('change', () => {
            this.add(input.files);
            input.value = '';
        });
        this.el.addEventListener('change', (e) => {
            const box = e.target.closest?.('[data-lp-ack]');
            if (box) this.acknowledge(box.getAttribute('data-lp-ack'), box.getAttribute('data-lp-ack-key'), box.checked, box);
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
        // Laufenden Upload nicht stillschweigend verlieren
        window.addEventListener('beforeunload', (e) => {
            if (this.active) { e.preventDefault(); e.returnValue = ''; }
        });
        // Wieder online: abgebrochene Uploads von selbst fortsetzen
        window.addEventListener('online', () => {
            for (const e of this.entries) if (e.status === 'failed' && e.code === 'network') this.retry(e.id);
        });
    }

    add(files) {
        const list = Array.from(files || []);
        if (!list.length) return;
        if (list.length > 1) {
            this.notice(this.t('error.multiple'));
            return;
        }
        this.notice('');
        const result = setFile(this.entries, list[0], this.settings, { dataOption: this.dataOption });
        if (result.replaced) this.discard(result.replaced);
        this.entries = result.entries;
        this.renderList();
        const e = result.entry;
        const messages = [];
        if (result.replaced && result.replaced.status !== 'interrupted') messages.push(this.t('live.replaced', { name: e.name, old: result.replaced.name }));
        if (e.status === 'rejected') messages.push(this.t('live.rejected', { name: e.name, reason: rejectMessage(e, this.ctx()) }));
        this.announce(messages.join(' '));
        this.changed();
        this.pump();
    }

    /** Eintrag aufgeben: laufenden Upload abbrechen, beim Backend angelegten Upload verwerfen. */
    discard(entry) {
        if (this.active?.id === entry.id) this.active.controller.abort();
        this.resumeStore.clear(this.resumeKey);
        const uploadId = entry.upload?.id || entry.uploadId;
        if (uploadId && entry.status !== 'rejected') {
            this.client.uploadDelete(uploadId).catch((err) => console.warn('[LdProbaUpload] verwerfen', err));
        }
    }

    notice(text) {
        this.dom.notice.textContent = text;
        this.dom.notice.hidden = !text;
    }

    /** Entfernen; während des Uploads = Abbrechen. Fertige Uploads werden beim Backend verworfen. */
    remove(id) {
        const entry = this.entries.find((e) => e.id === id);
        if (!entry) return;
        this.discard(entry);
        this.notice('');
        this.entries = removeEntry(this.entries, id);
        this.renderList();
        this.dom.choose.focus();
        this.announce(this.t(entry.status === 'uploading' ? 'live.cancelled' : 'live.removed', { name: entry.name }));
        this.changed();
    }

    /** Hinweis bestätigen bzw. Bestätigung zurücknehmen (S9) und an der Position speichern. */
    async acknowledge(id, key, checked, box) {
        const entry = this.entries.find((e) => e.id === id);
        if (!entry) return;
        const before = entry.acks || [];
        this.setEntry(id, { acks: toggleAck(before, key, checked) });
        this.updateSummary(id);
        this.announce(this.t(checked ? 'live.acked' : 'live.unacked'));
        this.changed();
        const lineItemId = this.options.target?.lineItemId;
        if (!lineItemId) return;
        try {
            await this.client.updateLineItemArtwork(lineItemId, { uploadIds: uploadIds(this.entries), acknowledgements: acknowledgements(this.entries) });
        } catch (err) {
            console.warn('[LdProbaUpload] Bestätigung', err);
            if (!this.entries.some((e) => e.id === id)) return;
            this.setEntry(id, { acks: before });
            if (box) box.checked = before.includes(key);
            this.updateSummary(id);
            this.notice(this.t('check.ackError'));
            this.changed();
        }
    }

    updateSummary(id) {
        const entry = this.entries.find((e) => e.id === id);
        const el = this.dom.list.querySelector(`[data-lp-item="${CSS.escape(id)}"] [data-lp-check-summary]`);
        if (entry && el) el.textContent = checkSummary(entry, this.ctx());
    }

    /** Anzahl offener Bestätigungen (für Warenkorb/Bestellen, F4). */
    openApprovals() {
        return this.entries.filter((e) => e.status === 'done').reduce((n, e) => n + openApprovals(e).length, 0);
    }

    retry(id) {
        const entry = this.entries.find((e) => e.id === id);
        if (!entry || entry.status !== 'failed') return;
        // Mit gemerktem Stand geht es bei den fehlenden Teilstücken weiter, sonst von vorn
        const patch = entry.resume ? {} : { loaded: 0, uploadId: null };
        this.entries = updateEntry(this.entries, id, { status: 'queued', code: null, meta: {}, ...patch });
        this.renderList();
        this.pump();
    }

    /** Nächste wartende Datei hochladen, solange keine läuft. */
    async pump() {
        if (this.active) return;
        const entry = nextQueued(this.entries);
        if (!entry) return;
        const controller = new AbortController();
        this.active = { id: entry.id, controller };
        this.setEntry(entry.id, { status: 'uploading' }, true);
        this.announce(entry.resume && entry.loaded > 0
            ? this.t('live.resumed', { name: entry.name, percent: percent(entry) })
            : this.t('live.started', { name: entry.name }));
        let lastPercent = -1;
        const file = entry.file;
        try {
            const { upload } = await uploadFile(this.client, file, {
                target: this.options.target,
                signal: controller.signal,
                resume: entry.resume,
                onStart: ({ uploadId, chunkSize, chunks, resumed }) => {
                    const resume = resumed ? entry.resume : {
                        uploadId, chunkSize, chunks, done: [], name: file.name, size: file.size, lastModified: file.lastModified || null,
                    };
                    this.setEntry(entry.id, { uploadId, resume });
                    this.resumeStore.set(this.resumeKey, resume);
                },
                onChunk: (index) => {
                    const current = this.entries.find((e) => e.id === entry.id);
                    if (current?.resume) this.setEntry(entry.id, { resume: { ...current.resume, done: [...current.resume.done, index] } });
                    this.resumeStore.addDone(this.resumeKey, index);
                },
                onProgress: ({ loaded }) => {
                    this.setEntry(entry.id, { loaded });
                    const current = this.entries.find((e) => e.id === entry.id);
                    if (current && percent(current) !== lastPercent) { lastPercent = percent(current); this.updateProgress(current); }
                },
            });
            this.resumeStore.clear(this.resumeKey);
            this.setEntry(entry.id, { status: 'done', upload, loaded: entry.size, resume: null }, true);
            const doneEntry = this.entries.find((e) => e.id === entry.id);
            this.announce(`${this.t('live.done', { name: entry.name })} ${this.t('check.title')}: ${checkSummary(doneEntry, this.ctx())}`);
            this.$emitter?.publish('ldProbaUpload/uploaded', { entry: this.entries.find((e) => e.id === entry.id), upload });
        } catch (e) {
            const code = errorCode(e);
            if (code !== 'aborted' && this.entries.some((x) => x.id === entry.id)) {
                const rejected = code === 'tooLarge' || code === 'format';
                if (rejected) this.resumeStore.clear(this.resumeKey);
                this.setEntry(entry.id, { status: rejected ? 'rejected' : 'failed', code, meta: { detail: e?.errors?.[0]?.detail || null }, ...(rejected ? { resume: null } : {}) }, true);
                this.announce(this.t('live.failed', { name: entry.name, reason: rejectMessage({ code, meta: {} }, this.ctx()) }));
                if (!rejected) console.warn('[LdProbaUpload]', e);
            }
        } finally {
            this.active = null;
            this.changed();
            this.pump();
        }
    }

    setEntry(id, patch, render = false) {
        this.entries = updateEntry(this.entries, id, patch);
        if (render) this.renderList();
    }

    /** Fortschritt in der Zeile aktualisieren, ohne die Liste neu zu bauen (Fokus bleibt auf den Knöpfen). */
    updateProgress(entry) {
        const item = this.dom.list.querySelector(`[data-lp-item="${CSS.escape(entry.id)}"]`);
        if (!item) return;
        const bar = item.querySelector('[data-lp-progress]');
        const text = item.querySelector('[data-lp-progress-text]');
        const p = percent(entry);
        if (bar) {
            bar.setAttribute('aria-valuenow', String(p));
            bar.firstElementChild.style.width = `${p}%`;
        }
        if (text) text.textContent = progressText(entry, this.ctx());
    }

    renderList() {
        const ctx = this.ctx();
        const focusedAction = document.activeElement?.closest?.('[data-lp-item]') ? document.activeElement : null;
        const focusKey = focusedAction && ['data-lp-remove', 'data-lp-retry'].find((a) => focusedAction.hasAttribute(a));
        const focusId = focusKey && focusedAction.getAttribute(focusKey);
        this.dom.list.innerHTML = this.entries.map((e) => renderItem(e, ctx)).join('');
        this.dom.list.hidden = this.entries.length === 0;
        // Ist schon eine Datei da, ersetzt die nächste Auswahl sie
        this.dom.choose.textContent = this.t(this.entries.length ? 'chooseOther' : 'choose');
        // Fokus nach dem Neuaufbau zurück auf denselben Knopf, sonst auf „Entfernen“ derselben Zeile
        if (focusId) {
            const again = this.dom.list.querySelector(`[${focusKey}="${CSS.escape(focusId)}"]`) || this.dom.list.querySelector(`[data-lp-remove="${CSS.escape(focusId)}"]`);
            again?.focus();
        }
    }

    changed() {
        this.$emitter?.publish('ldProbaUpload/change', { entries: this.entries, uploadIds: uploadIds(this.entries), openApprovals: this.openApprovals() });
    }

    announce(text) {
        if (!text) return;
        // Meldungen kurz sammeln, damit „ersetzt“ und „gestartet“ nicht einander überschreiben;
        // erst leeren, damit gleiche Meldungen erneut vorgelesen werden
        this.pendingAnnouncements = [...(this.pendingAnnouncements || []), text];
        if (this.announceTimer) return;
        this.dom.live.textContent = '';
        this.announceTimer = window.setTimeout(() => {
            this.dom.live.textContent = this.pendingAnnouncements.join(' ');
            this.pendingAnnouncements = [];
            this.announceTimer = null;
        }, 50);
    }
}

/** localStorage o. ä. oder null, wenn gesperrt (privates Fenster, Einstellungen). */
function safeStorage(name) {
    try {
        const s = window[name];
        const probe = '__ldProba';
        s.setItem(probe, '1');
        s.removeItem(probe);
        return s;
    } catch (e) {
        return null;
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
