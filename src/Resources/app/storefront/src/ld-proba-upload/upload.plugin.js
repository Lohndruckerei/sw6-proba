/**
 * Shopware-Storefront-Plugin „LdProbaUpload“ (registriert in main.js über den PluginManager).
 * Ein Baustein für jede Stelle (Warenkorb, später Konfigurator, Kundenkonto, Link-Seite); die Stelle bestimmt nur
 * `target`. Optionen kommen aus dem Twig-Template (data-ld-proba-upload-options).
 *
 * Bis `options.maxFiles` Dateien je Position (Store-API 0.9, parts.js): bei 1 genau eine Datei (eine neu gewählte ersetzt
 * die bisherige), sonst Teile a, b … in der Reihenfolge der Liste (sortieren, entfernen; nur PDF). Die Seiten zählen
 * fortlaufend über die Teile; die Aufteilung gilt dann für die ganze Position (Seiten aus /quick-check über alle Teile),
 * Bestätigungen und Antworten bleiben je Datei. Unterschiedliches Endformat = Fehler `files.size_mismatch` am Teil.
 * Ablauf: Datei wählen oder ablegen → Vorprüfung (Format, Größe) → Upload in Teilstücken mit Fortschritt →
 * „Hochgeladen“. Abbrechen = Entfernen während des Uploads. Mehrere Dateien auf einmal → Hinweis, nichts übernommen.
 * Wiederaufnehmen (F1c): bricht die Verbindung ab, geht „Erneut versuchen“ (oder automatisch, sobald der Browser
 * wieder online ist) bei den fehlenden Teilstücken weiter. Nach dem Neuladen zeigt der Baustein den unterbrochenen
 * Upload; wählt der Kunde dieselbe Datei erneut, geht es dort weiter (resume-store.js). Prüfergebnis je Datei: F2.
 *
 * Schnellprüfung (F2): unter der fertigen Datei Ampel je Prüfpunkt mit „Was tun?“; Hinweise mit Kundenfreigabe
 * (RGB, geringe Auflösung) bestätigt der Kunde per Häkchen, gespeichert als `acknowledgements` an der Position.
 *
 * Lieferweg (F3): Pflichtwahl „Jetzt hochladen“ / „Später hochladen“ / „Kommt auf anderem Weg“ (Dienst, Hinweis,
 * Mailadresse mit Bitte um die Bestellnummer). Die Ablagefläche bleibt sichtbar, solange „Jetzt hochladen“ oder noch
 * nichts gewählt ist; eine gewählte Datei setzt „Jetzt hochladen“. Gespeichert per PATCH an der Position, der
 * gespeicherte Stand kommt beim Laden aus /ld-proba/cart/artwork.
 *
 * Konfigurator (F5, context: 'configurator'): ohne Lieferweg-Auswahl; Ziel der Schnellprüfung ist die aktuelle
 * Mensura-Konfiguration (Ereignis ldMensura:configurationChange), bei Änderung wird die Datei entprellt neu geprüft.
 * Nach „In den Warenkorb“ (ldMensura:cartAdded) hängt Proba die Datei an die neue Position. Schnittstelle: configurator.js.
 * Ab Vertrag 0.8.3 geht das Bohrbild-Soll (`detail.holes`) als `target.holes` mit; der Warenkorb prüft eine angehängte
 * Datei beim Laden und nach dem Anhängen einmal mit der Position nach (Soll aus `ldMensura.holes`).
 *
 * Nachbestellung „Dieselben Druckdaten“ (Vertrag 0.8.4, reuse.js): meldet /cart/artwork `state: reuse`, zeigt der
 * Baustein nur den Hinweis „Druckdaten aus Bestellung … werden übernommen“ statt Lieferweg und Ablagefläche.
 *
 * Ereignisse ($emitter): ldProbaUpload/ready, ldProbaUpload/change { entries, uploadIds, openApprovals, delivery,
 * deliveryMissing }, ldProbaUpload/uploaded { entry, upload }
 *
 * Gezählte Bohrungen (F20, analysis.js): im Konfigurator und im Warenkorb `ldProba:analysis` { productId, lineItemId,
 * uploadId, contours } auf document, sobald sich die Datei oder ihre Konturen ändern; auf `ldMensura:analysisRequest`
 * { productId } der letzte Stand erneut.
 */
import { StorefrontClient } from './api-client.js';
import { PROBA_LINK_ARTWORK } from './link.js';
import { analysisDetail, analysisReply, MENSURA_ANALYSIS_REQUEST, PROBA_ANALYSIS } from './analysis.js';
import { DEFAULT_SAFETY_MM, MENSURA_PREVIEW_REQUEST, previewDetail, previewReply, PROBA_PREVIEW } from './preview.js';
import { renderPdfPage } from './pdf-render.js';
import { addedLineItemId, applyQuickCheck, cartRecheckTarget, configuratorTarget, MENSURA_CART_ADDED, MENSURA_CHANGE, MENSURA_FORMAT_RESULT, PROBA_ADOPT_FORMAT, PROBA_CONFIGURATOR_ARTWORK, sameConfiguration } from './configurator.js';
import { rememberedConfiguration } from './configuration-memory.js';
import { acknowledgements, openApprovals, toggleAck, withUnknownFormat } from './quick-check.js';
import { deliveryFromItem, deliveryMissing, deliveryPayload, emptyDelivery, showUploadArea } from './delivery.js';
import { deliveryMissingText, renderDeliveryDetail, renderDeliveryFieldset, renderReuse, renderReuseFallback } from './render-delivery.js';
import { reuseFallbackReminder, reuseOf } from './reuse.js';
import { addFiles, applySizeCheck, maxFilesOf, moveEntry, partErrorKey, partOf, partsDistributionPayload, partsDistributionRows, partsOf, serverSizeResults, uploadsInPartOrder, partsAnswersPayload, savedPartsAnswer } from './parts.js';
import { answersPayload, nextQueued, pagesState, percent, removeEntry, restoredEntry, setFile, updateEntry, uploadedEntry, uploadIds } from './file-list.js';
import { distributionPayload, distributionStatus, parseQuantity } from './distribution.js';
import { renderPartsDistribution, sumText } from './render-pages.js';
import { NONE as CONTOUR_NONE, savedContour } from './contour.js';
import { checkSummary } from './render-check.js';
import { createResumeStore, sameFile, targetKey } from './resume-store.js';
import { bytesDone, errorCode, uploadFile } from './uploader.js';
import { allowedFormats } from './validate.js';
import { esc, progressText, rejectMessage, renderItem, renderLoading, renderShell, translator } from './render.js';
import { missingText, openSections, renderCompactItem, renderDialog, renderNoFile, verdict } from './compact.js';

/** Kennung der Aufteilung über alle Teile (statt der ID eines Eintrags) */
const PARTS_ID = 'lp-parts';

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
        /** Beispielfälle statt Backend (nur zum Entwickeln) */
        fake: false,
        /** cart = Warenkorb/Bestellbestätigung (mit Lieferweg), configurator = Mensura-Konfigurator */
        context: 'cart',
        /** Konfigurator: Produkt-ID (Ziel der Schnellprüfung zusammen mit der Konfiguration) */
        productId: null,
        /** Konfigurator: Wartezeit, bevor nach einer Änderung neu geprüft wird */
        recheckDelayMs: 600,
        /** Sicherheitsabstand für die Linie in der Vorschau (mm), bis Vertrag/Prüfprofil einen Wert liefern */
        safetyMm: DEFAULT_SAFETY_MM,
        /** Warenkorb: ldPartnerportalReorder.artwork der Position ('reuse'|'new'|null), Vertrag 0.8.4 */
        reorder: null,
        /** Bestellbestätigung: der Hinweis auf fehlende Dateien ist verbindlich */
        confirm: false,
    };

    init() {
        this.entries = [];
        this.active = null; // { id, controller } der laufende Upload
        this.delivery = emptyDelivery();
        this.inConfigurator = this.options.context === 'configurator';
        this.onLinkPage = this.options.context === 'link';
        this.configuration = null;
        this.holes = null; // Bohrbild-Soll aus ldMensura:configurationChange (Vertrag 0.8.3)
        this.print = null; // Druckangaben aus ldMensura:configurationChange (Store-API 0.9, m25-1 a)
        this.cartRechecked = false; // Warenkorb: höchstens eine Nachprüfung je Laden
        this.lineArtwork = null; // Warenkorb: artwork der Position (contours aus dem Payload, F20)
        this.sendsAnalysis = ['cart', 'configurator'].includes(this.options.context);
        this.recheckSeq = 0;
        // Warenkorb und Bestellbestätigung: kompakte Zeile statt Kasten (compact.js)
        this.compact = this.options.context === 'cart';
        this.panelOpen = false; // Kasten erst nach Klick
        this.openShown = new Map(); // Eintrag → aufgeklappte Abschnitte (bleiben offen, auch wenn erledigt)
        this.detailsOpen = new Set();
        this.replaceId = null; // „Ersetzen“ gewählt, Datei noch nicht
        this.replacing = new Map(); // neuer Eintrag → alter (bleibt gültig, bis der neue fertig ist)
        // Konfigurator im Änderungsmodus („Konfiguration ändern“): Position und die Dateien, die dort schon hängen
        this.editLineItemId = null;
        this.editOriginals = new Set();
        this.editAcks = new Set(); // „uploadId|key“ der Bestätigungen, die an der Position schon stehen
        this.pendingLines = []; // Konfigurator: Positionen, die auf den laufenden Upload warten
        this.partsDist = null; // mehrere Dateien: Aufteilung über alle Teile { id, pages, distRows, distSaved, distDirty }
        this.pdfImages = new Map(); // URL#Seite → Bild (data:) bzw. Promise
        this.resumeStore = createResumeStore(safeStorage('localStorage'));
        this.resumeKey = targetKey(this.options.target);
        this.t = translator(this.options.texts);
        this.el.innerHTML = renderLoading(this.t, { compact: this.compact });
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
        this.maxFiles = maxFilesOf(this.settings);
        this.inputId = `lp-upload-${Math.random().toString(36).slice(2, 9)}`;
        await this.loadDelivery();
        if (this.notRequired) {
            // Position ohne Druck (z. B. Zubehör): kein Druckdaten-Block
            (this.el.closest('.lp-line-artwork') || this.el).hidden = true;
            return;
        }
        const reuse = this.inConfigurator || this.onLinkPage ? null : reuseOf(this.cartItem);
        if (reuse) {
            // Nachbestellung „Dieselben Druckdaten“ (0.8.4): nur Hinweis, keine Pflichtfrage, kein Upload
            this.reuse = reuse;
            this.el.innerHTML = `<div class="lp-artwork">${renderReuse(reuse, this.ctx())}</div>`;
            this.$emitter?.publish('ldProbaUpload/ready', { plugin: this });
            return;
        }
        const shell = renderShell({ ...this.ctx(), dataOption: this.dataOption, fake: !!this.client.isFake, inputId: this.inputId });
        let top = renderDeliveryFieldset(this.delivery, this.ctx(), this.inputId);
        // Nachbestellung, deren Daten nicht übernommen werden können: Erklärung (reminder) über der Pflichtfrage
        top = renderReuseFallback(reuseFallbackReminder(this.cartItem, this.options.reorder)) + top;
        if (this.inConfigurator) top = `<p class="lp-artwork__hint">${esc(this.t('configurator.hint'))}</p>`;
        if (this.onLinkPage) top = '';
        const nofile = this.compact ? '<div data-lp-nofile></div>' : '';
        const extra = this.compact ? '<button type="button" class="btn btn-link btn-sm lp-row__add" data-lp-choose data-lp-add hidden></button><dialog class="lp-dialog" data-lp-dialog></dialog>' : '';
        this.el.innerHTML = `<div class="lp-artwork${this.compact ? ' lp-artwork--compact' : ''}">${nofile}${top}<div class="lp-artwork__upload" data-lp-upload-area>${shell}${extra}</div></div>`;
        // Ansagen dürfen nicht mit der Ablagefläche verschwinden
        this.el.firstElementChild.appendChild(this.el.querySelector('[data-lp-live]'));
        this.dom = {
            uploadArea: this.el.querySelector('[data-lp-upload-area]'),
            deliveryDetail: this.el.querySelector('[data-lp-delivery-detail]'),
            deliveryMissing: this.el.querySelector('[data-lp-delivery-missing]'),
            drop: this.el.querySelector('[data-lp-drop]'),
            input: this.el.querySelector('[data-lp-input]'),
            list: this.el.querySelector('[data-lp-list]'),
            live: this.el.querySelector('[data-lp-live]'),
            choose: this.el.querySelector('[data-lp-choose]'),
            notice: this.el.querySelector('[data-lp-notice]'),
            partsPages: this.el.querySelector('[data-lp-parts-pages]'),
            nofile: this.el.querySelector('[data-lp-nofile]'),
            add: this.el.querySelector('[data-lp-add]'),
            dialog: this.el.querySelector('[data-lp-dialog]'),
            fieldset: this.el.querySelector('[data-lp-delivery]'),
            template: this.el.querySelector('.lp-upload__template'),
        };
        // „Datei auswählen“ im Kasten, nicht der Link „Weitere Datei“
        this.dom.choose = this.el.querySelector('[data-lp-drop] [data-lp-choose]');
        this.bind();
        if (this.inConfigurator) this.bindConfigurator();
        if (this.sendsAnalysis) this.bindAnalysis();
        else if (!this.onLinkPage) this.renderDelivery();
        this.restore();
        this.renderCompact();
        this.$emitter?.publish('ldProbaUpload/ready', { plugin: this });
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        const { default: fixtures } = await import('./fake-fixtures.js');
        const { FakeClient } = await import('./fake-client.js');
        // Teilstücke im Testbetrieb: 5 MiB je 120 ms, damit der Fortschritt sichtbar ist
        // Stand im localStorage, damit Neuladen und Wiederaufnehmen auch im Testbetrieb gehen
        return new FakeClient({ fixtures, delayMs: 150, chunkDelayMs: 120, dataOption: this.dataOption, storage: safeStorage('localStorage') });
    }

    /** Gespeicherten Lieferweg der Position laden (/ld-proba/cart/artwork); ohne Antwort bleibt die Wahl leer. */
    async loadDelivery() {
        const lineItemId = this.options.target?.lineItemId;
        if (!lineItemId || !this.client.cartArtwork) return;
        try {
            const cart = await this.client.cartArtwork();
            const item = (cart?.items || []).find((i) => i.lineItemId === lineItemId);
            if (item) this.delivery = deliveryFromItem(item);
            this.notRequired = item?.requiresArtwork === false;
            this.cartItem = item || null;
            this.lineArtwork = item?.artwork || null;
        } catch (e) {
            console.warn('[LdProbaUpload] Lieferweg laden', e);
        }
    }

    /** Ziel der Schnellprüfung: im Warenkorb die Position, im Konfigurator Produkt + aktuelle Konfiguration. */
    currentTarget() {
        return this.inConfigurator ? configuratorTarget(this.options.productId, this.configuration, this.holes, this.print) : this.options.target;
    }

    /** Konfigurator ohne bekannte Konfiguration: das Format gilt als noch nicht geprüft (N27). */
    markUnknownFormat() {
        if (!this.inConfigurator || this.configuration) return;
        const message = this.t('check.format.unknown');
        this.entries = this.entries.map((e) => (e.status === 'done' && e.upload ? { ...e, upload: withUnknownFormat(e.upload, message) } : e));
    }

    /** Konfigurator: auf Mensura hören (Konfiguration geändert, in den Warenkorb gelegt). */
    bindConfigurator() {
        let timer = null;
        // Antwort auf „Endformat aus Datei übernehmen“: bei Ablehnung des Kunden still, sonst Hinweis, warum nicht übernommen wurde
        document.addEventListener(MENSURA_FORMAT_RESULT, (e) => {
            const d = e.detail || {};
            if (d.productId && d.productId !== this.options.productId) return;
            if (d.adopted || !d.reason || d.reason === 'declined') return;
            this.notice(this.t(`check.format.not.${['fixedFormat', 'outOfRange'].includes(d.reason) ? d.reason : 'invalid'}`));
        });
        const onChange = (e) => {
            const d = e.detail || {};
            if (d.productId && d.productId !== this.options.productId) return;
            if (d.editLineItemId && d.editLineItemId !== this.editLineItemId) this.enterEdit(d.editLineItemId);
            if (sameConfiguration(d.configuration, this.configuration, d.holes, this.holes, d.print, this.print)) return;
            this.configuration = d.configuration || null;
            this.holes = d.holes || null;
            this.print = d.print || null;
            window.clearTimeout(timer);
            timer = window.setTimeout(() => this.recheck(), this.options.recheckDelayMs);
        };
        document.addEventListener(MENSURA_CHANGE, onChange);
        // N27: Mensuras erste Meldung kann vor diesem nachgeladenen Baustein gekommen sein
        const last = rememberedConfiguration(document, this.options.productId);
        if (last) onChange({ detail: last });
        document.addEventListener(MENSURA_CART_ADDED, (e) => {
            const done = this.attachToCart(e.detail || {});
            // Im Änderungsmodus wartet Mensura (höchstens 3 s), bis eine neu gewählte Datei an der Position hängt
            if (e.detail?.mode === 'update') e.detail.waitUntil?.(done);
        });
        // Mensura fragt die Vorschau nach (Teilungsvorschau lädt später): letzten Stand erneut senden
        document.addEventListener(MENSURA_PREVIEW_REQUEST, (e) => {
            const asked = e.detail || {};
            if (asked.editLineItemId && asked.editLineItemId !== this.editLineItemId) this.enterEdit(asked.editLineItemId);
            const detail = previewReply(asked, { productId: this.options.productId, last: this.lastPreviewDetail });
            if (detail) document.dispatchEvent(new CustomEvent(PROBA_PREVIEW, { detail: this.editLineItemId ? { ...detail, lineItemId: this.editLineItemId } : detail }));
        });
    }

    /**
     * F20: Mensura fragt die gezählten Bohrungen nach; im Warenkorb kommen neue `contours` der Position mit jeder
     * Speicherung (ldProba:artworkChanged dieser Position).
     */
    bindAnalysis() {
        document.addEventListener(MENSURA_ANALYSIS_REQUEST, (e) => {
            const asked = e.detail || {};
            if (asked.editLineItemId && asked.editLineItemId !== this.editLineItemId) this.enterEdit(asked.editLineItemId);
            const detail = analysisReply(asked, {
                productId: this.options.productId, lineItemId: this.options.target?.lineItemId || null, last: this.lastAnalysisDetail,
            });
            if (detail) document.dispatchEvent(new CustomEvent(PROBA_ANALYSIS, { detail: this.editLineItemId ? { ...detail, lineItemId: this.editLineItemId } : detail }));
        });
        const lineItemId = this.options.target?.lineItemId;
        if (!lineItemId) return;
        document.addEventListener('ldProba:artworkChanged', (e) => {
            if (e.detail?.lineItemId !== lineItemId || !e.detail.item?.artwork) return;
            this.lineArtwork = e.detail.item.artwork;
            this.emitAnalysis();
        });
    }

    /** ldProba:analysis senden, wenn sich Datei oder Konturen geändert haben (und für Nachfragen merken). */
    emitAnalysis() {
        if (!this.sendsAnalysis) return;
        const done = this.entries.find((e) => e.status === 'done' && e.upload?.id);
        const detail = analysisDetail(done?.upload || null, {
            productId: this.options.productId, lineItemId: this.editLineItemId || this.options.target?.lineItemId || null, artwork: this.lineArtwork,
        });
        const key = JSON.stringify(detail);
        if (key === this.lastAnalysis) return;
        this.lastAnalysis = key;
        this.lastAnalysisDetail = detail;
        document.dispatchEvent(new CustomEvent(PROBA_ANALYSIS, { detail }));
    }

    /**
     * Änderungsmodus: die Dateien der Position zeigen, ohne neuen Upload. Sie werden hier nicht gegen die noch nicht
     * übernommene Konfiguration geprüft (das bliebe nach „Abbrechen“ stehen); nach der Übernahme prüft der Server neu.
     */
    async enterEdit(lineItemId) {
        this.editLineItemId = lineItemId;
        try {
            await this.ready;
            const cart = await this.client.cartArtwork();
            const item = (cart?.items || []).find((i) => i.lineItemId === lineItemId);
            // Selbst gewählte Dateien nicht überschreiben
            if (!item?.uploads?.length || this.entries.length) return;
            const artwork = item.artwork || {};
            this.editOriginals = new Set(item.uploads.map((x) => x.id));
            this.lineArtwork = artwork; // Bohrungen der Position für ldProba:analysis
            this.editAcks = new Set((artwork.acknowledgements || []).map((a) => `${a.uploadId}|${a.key}`));
            this.entries = item.uploads.map((upload) => uploadedEntry(upload, artwork.acknowledgements || [], {
                distribution: artwork.distribution || [], answers: artwork.answers || [], cutContourColor: artwork.cutContourColor || null,
            }));
            this.renderList();
            this.changed();
        } catch (err) {
            console.warn('[LdProbaUpload] Dateien der Position laden', err);
        }
    }

    /** Übernommene Änderung: nur eine neu gewählte Datei wird an die Position gehängt. */
    async attachChanged(lineItemId) {
        const ids = this.doneEntries().map((e) => e.upload.id);
        const same = ids.length === this.editOriginals.size && ids.every((id) => this.editOriginals.has(id));
        if (this.unfinished().length) {
            this.pendingLines.push(lineItemId);
            const resume = this.unfinished().find((e) => e.resume)?.resume;
            if (resume) this.resumeStore.set(targetKey({ lineItemId }), resume);
            // Mensura wartet darauf (höchstens 3 s): ist der Upload bis dahin fertig, hängt die neue Datei an
            await new Promise((resolve) => { this.pendingResolve = resolve; });
            return;
        }
        // Neu angekreuzte Hinweise (z. B. „Angegebenes Format beibehalten“) gehen mit der Übernahme an die Position
        const newAcks = acknowledgements(this.entries).some((a) => !this.editAcks.has(`${a.uploadId}|${a.key}`));
        if (ids.length && (!same || newAcks)) await this.attach([lineItemId]);
    }

    /** ldProba:preview senden und für Nachfragen merken. */
    emitPreview(detail) {
        this.lastPreviewDetail = detail;
        document.dispatchEvent(new CustomEvent(PROBA_PREVIEW, { detail: this.editLineItemId ? { ...detail, lineItemId: this.editLineItemId } : detail }));
    }

    /**
     * Fertige Datei gegen die aktuelle Konfiguration neu prüfen (veraltete Antworten werden verworfen).
     * `target` überschreibt das Ziel (Warenkorb-Nachprüfung), `silent` lässt die Ansage weg.
     */
    async recheck({ target = null, silent = false } = {}) {
        const done = this.doneEntries();
        if (!done.length || !this.client.quickCheck) return;
        const seq = ++this.recheckSeq;
        const multi = done.length > 1;
        try {
            // Änderungsmodus: sofort zeigen, was die neuen Werte bedeuten, aber nichts speichern („Abbrechen“ ändert nichts)
            const persist = !target && this.editLineItemId ? false : undefined;
            const res = await this.client.quickCheck({ uploadIds: done.map((e) => e.upload.id), target: target || this.currentTarget(), persist });
            if (seq !== this.recheckSeq) return;
            for (const entry of done) {
                const current = this.entries.find((e) => e.id === entry.id);
                if (!current) continue;
                const next = applyQuickCheck(current.upload, current.acks, res);
                if (!next) continue;
                // Anderes Sollformat: „beibehalten“ galt dem alten, der Kunde entscheidet neu
                if (current.formatKept && (current.acks || []).includes('format.size') && !next.acks.includes('format.size')) this.setEntry(entry.id, { formatKept: false });
                if (multi) {
                    // Mehrere Dateien: die Seiten der Antwort gelten für alle Teile zusammen (Aufteilung der Position);
                    // Frage und Antwort bleiben je Datei wie im Backend
                    this.setEntry(entry.id, { upload: { ...next.upload, pages: current.upload.pages }, acks: next.acks });
                } else {
                    this.setEntry(entry.id, { upload: next.upload, acks: next.acks, ...pagesState(next.upload, current.distSaved ? distributionPayload(next.upload.id, current.distSaved) : [], answersPayload([current])) });
                }
            }
            this.setPartsPages(multi ? res.pages : null);
            this.entries = applySizeCheck(this.entries, this.t, this.serverSizes);
            this.markUnknownFormat();
            this.renderList();
            if (!silent) {
                const summary = this.doneEntries().map((e) => checkSummary(e, this.ctx())).filter(Boolean).join(' ');
                this.announce(`${this.t('configurator.rechecked')} ${summary}`);
            }
            this.changed();
        } catch (err) {
            console.warn('[LdProbaUpload] Schnellprüfung neu', err);
        }
    }

    /**
     * IDs, die an der Position hängen sollen: die fertigen Dateien; solange eine Ersatzdatei noch lädt, an ihrer Stelle
     * weiter die bisherige.
     */
    attachedIds() {
        return uploadIds(this.entries.map((e) => (e.status !== 'done' && this.replacing.get(e.id)) || e));
    }

    /** Fertig hochgeladene Dateien in der Reihenfolge der Teile. */
    doneEntries() {
        return this.entries.filter((e) => e.status === 'done' && e.upload?.id);
    }

    /**
     * Mehrere Dateien: Aufteilung über alle Teile aus den Gesamtseiten (pages von /quick-check). Gespeicherte Zeilen gelten
     * weiter, solange sie zu allen Teilen passen (nach Hinzufügen oder Entfernen muss der Kunde neu bestätigen).
     */
    setPartsPages(pages) {
        if (!pages || this.doneEntries().length < 2) {
            this.partsDist = null;
            return;
        }
        const saved = this.savedPartsDistribution ?? (this.partsDist?.distSaved ? partsDistributionPayload(this.partsDist.distSaved) : []);
        this.savedPartsDistribution = null;
        const ids = this.doneEntries().map((e) => e.upload.id);
        const fits = saved.length > 0 && ids.every((id) => saved.some((r) => r.uploadId === id)) && saved.every((r) => ids.includes(r.uploadId));
        const distRows = partsDistributionRows(this.entries, pages, fits ? saved : []);
        // Seitenfrage über alle Teile, Antwort an Teil a: gespeichert (Neuladen) bzw. bisherige, solange Frage und Teil a gleich sind
        const first = ids[0];
        const prev = this.partsDist;
        const savedAnswers = this.savedPartsAnswers;
        this.savedPartsAnswers = null;
        const answer = savedAnswers ? savedPartsAnswer(first, pages, savedAnswers)
            : (prev?.answer && prev.firstUploadId === first && prev.pages?.question?.key === pages.question?.key ? prev.answer : null);
        this.partsDist = { id: PARTS_ID, pages, distRows, distSaved: fits ? distRows : null, distDirty: false, answer, firstUploadId: first };
    }

    /** Nach jeder Änderung der Teile (fertig, entfernt, sortiert): Gesamtseiten neu holen bzw. Aufteilung der Teile lösen. */
    refreshParts() {
        if (this.doneEntries().length < 2) {
            if (this.partsDist) {
                this.partsDist = null;
                this.renderList();
            }
            return;
        }
        this.cartRechecked = true;
        this.recheck({ silent: true, target: cartRecheckTarget(this.options.context, this.options.target) });
    }

    /** Nach „In den Warenkorb“: Datei an die neue Position hängen und den Baustein für das nächste Produkt leeren. */
    async attachToCart(detail) {
        if (detail.ok === false) return;
        if (detail.mode === 'update') {
            await this.attachChanged(detail.replacedLineItemId || detail.lineItemId);
            return;
        }
        const unfinished = this.unfinished();
        if (!this.doneEntries().length && !unfinished.length) return;
        const lineItemId = addedLineItemId(detail, this.options.productId);
        if (!lineItemId) {
            this.notice(this.t('configurator.attachError'));
            return;
        }
        if (unfinished.length) {
            // Upload läuft noch (oder wartet auf „Erneut versuchen“): Position merken, nach dem Ende anhängen. Ohne das
            // ginge die Datei verloren und der Warenkorb fragte erneut danach.
            this.pendingLines.push(lineItemId);
            const resume = unfinished.find((e) => e.resume)?.resume;
            // Verlässt der Kunde die Seite, zeigt die Position den unterbrochenen Upload zum Fortsetzen
            if (resume) this.resumeStore.set(targetKey({ lineItemId }), resume);
            this.notice(this.t('configurator.pending'), 'success');
            this.announce(this.t('configurator.pending'));
            return;
        }
        await this.attach([lineItemId]);
    }

    /** Dateien, die noch nicht vollständig beim Server sind (abgelehnte zählen nicht). */
    unfinished() {
        return this.entries.filter((e) => ['queued', 'uploading', 'failed'].includes(e.status));
    }

    /** Die fertigen Dateien an die Positionen hängen; danach ist der Baustein frei für das nächste Produkt. */
    async attach(lineItemIds) {
        const done = this.doneEntries();
        if (!done.length) return;
        const names = done.map((e) => e.name).join(', ');
        try {
            for (const lineItemId of lineItemIds) {
                const item = await this.client.updateLineItemArtwork(lineItemId, {
                    delivery: 'upload', external: null, uploadIds: uploadIds(this.entries), acknowledgements: acknowledgements(this.entries),
                    ...this.pagesPayload(),
                });
                this.resumeStore.clear(targetKey({ lineItemId }));
                document.dispatchEvent(new CustomEvent('ldProba:artworkChanged', { detail: { lineItemId, item } }));
            }
            // Vertrag 0.8.3: einmal mit der neuen Position nachprüfen, damit das Ergebnis das Bohrbild-Soll aus
            // ldMensura.holes der Position enthält (auch ohne holes aus dem Mensura-Frontend); Fehler stören nicht
            for (const lineItemId of lineItemIds) {
                this.client.quickCheck?.({ uploadIds: done.map((e) => e.upload.id), target: { lineItemId } })
                    ?.catch((err) => console.warn('[LdProbaUpload] Nachprüfung im Warenkorb', err));
            }
            this.resumeStore.clear(this.resumeKey);
            this.entries = [];
            this.partsDist = null;
            this.renderList();
            this.notice(this.t('configurator.attached', { name: names }), 'success');
            this.announce(this.t('configurator.attached', { name: names }));
            this.changed();
        } catch (err) {
            console.warn('[LdProbaUpload] an Position hängen', err);
            const key = partErrorKey(err);
            this.notice(key ? this.t(key, { max: this.maxFiles }) : this.t('configurator.attachError'));
        }
    }

    /** Bereich unter den Radios, Hinweis „was fehlt“ und Sichtbarkeit der Ablagefläche aktualisieren. */
    renderDelivery() {
        this.dom.deliveryDetail.innerHTML = renderDeliveryDetail(this.delivery, this.ctx(), this.inputId);
        this.dom.deliveryMissing.textContent = deliveryMissingText(this.delivery, this.ctx());
        this.dom.uploadArea.hidden = !this.compact && !showUploadArea(this.delivery);
        this.renderCompact();
        for (const r of this.el.querySelectorAll('[data-lp-delivery-choice]')) r.checked = r.value === this.delivery.delivery;
    }

    /** Lieferweg wählen (Radio, Vorschlag bei zu großer Datei, automatisch beim Wählen einer Datei). */
    setDelivery(value, { focus = false } = {}) {
        if (this.delivery.delivery === value) return;
        this.delivery = { ...this.delivery, delivery: value };
        this.renderDelivery();
        if (focus) this.el.querySelector(`[data-lp-delivery-choice][value="${value}"]`)?.focus();
        this.announce(this.t('live.delivery', { choice: this.t(`delivery.${value}`) }));
        this.saveDelivery();
        this.changed();
    }

    /** Wahl an der Position speichern; die Antwort liefert den Hinweis zum Liefertermin. */
    async saveDelivery(extra = {}) {
        const payload = deliveryPayload(this.delivery);
        if (!payload) return;
        const item = await this.saveArtwork({ ...payload, ...extra });
        if (item && 'deliveryNote' in item) {
            this.delivery = { ...this.delivery, deliveryNote: item.deliveryNote || null };
            const date = this.dom.deliveryDetail.querySelector('.lp-delivery__date');
            if (date && item.deliveryNote) date.lastChild.textContent = ` ${item.deliveryNote}`;
        }
    }

    /** PATCH an der Warenkorbposition; Fehler → Hinweis, null. Erfolg meldet `ldProba:artworkChanged` (Bestellsperre). */
    async saveArtwork(payload) {
        const lineItemId = this.options.target?.lineItemId;
        if (!lineItemId) return null;
        try {
            const item = await this.client.updateLineItemArtwork(lineItemId, payload);
            document.dispatchEvent(new CustomEvent('ldProba:artworkChanged', { detail: { lineItemId, item } }));
            this.applyServerItem(item);
            return item;
        } catch (err) {
            console.warn('[LdProbaUpload] speichern', err);
            const key = partErrorKey(err);
            this.notice(key ? this.t(key, { max: this.maxFiles }) : this.t('delivery.saveError'));
            return null;
        }
    }

    /** Antwort des Backends: `files.size_mismatch` je Teil mit dessen Wortlaut übernehmen (nur neu zeichnen, wenn anders). */
    applyServerItem(item) {
        if (!item || !Array.isArray(item.uploads)) return;
        this.serverSizes = serverSizeResults(item);
        const before = JSON.stringify(this.entries.map((e) => e.upload?.quickCheck || null));
        this.entries = applySizeCheck(this.entries, this.t, this.serverSizes);
        if (JSON.stringify(this.entries.map((e) => e.upload?.quickCheck || null)) !== before) {
            this.renderList();
            this.changed();
        }
    }

    /**
     * Nach Neuladen: schon an der Position hängende Datei samt Prüfergebnis und Bestätigungen anzeigen (aus
     * /cart/artwork), sonst einen gemerkten, unterbrochenen Upload.
     */
    restore() {
        const all = this.delivery.delivery === 'upload' ? uploadsInPartOrder(this.cartItem) : [];
        const uploaded = all.slice(0, this.maxFiles > 1 ? this.maxFiles : 1);
        if (uploaded.length) {
            const a = this.cartItem.artwork || {};
            this.entries = uploaded.map((u) => uploadedEntry(u, a.acknowledgements || [], { distribution: a.distribution, answers: a.answers, cutContourColor: a.cutContourColor }));
            this.serverSizes = serverSizeResults(this.cartItem);
            this.entries = applySizeCheck(this.entries, this.t, this.serverSizes);
            // Mehrere Dateien: ein unterbrochener weiterer Teil bleibt sichtbar, gespeicherte Aufteilung gilt für alle Teile
            const stored = this.maxFiles > 1 ? this.resumeStore.get(this.resumeKey) : null;
            if (stored && !uploaded.some((u) => u.id === stored.uploadId)) {
                this.entries.push(restoredEntry(stored, bytesDone(stored.size, stored.chunkSize, stored.done)));
            } else {
                this.resumeStore.clear(this.resumeKey);
            }
            if (uploaded.length > 1) {
                this.savedPartsDistribution = a.distribution || [];
                this.savedPartsAnswers = a.answers || [];
            }
            this.renderList();
            this.changed();
            if (uploaded.length > 1) this.refreshParts();
            else this.recheckCart();
            return;
        }
        const stored = this.resumeStore.get(this.resumeKey);
        if (!stored) return;
        this.entries = [restoredEntry(stored, bytesDone(stored.size, stored.chunkSize, stored.done))];
        this.renderList();
        this.changed();
    }

    /**
     * Warenkorb (Vertrag 0.8.3): angehängte Datei beim Laden einmal mit der Position nachprüfen; das Soll (z. B.
     * Bohrbild aus ldMensura.holes) kennt nur der Server, das Ergebnis aus dem Konfigurator kann veraltet sein.
     */
    recheckCart() {
        const target = cartRecheckTarget(this.options.context, this.options.target);
        if (!target || this.cartRechecked) return;
        this.cartRechecked = true;
        this.recheck({ target, silent: true });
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
        return {
            formats: this.formats, options: this.settings, t: this.t, locale: this.options.locale,
            storefrontUrl: this.options.storefrontUrl, safetyMm: this.options.safetyMm,
            previewOpen: this.options.context === 'configurator' || this.options.context === 'link',
            // Link-Seite: Aufteilung/Antworten gehen mit attach mit (Vertrag 0.4), die Konturfarbe nicht
            contourDisabled: this.options.context === 'link',
            linkPage: this.options.context === 'link',
            maxFiles: this.maxFiles || 1,
            // Format aus der Datei übernehmen geht nur im Konfigurator (Mensura rechnet den Preis neu)
            adoptFormat: this.options.context === 'configurator',
        };
    }

    bind() {
        const { drop, input } = this.dom;
        this.el.addEventListener('click', (e) => {
            if (this.compact && this.compactClick(e)) return;
            if (e.target.closest('[data-lp-choose]')) { this.replaceId = null; input.click(); return; }
            const remove = e.target.closest('[data-lp-remove]');
            if (remove) { this.remove(remove.getAttribute('data-lp-remove')); return; }
            const move = e.target.closest('[data-lp-move]');
            if (move) { this.move(move.getAttribute('data-lp-move'), Number(move.getAttribute('data-lp-move-dir'))); return; }
            const retry = e.target.closest('[data-lp-retry]');
            if (retry) { this.retry(retry.getAttribute('data-lp-retry')); return; }
            if (e.target.closest('[data-lp-suggest-external]')) this.setDelivery('external', { focus: true });
        });
        input.addEventListener('change', () => {
            this.add(input.files);
            input.value = '';
        });
        // PDF-Vorschau erst zeichnen, wenn sie aufgeklappt wird (toggle steigt nicht auf → capture)
        this.dom.list.addEventListener('toggle', (e) => {
            if (e.target.matches?.('.lp-preview-toggle') && e.target.open) this.hydratePdfPreviews();
            const id = e.target.getAttribute?.('data-lp-details');
            if (id) this.detailsOpen[e.target.open ? 'add' : 'delete'](id);
        }, true);
        this.el.addEventListener('input', (e) => {
            const qty = e.target.closest?.('[data-lp-dist-qty]');
            if (qty) this.distInput(qty.getAttribute('data-lp-dist-qty'), Number(qty.getAttribute('data-lp-dist-page')), qty.value, qty.getAttribute('data-lp-dist-upload'));
        });
        this.el.addEventListener('click', (e) => {
            if (e.target.closest?.('[data-lp-template]')) { this.downloadTemplate(); return; }
            const adopt = e.target.closest?.('[data-lp-adopt-format]');
            if (adopt) { this.adoptFormat(adopt.getAttribute('data-lp-adopt-format'), +adopt.getAttribute('data-lp-w'), +adopt.getAttribute('data-lp-h')); return; }
            const scale = e.target.closest?.('[data-lp-scale-format]');
            if (scale) { this.scaleFormat(scale.getAttribute('data-lp-scale-format')); return; }
            const keep = e.target.closest?.('[data-lp-keep-format]');
            if (keep) { this.keepFormat(keep.getAttribute('data-lp-keep-format')); return; }
            const save = e.target.closest?.('[data-lp-dist-save]');
            if (save) this.distSave(save.getAttribute('data-lp-dist-save'));
        });
        this.el.addEventListener('change', (e) => {
            const contour = e.target.closest?.('[data-lp-contour-choice]');
            if (contour) { this.chooseContour(contour.getAttribute('data-lp-contour-choice'), contour.value, contour.id); return; }
            const answer = e.target.closest?.('[data-lp-answer]');
            if (answer) { this.answer(answer.getAttribute('data-lp-answer'), answer.value, answer.id); return; }
            const box = e.target.closest?.('[data-lp-ack]');
            if (box) { this.acknowledge(box.getAttribute('data-lp-ack'), box.getAttribute('data-lp-ack-key'), box.checked, box); return; }
            const choice = e.target.closest?.('[data-lp-delivery-choice]');
            if (choice) { this.setDelivery(choice.value); return; }
            if (e.target.closest?.('[data-lp-ext-channel]')) {
                this.delivery = { ...this.delivery, external: { ...this.delivery.external, channel: e.target.value || null } };
                this.dom.deliveryMissing.textContent = deliveryMissingText(this.delivery, this.ctx());
                this.saveDelivery();
                this.changed();
                return;
            }
            if (e.target.closest?.('[data-lp-ext-note]')) {
                this.delivery = { ...this.delivery, external: { ...this.delivery.external, note: e.target.value } };
                this.saveDelivery();
            }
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
        const replaceId = this.replaceId;
        this.replaceId = null;
        if (!list.length) return;
        if (replaceId && this.entries.some((e) => e.id === replaceId)) {
            this.replace(replaceId, list[0]);
            return;
        }
        if (this.maxFiles > 1) {
            this.addParts(list);
            return;
        }
        if (list.length > 1) {
            this.notice(this.t('error.multiple'));
            return;
        }
        this.notice('');
        if (!this.inConfigurator && !this.onLinkPage && this.delivery.delivery !== 'upload') this.setDelivery('upload');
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

    /**
     * „Ersetzen“: die neue Datei lädt an die Stelle der alten; die alte bleibt an der Position, bis die neue vollständig
     * da ist (erst dann wird gespeichert und die alte verworfen). Scheitert die neue, steht die alte wieder da.
     */
    replace(id, file) {
        const index = this.entries.findIndex((e) => e.id === id);
        const old = this.entries[index];
        this.notice('');
        const { entry } = setFile([], file, this.settings, { dataOption: this.dataOption });
        const reason = entry.status === 'rejected' ? rejectMessage(entry, this.ctx())
            : (this.entries.length > 1 && entry.meta.type !== 'pdf' ? this.t('error.partsPdfOnly') : null);
        if (reason) {
            this.notice(this.t('live.rejected', { name: entry.name, reason }));
            this.announce(this.t('live.rejected', { name: entry.name, reason }));
            return;
        }
        this.replacing.set(entry.id, old);
        this.entries = this.entries.map((e, i) => (i === index ? entry : e));
        this.renderList();
        this.changed();
        this.pump();
    }

    /** Klicks der kompakten Ansicht; true = erledigt. */
    compactClick(e) {
        const replace = e.target.closest('[data-lp-replace]');
        if (replace) {
            this.replaceId = replace.getAttribute('data-lp-replace');
            this.dom.input.click();
            return true;
        }
        const open = e.target.closest('[data-lp-open-panel]');
        if (open) {
            const way = open.getAttribute('data-lp-open-panel');
            this.panelOpen = true;
            if (way === 'external') this.setDelivery('external');
            this.renderCompact();
            (way === 'external' ? this.el.querySelector('[data-lp-ext-channel]') : this.dom.choose)?.focus();
            return true;
        }
        if (e.target.closest('[data-lp-send-later]')) {
            this.panelOpen = false;
            this.setDelivery('later');
            this.dom.nofile.querySelector('button')?.focus();
            return true;
        }
        const preview = e.target.closest('[data-lp-preview-open]');
        if (preview) {
            this.openPreview(preview.getAttribute('data-lp-preview-open'));
            return true;
        }
        if (e.target.closest('[data-lp-dialog-close]') || e.target === this.dom.dialog) {
            this.dom.dialog.close();
            return true;
        }
        return false;
    }

    openPreview(id) {
        const entry = this.entries.find((x) => x.id === id);
        if (!entry || !this.dom.dialog) return;
        this.dom.dialog.innerHTML = renderDialog(entry, this.ctx());
        this.dom.dialog.setAttribute('aria-labelledby', `lp-dialog-title-${entry.id}`);
        this.dom.dialog.showModal();
        this.hydratePdfPreviews();
    }

    /** Zeile ohne Datei, Kasten und „Weitere Datei“ passend zum Stand zeigen. */
    renderCompact() {
        if (!this.compact || !this.dom?.nofile || !this.dom.list) return;
        const has = this.entries.length > 0;
        const external = this.delivery.delivery === 'external';
        const channel = (this.settings?.external?.channels || []).find((c) => c.key === this.delivery.external?.channel)?.label || null;
        const line = has ? '' : renderNoFile(this.delivery, this.ctx(), { confirm: this.options.confirm, channel });
        // „Anderer Weg“ ohne Dienst: Kasten offen, sonst bliebe die Angabe unsichtbar offen
        const panel = !has && (this.panelOpen || (external && !this.delivery.external?.channel));
        const lineHtml = panel ? '' : line;
        if (this.dom.nofile.innerHTML !== lineHtml) this.dom.nofile.innerHTML = lineHtml;
        if (this.dom.fieldset) this.dom.fieldset.hidden = !panel;
        this.dom.drop.hidden = !panel || external;
        if (this.dom.template) this.dom.template.hidden = !panel || external;
        const more = has && this.maxFiles > 1 && this.entries.length < this.maxFiles;
        this.dom.add.hidden = !more;
        this.dom.add.textContent = this.t('chooseMore');
    }

    /** Mehrere Dateien (Store-API 0.9): anhängen bis maxFiles, nur PDF bei mehreren Teilen, Rest mit Hinweis. */
    addParts(files) {
        this.notice('');
        if (!this.inConfigurator && !this.onLinkPage && this.delivery.delivery !== 'upload') this.setDelivery('upload');
        const result = addFiles(this.entries, files, this.settings, { dataOption: this.dataOption, sameFile });
        this.entries = result.entries;
        this.renderList();
        const parts = partsOf(this.entries);
        const messages = result.added.map((e) => (e.status === 'rejected'
            ? this.t('live.rejected', { name: e.name, reason: rejectMessage(e, this.ctx()) })
            : this.t('live.added', { name: e.name, part: parts.find((p) => p.id === e.id)?.label || 'A' })));
        if (result.tooMany) {
            this.notice(this.t('error.tooMany', { max: this.maxFiles }));
            messages.push(this.t('error.tooMany', { max: this.maxFiles }));
        }
        this.announce(messages.join(' '));
        this.changed();
        this.pump();
    }

    /** Teil nach oben (−1) oder unten (+1) schieben: Teile a, b … und Seitenzählung folgen der Liste. */
    move(id, delta) {
        const next = moveEntry(this.entries, id, delta);
        if (next === this.entries) return;
        this.entries = applySizeCheck(next, this.t, null);
        this.renderList();
        const entry = this.entries.find((e) => e.id === id);
        const part = partOf(this.entries, id);
        // Fokus auf demselben Knopf, am Rand (gesperrt) auf dem anderen
        const buttons = [...this.dom.list.querySelectorAll(`[data-lp-move="${CSS.escape(id)}"]`)];
        (buttons.find((b) => Number(b.getAttribute('data-lp-move-dir')) === delta && !b.disabled) || buttons.find((b) => !b.disabled))?.focus();
        this.announce(this.t('live.moved', { name: entry.name, part: part?.label || 'A' }));
        this.dropAnswerIfFirstChanged();
        this.changed();
        if (entry.status === 'done' || this.doneEntries().length > 1) {
            this.saveArtwork({ uploadIds: this.attachedIds(), acknowledgements: acknowledgements(this.entries), answers: this.answersNow() });
            this.refreshParts();
        }
    }

    /** Eintrag aufgeben: laufenden Upload abbrechen, beim Backend angelegten Upload verwerfen. */
    discard(entry) {
        if (this.active?.id === entry.id) this.active.controller.abort();
        // Gemerkter Upload gehört evtl. zu einem anderen Teil: nur den eigenen vergessen
        const stored = this.resumeStore.get(this.resumeKey);
        if (!stored || this.maxFiles <= 1 || stored.uploadId === entry.uploadId || stored.uploadId === entry.resume?.uploadId) this.resumeStore.clear(this.resumeKey);
        const uploadId = entry.upload?.id || entry.uploadId;
        // Datei, die an der bearbeiteten Position hängt: nie löschen (die Änderung ist noch nicht übernommen)
        if (uploadId && entry.status !== 'rejected' && !this.editOriginals.has(uploadId)) {
            this.client.uploadDelete(uploadId).catch((err) => console.warn('[LdProbaUpload] verwerfen', err));
        }
    }

    notice(text, type = 'warning') {
        this.dom.notice.textContent = text;
        this.dom.notice.hidden = !text;
        this.dom.notice.classList.toggle('alert-warning', type !== 'success');
        this.dom.notice.classList.toggle('alert-success', type === 'success');
        this.dom.notice.setAttribute('role', type === 'success' ? 'status' : 'alert');
    }

    /** Entfernen; während des Uploads = Abbrechen. Fertige Uploads werden beim Backend verworfen. */
    remove(id) {
        const entry = this.entries.find((e) => e.id === id);
        if (!entry) return;
        this.discard(entry);
        this.notice('');
        const old = this.replacing.get(id);
        if (old) {
            // Ersetzen abgebrochen: die bisherige Datei steht wieder da (sie hing die ganze Zeit an der Position)
            this.replacing.delete(id);
            this.entries = this.entries.map((e) => (e.id === id ? old : e));
            this.renderList();
            this.announce(this.t('row.kept', { name: old.name }));
            this.changed();
            return;
        }
        this.entries = applySizeCheck(removeEntry(this.entries, id), this.t, null);
        if (this.doneEntries().length < 2) this.partsDist = null;
        this.renderList();
        (this.compact && !this.entries.length ? this.dom.nofile.querySelector('button') : this.dom.choose)?.focus();
        this.announce(this.t(entry.status === 'uploading' ? 'live.cancelled' : 'live.removed', { name: entry.name }));
        this.changed();
        // Fertige Datei war an der Position: Zuordnung lösen, Teile neu zählen
        if (entry.status === 'done') {
            this.dropAnswerIfFirstChanged();
            this.saveArtwork({ uploadIds: this.attachedIds(), acknowledgements: acknowledgements(this.entries), answers: this.answersNow() });
            this.refreshParts();
        }
    }

    /** Aufteilung und Antworten der fertigen Datei(en) für PATCH (F7); leer, solange nichts gespeichert ist. */
    pagesPayload() {
        const distribution = this.doneEntries().length > 1
            ? (this.partsDist?.distSaved ? partsDistributionPayload(this.partsDist.distSaved) : [])
            : this.entries.filter((e) => e.status === 'done' && e.distSaved).flatMap((e) => distributionPayload(e.upload.id, e.distSaved));
        const answers = this.answersNow();
        const done = this.entries.find((e) => e.status === 'done' && e.upload?.id);
        const color = done ? savedContour(done.upload, done.contour) : null;
        return { ...(distribution.length ? { distribution } : {}), ...(answers.length ? { answers } : {}), ...(color ? { cutContourColor: color } : {}) };
    }

    /** Antworten für den Payload: eine Datei je Datei, mehrere Dateien die Gesamtfrage an Teil a (Store-API 0.9). */
    answersNow() {
        if (this.doneEntries().length > 1) return this.partsDist ? partsAnswersPayload(this.partsDist.firstUploadId, this.partsDist.pages, this.partsDist.answer) : [];
        return answersPayload(this.entries);
    }

    /**
     * Nach Umsortieren oder Entfernen: Ist Teil a jetzt eine andere Datei, gilt die Antwort auf die Gesamtfrage nicht mehr
     * (der Kern lehnt eine Antwort an einem anderen Teil mit 422 PROBA__ANSWER_INVALID ab); der Kunde antwortet neu.
     */
    dropAnswerIfFirstChanged() {
        const done = this.doneEntries();
        if (!this.partsDist) return;
        if (done.length < 2) { this.partsDist = null; return; }
        if (this.partsDist.firstUploadId !== done[0].upload.id) {
            this.partsDist = { ...this.partsDist, answer: null, firstUploadId: done[0].upload.id };
        }
    }

    /** Ist eine Frage zu den Seiten offen? (bei mehreren Dateien die Gesamtfrage) */
    questionOpen() {
        if (this.doneEntries().length > 1) return !!(this.partsDist?.pages?.question && !this.partsDist.answer);
        return this.entries.some((e) => e.status === 'done' && e.upload?.pages?.question && !e.answer);
    }

    /** Konturfarbe wählen (F8) und speichern; „keine davon“ speichert nichts und zeigt den Hinweis auf eine neue Datei. */
    async chooseContour(id, value, focusId) {
        const entry = this.entries.find((e) => e.id === id);
        if (!entry) return;
        const before = entry.contour;
        this.setEntry(id, { contour: value }, true);
        document.getElementById(focusId)?.focus();
        const color = value === CONTOUR_NONE ? null : value;
        this.announce(color ? this.t('contour.chosen', { color }) : this.t('contour.noneHint'));
        const lineItemId = this.options.target?.lineItemId;
        if (lineItemId) {
            try {
                const item = await this.client.updateLineItemArtwork(lineItemId, { cutContourColor: color });
                document.dispatchEvent(new CustomEvent('ldProba:artworkChanged', { detail: { lineItemId, item } }));
            } catch (err) {
                this.setEntry(id, { contour: before }, true);
                this.notice(err?.errors?.[0]?.detail || this.t('pages.saveError'));
                return;
            }
        }
        this.changed();
    }

    /** Eingabe in der Aufteilung: Summe live prüfen, ohne die Liste neu zu bauen (Fokus bleibt im Feld). */
    distInput(id, page, value, uploadId = null) {
        const entry = this.distOwner(id);
        if (!entry) return;
        const rows = entry.distRows.map((r) => (r.page === page && (!uploadId || r.uploadId === uploadId) ? { ...r, quantity: parseQuantity(value) } : r));
        this.setDist(id, { distRows: rows, distDirty: true });
        this.updateDistUi(id);
    }

    /** Aufteilung einer Datei bzw. (id PARTS_ID) über alle Teile der Position. */
    distOwner(id) {
        if (id === PARTS_ID) return this.partsDist ? { ...this.partsDist, upload: { pages: this.partsDist.pages } } : null;
        return this.entries.find((e) => e.id === id) || null;
    }

    setDist(id, patch) {
        if (id === PARTS_ID) this.partsDist = this.partsDist ? { ...this.partsDist, ...patch } : null;
        else this.setEntry(id, patch);
    }

    updateDistUi(id) {
        const entry = this.distOwner(id);
        const box = this.el.querySelector(`[data-lp-dist="${CSS.escape(id)}"]`);
        if (!entry || !box) return;
        const status = distributionStatus(entry.distRows, entry.upload.pages.quantity);
        const sum = sumText(status, this.ctx());
        const line = box.querySelector('[data-lp-dist-sum]');
        line.className = `lp-pages__sum ${sum.cls}`;
        line.innerHTML = `<span aria-hidden="true">${sum.icon}</span> ${esc(sum.text)}`;
        const saved = entry.distSaved && !entry.distDirty;
        box.querySelector('[data-lp-dist-save]').disabled = !status.valid || saved;
        box.querySelector('[data-lp-dist-saved]').hidden = !saved;
    }

    /** Aufteilung speichern: im Warenkorb per PATCH, im Konfigurator mit „In den Warenkorb“. */
    async distSave(id) {
        const entry = this.distOwner(id);
        if (!entry || !distributionStatus(entry.distRows, entry.upload.pages.quantity).valid) return;
        const lineItemId = this.options.target?.lineItemId;
        if (lineItemId) {
            try {
                const distribution = id === PARTS_ID ? partsDistributionPayload(entry.distRows) : distributionPayload(entry.upload.id, entry.distRows);
                const item = await this.client.updateLineItemArtwork(lineItemId, { distribution });
                document.dispatchEvent(new CustomEvent('ldProba:artworkChanged', { detail: { lineItemId, item } }));
            } catch (err) {
                this.notice(err?.errors?.[0]?.detail || this.t('pages.saveError'));
                return;
            }
        }
        this.setDist(id, { distSaved: entry.distRows, distDirty: false });
        this.updateDistUi(id);
        this.announce(this.t('pages.saved'));
        this.changed();
    }

    /** Antwort auf die Frage zu den Seiten speichern (im Konfigurator mit „In den Warenkorb“). */
    async answer(id, value, focusId) {
        const entry = this.distOwner(id);
        if (!entry) return;
        const before = entry.answer;
        this.setDist(id, { answer: value });
        this.renderList();
        document.getElementById(focusId)?.focus();
        if (value === 'upload_more') this.announce(this.t('pages.uploadMore'));
        const lineItemId = this.options.target?.lineItemId;
        if (lineItemId) {
            try {
                const item = await this.client.updateLineItemArtwork(lineItemId, { answers: this.answersNow() });
                document.dispatchEvent(new CustomEvent('ldProba:artworkChanged', { detail: { lineItemId, item } }));
            } catch (err) {
                this.setDist(id, { answer: before });
                this.renderList();
                this.notice(err?.errors?.[0]?.detail || this.t('pages.saveError'));
                return;
            }
        }
        this.changed();
    }

    /** Druckvorlage (PDF) zum gewählten Format herunterladen (Store-API 0.9.5). */
    async downloadTemplate() {
        const target = this.currentTarget();
        if (!target || (!target.configuration && !target.lineItemId && !target.linkToken && !target.orderLineItemId)) {
            this.notice(this.t('template.noFormat'));
            return;
        }
        try {
            const { blob, fileName } = await this.client.template({ target });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = fileName;
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 10000);
        } catch (err) {
            console.warn('[LdProbaUpload] Druckvorlage', err);
            this.notice(err?.code === 'PROBA__TEMPLATE_NO_FORMAT' ? this.t('template.noFormat') : this.t('template.error'));
        }
    }

    /** „Endformat aus Datei übernehmen“: Mensura zeigt den neuen Preis und setzt Breite × Höhe (Store-API 0.9.4). */
    adoptFormat(id, widthMm, heightMm) {
        if (!(widthMm > 0) || !(heightMm > 0)) return;
        document.dispatchEvent(new CustomEvent(PROBA_ADOPT_FORMAT, { detail: { productId: this.options.productId, uploadId: id, widthMm, heightMm } }));
        this.announce(this.t('live.formatAdopt'));
    }

    /** „Auf Endformat hochskalieren“: wir drucken die Datei vergrößert; die Auflösung danach steht in der Prüfung (nur Anzeige). */
    scaleFormat(id) {
        if (!this.entries.some((e) => e.id === id)) return;
        this.setEntry(id, { formatScaled: true, formatKept: false });
        this.showFormatChoice(id);
        this.announce(this.t('check.format.scaledLive'));
        this.changed();
        if ((this.entries.find((e) => e.id === id)?.acks || []).includes('format.size')) this.acknowledge(id, 'format.size', false, null);
    }

    /** „Angegebenes Format beibehalten“: aus dem Format-Fehler wird ein Hinweis (shownUpload). */
    keepFormat(id) {
        if (!this.entries.some((e) => e.id === id)) return;
        this.setEntry(id, { formatKept: true, formatScaled: false });
        this.showFormatChoice(id);
        const { w, h } = this.expectedFormat(id);
        this.announce(this.t('check.format.keptText', { w, h }));
        this.changed();
        // G-24: bewusste Entscheidung an der Position festhalten, damit die Druckvorstufe sie in der Akte sieht
        this.acknowledge(id, 'format.size', true, null);
    }

    /**
     * Nach der Format-Entscheidung neu zeichnen (Status, Hinweis, Knöpfe weg) und den Fokus auf den Format-Punkt setzen,
     * denn der gedrückte Knopf verschwindet (N28).
     */
    showFormatChoice(id) {
        this.renderList();
        const item = this.dom.list.querySelector(`[data-lp-item="${CSS.escape(id)}"] [data-lp-check-key="format.size"]`);
        if (!item) return;
        for (let box = item.closest('details'); box; box = box.parentElement?.closest('details')) box.open = true;
        item.setAttribute('tabindex', '-1');
        item.focus();
    }

    expectedFormat(id) {
        const results = this.entries.find((e) => e.id === id)?.upload?.quickCheck?.results || [];
        const { widthMm = '', heightMm = '' } = results.find((r) => r.key === 'format.size')?.expected || {};
        return { w: String(widthMm).replace('.', ','), h: String(heightMm).replace('.', ',') };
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
            const item = await this.client.updateLineItemArtwork(lineItemId, { uploadIds: this.attachedIds(), acknowledgements: acknowledgements(this.entries) });
            document.dispatchEvent(new CustomEvent('ldProba:artworkChanged', { detail: { lineItemId, item } }));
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
        const row = this.compact && entry ? this.dom.list.querySelector(`[data-lp-item="${CSS.escape(id)}"]`) : null;
        if (!row) return;
        const v = verdict(entry, this.ctx());
        const badge = row.querySelector('[data-lp-verdict]');
        if (badge) {
            badge.className = `lp-row__verdict is-${v.cls}`;
            badge.textContent = v.text;
        }
        const missing = row.querySelector('[data-lp-missing-text]');
        if (missing) missing.textContent = missingText(entry, this.ctx());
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
        this.changed();
        this.announce(entry.resume && entry.loaded > 0
            ? this.t('live.resumed', { name: entry.name, percent: percent(entry) })
            : this.t('live.started', { name: entry.name }));
        let lastPercent = -1;
        const file = entry.file;
        try {
            const target = this.currentTarget();
            const { upload } = await uploadFile(this.client, file, {
                target,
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
            this.setEntry(entry.id, { status: 'done', upload, loaded: entry.size, resume: null, contour: null, ...pagesState(upload) });
            this.entries = applySizeCheck(this.entries, this.t, this.serverSizes);
            this.markUnknownFormat();
            this.renderList();
            // N27: Konfiguration kam oder änderte sich während des Uploads → einmal gegen die aktuellen Werte nachprüfen
            if (this.inConfigurator && JSON.stringify(target) !== JSON.stringify(this.currentTarget())) this.recheck();
            const doneEntry = this.entries.find((e) => e.id === entry.id);
            this.announce(`${this.t('live.done', { name: entry.name })} ${this.t('check.title')}: ${checkSummary(doneEntry, this.ctx())}`);
            this.$emitter?.publish('ldProbaUpload/uploaded', { entry: this.entries.find((e) => e.id === entry.id), upload });
            // Datei an die Position hängen (Lieferweg „Jetzt hochladen“)
            const old = this.replacing.get(entry.id);
            this.replacing.delete(entry.id);
            const saved = this.saveArtwork({ delivery: 'upload', external: null, uploadIds: this.attachedIds(), acknowledgements: acknowledgements(this.entries) });
            if (old) {
                // Erst verwerfen, wenn die Position die neue Datei hat; sonst bliebe sie ohne
                saved?.then?.((item) => {
                    if (item) this.discard(old);
                });
                this.renderList();
            }
            this.refreshParts();
        } catch (e) {
            const code = errorCode(e);
            if (code !== 'aborted' && this.entries.some((x) => x.id === entry.id)) {
                const rejected = code === 'tooLarge' || code === 'format';
                if (rejected) this.resumeStore.clear(this.resumeKey);
                this.setEntry(entry.id, { status: rejected ? 'rejected' : 'failed', code, meta: { detail: e?.errors?.[0]?.detail || null }, ...(rejected ? { resume: null } : {}) }, true);
                const old = this.replacing.get(entry.id);
                if (rejected && old) {
                    this.replacing.delete(entry.id);
                    this.entries = this.entries.map((x) => (x.id === entry.id ? old : x));
                    this.renderList();
                    this.notice(`${this.t('live.rejected', { name: entry.name, reason: rejectMessage({ code, meta: {} }, this.ctx()) })} ${this.t('row.kept', { name: old.name })}`);
                }
                this.announce(this.t('live.failed', { name: entry.name, reason: rejectMessage({ code, meta: {} }, this.ctx()) }));
                if (!rejected) console.warn('[LdProbaUpload]', e);
            }
        } finally {
            this.active = null;
            this.changed();
            this.pump();
            if (this.pendingLines.length && !this.active && !this.unfinished().length) {
                this.attach(this.pendingLines.splice(0)).finally(() => this.pendingResolve?.());
            }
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

    /** Platzhalter offener PDF-Vorschauen durch die mit pdf.js gezeichnete Seite ersetzen (einmal je Datei/Seite). */
    hydratePdfPreviews() {
        for (const g of this.el.querySelectorAll('[data-lp-preview-pdf]')) {
            if (!g.closest('.lp-row__thumb, dialog[open], details[open]')) continue;
            const url = g.getAttribute('data-lp-preview-pdf');
            const page = Number(g.getAttribute('data-lp-preview-page')) || 1;
            const key = `${url}#${page}`;
            if (!this.pdfImages.has(key)) this.pdfImages.set(key, renderPdfPage(url, { page }));
            const note = g.closest('[data-lp-preview]')?.querySelector('[data-lp-preview-note]');
            Promise.resolve(this.pdfImages.get(key)).then((src) => {
                this.pdfImages.set(key, src);
                if (!g.isConnected) return;
                const w = g.getAttribute('data-lp-preview-w');
                const h = g.getAttribute('data-lp-preview-h');
                g.innerHTML = `<image href="${esc(src)}" x="0" y="0" width="${w}" height="${h}" preserveAspectRatio="none"/>`;
                g.removeAttribute('data-lp-preview-pdf');
                if (note) note.remove();
                this.emitPdfPreview(src);
            }).catch((err) => {
                this.pdfImages.delete(key);
                console.warn('[LdProbaUpload] PDF-Vorschau', err);
                if (note) note.textContent = this.t('preview.pdfError');
            });
        }
    }

    /** Mensura bekommt nach dem Zeichnen das Bild der PDF-Seite nach (ldProba:preview mit imageUrl). */
    emitPdfPreview(src) {
        const done = this.entries.find((e) => e.status === 'done' && e.upload?.id);
        if (!done) return;
        const detail = previewDetail(done.upload, {
            storefrontUrl: this.options.storefrontUrl, productId: this.options.productId, lineItemId: this.options.target?.lineItemId || null,
        });
        if (detail) this.emitPreview({ ...detail, imageUrl: src, imageSource: 'pdf' });
    }

    renderList() {
        const ctx = this.ctx();
        const focusedAction = document.activeElement?.closest?.('[data-lp-item]') ? document.activeElement : null;
        const focusKey = focusedAction && ['data-lp-remove', 'data-lp-retry'].find((a) => focusedAction.hasAttribute(a));
        const focusId = focusKey && focusedAction.getAttribute(focusKey);
        // Mehrere Dateien (0.9): Teil a, b … und Seiten je Zeile; Aufteilung für die ganze Position darunter
        const parts = partsOf(this.entries);
        const partCtx = { ...ctx, partCount: parts.length, multiPart: parts.length > 1 };
        this.dom.list.innerHTML = this.entries.map((e) => {
            const itemCtx = { ...partCtx, part: parts.find((p) => p.id === e.id) || null };
            if (!this.compact) return renderItem(e, itemCtx);
            const shown = new Set([...(this.openShown.get(e.id) || []), ...openSections(e, itemCtx)]);
            this.openShown.set(e.id, shown);
            return renderCompactItem(e, { ...itemCtx, moveButtons: this.moveButtons(e, itemCtx) }, {
                openShown: shown, detailsOpen: this.detailsOpen.has(e.id), replacing: this.replacing.get(e.id) || null,
            });
        }).join('');
        this.dom.list.hidden = this.entries.length === 0;
        const partsHtml = parts.length > 1 ? renderPartsDistribution(this.partsDist, { ...ctx, compact: this.compact }) : '';
        if (this.dom.partsPages) {
            this.dom.partsPages.innerHTML = partsHtml;
            this.dom.partsPages.hidden = !partsHtml;
        }
        this.renderCompact();
        this.hydratePdfPreviews();
        // Eine Datei: die nächste Auswahl ersetzt sie; mehrere: die nächste kommt als weiterer Teil dazu
        const choose = this.maxFiles > 1 ? (parts.length ? 'chooseMore' : 'choose') : (this.entries.length ? 'chooseOther' : 'choose');
        this.dom.choose.textContent = this.t(choose);
        // Fokus nach dem Neuaufbau zurück auf denselben Knopf, sonst auf „Entfernen“ derselben Zeile
        if (focusId) {
            const again = this.dom.list.querySelector(`[${focusKey}="${CSS.escape(focusId)}"]`) || this.dom.list.querySelector(`[data-lp-remove="${CSS.escape(focusId)}"]`);
            again?.focus();
        }
    }

    /** Reihenfolge der Teile ändern (mehrere Dateien), in der kompakten Ansicht unter „Details“. */
    moveButtons(entry, { part, partCount }) {
        if (!part || !(partCount > 1)) return '';
        return [-1, 1].map((dir) => `<button type="button" class="btn btn-outline-secondary btn-sm" data-lp-move="${esc(entry.id)}" data-lp-move-dir="${dir}" aria-label="${esc(this.t(dir < 0 ? 'parts.upLabel' : 'parts.downLabel', { name: entry.name, part: part.label }))}"${(dir < 0 ? part.index === 0 : part.index === partCount - 1) ? ' disabled' : ''}><span aria-hidden="true">${dir < 0 ? '↑' : '↓'}</span></button>`).join(' ');
    }

    changed() {
        this.renderCompact();
        this.$emitter?.publish('ldProbaUpload/change', {
            entries: this.entries, uploadIds: uploadIds(this.entries), openApprovals: this.openApprovals(),
            delivery: this.delivery, deliveryMissing: deliveryMissing(this.delivery),
        });
        const done = this.entries.find((e) => e.status === 'done' && e.upload?.id);
        const preview = done ? previewDetail(done.upload, {
            storefrontUrl: this.options.storefrontUrl, productId: this.options.productId, lineItemId: this.options.target?.lineItemId || null,
        }) : null;
        const key = JSON.stringify(preview);
        if (key !== this.lastPreview) {
            // Für Mensura (Teilungsvorschau F17): Bild und Maße der aktuellen Datei, null = keine Datei mehr
            this.lastPreview = key;
            this.emitPreview(preview || {
                uploadId: null, productId: this.options.productId, lineItemId: this.options.target?.lineItemId || null,
            });
        }
        this.emitAnalysis();
        if (this.onLinkPage) {
            // Für die Link-Seite: „Neue Daten senden“ erst mit fertiger Datei und bestätigten Hinweisen
            const pages = this.pagesPayload();
            document.dispatchEvent(new CustomEvent(PROBA_LINK_ARTWORK, { detail: {
                // Ziel des Bausteins, damit mehrere Bausteine auf einer Seite (Kundenkonto) auseinanderzuhalten sind
                target: this.options.target,
                // Element des Bausteins: im Konto gibt es je Position zwei (eigener Upload und der in der Freigabe)
                sourceEl: this.el,
                uploadIds: uploadIds(this.entries), openApprovals: this.openApprovals(), uploading: !!this.active,
                acknowledgements: acknowledgements(this.entries),
                // Vertrag 0.4: attach nimmt Aufteilung und Antworten (ohne uploadId, es gilt die angehängte Datei)
                distribution: (pages.distribution || []).map((r) => ({ page: r.page, quantity: r.quantity })),
                answers: (pages.answers || []).map((a) => ({ key: a.key, answer: a.answer })),
                // Store-API 0.9: bei mehreren Dateien je Teil (uploadId + Seite des Teils)
                distributionRows: pages.distribution || [],
                answerRows: pages.answers || [],
                questionOpen: this.questionOpen(),
            } }));
        }
        if (this.inConfigurator) {
            // Für Mensura (z. B. Hinweis am „In den Warenkorb“): aktueller Stand der Datei im Konfigurator
            document.dispatchEvent(new CustomEvent(PROBA_CONFIGURATOR_ARTWORK, { detail: {
                productId: this.options.productId, uploadIds: uploadIds(this.entries),
                acknowledgements: acknowledgements(this.entries), openApprovals: this.openApprovals(),
            } }));
        }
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
