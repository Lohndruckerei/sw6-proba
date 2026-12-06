/**
 * Zugriff auf Proba (docs/contract/store-api.yaml). Im Shop über die Storefront-Routen `/ld-proba/…` (gleiche Bodies
 * und Antworten wie die Store-API, Sitzungskontext – docs/contract/README.md).
 *
 * `FakeClient` bedient dieselbe Schnittstelle aus den Beispielfällen in docs/contract/fixtures, solange das Backend
 * fehlt. Die Fixtures werden hineingereicht (im Shop aus fake-fixtures.js, in den Tests per fs), damit dieses Modul
 * ohne Bundler läuft.
 *
 * Methoden beider Clients:
 *   options() → Einstellungen (options.schema.json)
 *   uploadStart({ fileName, size, mimeType }) → { uploadId, chunkSize, chunks }
 *   uploadChunk(uploadId, index, blob, { signal, onProgress(bytesSent) }) → { received, missing }
 *   uploadComplete(uploadId, target, { signal }) → Upload mit Schnellprüfung (upload.schema.json)
 *   uploadDelete(uploadId) → void
 *   updateLineItemArtwork(lineItemId, payload) → Stand der Position (cart-artwork.schema.json#/$defs/item)
 *   cartArtwork() → Druckdaten-Stand aller Warenkorbpositionen (cart-artwork.schema.json)
 *   quickCheck({ uploadIds, target }) → Schnellprüfung gegen neue Sollwerte (quick-check.schema.json)
 *   artworkLink(token) → Stand des Links aus der Fehlermeldung (artwork-link.schema.json)
 *   attachArtworkLink(token, { uploadId, acknowledgements }) → neuer Stand (state used)
 *   approval(token) → Korrekturabzug zur Druckfreigabe (approval.schema.json, Vertrag 0.5)
 *   decideApproval(token, { decision, versionId, … }) → neuer Stand (state approved/rejected)
 *   accountSummary(orderIds) / accountOrder(orderId) / attachAccount(orderLineItemId, body) → Kundenkonto (0.7)
 *   accountApproval(orderLineItemId) / decideAccountApproval(orderLineItemId, body) → Freigabe im Konto (0.7)
 * Fehler: ProbaApiError (status, errors aus dem Vertrag), Abbruch: DOMException 'AbortError'.
 */
import { extensionOf, validateFile } from './validate.js';

export class ProbaApiError extends Error {
    constructor(status, errors = []) {
        super(errors[0]?.detail || `HTTP ${status}`);
        this.name = 'ProbaApiError';
        this.status = status;
        this.errors = errors;
        this.code = errors[0]?.code || null;
    }
}

const abortError = () => new DOMException('Abgebrochen', 'AbortError');
const enc = encodeURIComponent;

export class StorefrontClient {
    constructor({ baseUrl = '', fetchImpl = null, xhrFactory = null } = {}) {
        this.baseUrl = String(baseUrl || '').replace(/\/$/, '');
        this.fetch = fetchImpl || ((...args) => globalThis.fetch(...args));
        this.xhrFactory = xhrFactory || (() => new XMLHttpRequest());
    }

    async request(method, path, body = undefined, signal = undefined) {
        // Die Storefront-Routen sind nur per XHR erreichbar (Route-Default XmlHttpRequest: true)
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        const res = await this.fetch(`${this.baseUrl}${path}`, {
            method, headers, signal, credentials: 'same-origin',
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        let json = null;
        try { json = await res.json(); } catch (e) { json = null; }
        if (!res.ok) throw new ProbaApiError(res.status, json?.errors || []);
        return json;
    }

    options() {
        return this.request('GET', '/ld-proba/options');
    }

    uploadStart({ fileName, size, mimeType }, { signal } = {}) {
        return this.request('POST', '/ld-proba/upload', { fileName, size, mimeType: mimeType || undefined }, signal);
    }

    /** Teilstück per XHR, weil fetch keinen Upload-Fortschritt meldet. */
    uploadChunk(uploadId, index, blob, { signal, onProgress } = {}) {
        return new Promise((resolve, reject) => {
            if (signal?.aborted) { reject(abortError()); return; }
            const xhr = this.xhrFactory();
            const onAbort = () => xhr.abort();
            xhr.open('PUT', `${this.baseUrl}/ld-proba/upload/${enc(uploadId)}/chunk/${index}`);
            xhr.setRequestHeader('Content-Type', 'application/octet-stream');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.withCredentials = true;
            if (onProgress) xhr.upload.onprogress = (e) => onProgress(e.loaded);
            xhr.onload = () => {
                signal?.removeEventListener('abort', onAbort);
                let json = null;
                try { json = JSON.parse(xhr.responseText); } catch (e) { json = null; }
                if (xhr.status >= 200 && xhr.status < 300) resolve(json);
                else reject(new ProbaApiError(xhr.status, json?.errors || []));
            };
            xhr.onerror = () => { signal?.removeEventListener('abort', onAbort); reject(new ProbaApiError(0)); };
            xhr.onabort = () => { signal?.removeEventListener('abort', onAbort); reject(abortError()); };
            signal?.addEventListener('abort', onAbort, { once: true });
            xhr.send(blob);
        });
    }

    uploadComplete(uploadId, target = {}, { signal } = {}) {
        return this.request('POST', `/ld-proba/upload/${enc(uploadId)}/complete`, target, signal);
    }

    async uploadDelete(uploadId) {
        await this.request('DELETE', `/ld-proba/upload/${enc(uploadId)}`);
    }

    /** Payload `ldProba` der Warenkorbposition setzen (line-item-artwork.schema.json); fehlende Felder bleiben. */
    updateLineItemArtwork(lineItemId, payload) {
        return this.request('PATCH', `/ld-proba/cart/line-item/${enc(lineItemId)}/artwork`, payload);
    }

    cartArtwork() {
        return this.request('GET', '/ld-proba/cart/artwork');
    }

    quickCheck({ uploadIds, target }, { signal } = {}) {
        return this.request('POST', '/ld-proba/quick-check', { uploadIds, target }, signal);
    }

    artworkLink(token) {
        return this.request('GET', `/ld-proba/artwork-link/${enc(token)}`);
    }

    attachArtworkLink(token, payload) {
        return this.request('POST', `/ld-proba/artwork-link/${enc(token)}/attach`, payload);
    }

    approval(token) {
        return this.request('GET', `/ld-proba/approval/${enc(token)}`);
    }

    decideApproval(token, payload) {
        return this.request('POST', `/ld-proba/approval/${enc(token)}/decide`, payload);
    }

    /** Kundenkonto (Vertrag 0.7): Kurzstand je Bestellung */
    accountSummary(orderIds) {
        const q = (orderIds || []).map((id) => `orderIds[]=${enc(id)}`).join('&');
        return this.request('GET', `/ld-proba/account/artwork?${q}`);
    }

    accountOrder(orderId) {
        return this.request('GET', `/ld-proba/account/order/${enc(orderId)}/artwork`);
    }

    attachAccount(orderLineItemId, payload) {
        return this.request('POST', `/ld-proba/account/line-item/${enc(orderLineItemId)}/attach`, payload);
    }

    accountApproval(orderLineItemId) {
        return this.request('GET', `/ld-proba/account/line-item/${enc(orderLineItemId)}/approval`);
    }

    decideAccountApproval(orderLineItemId, payload) {
        return this.request('POST', `/ld-proba/account/line-item/${enc(orderLineItemId)}/approval/decide`, payload);
    }
}

/** Token im Testbetrieb → Beispielfall der Druckfreigabe (fixtures/approval); sonst „offen“. */
export const FAKE_APPROVALS = {
    hinweis: 'offenMitHinweis', freigegeben: 'freigegeben', abgelehnt: 'abgelehntMitNeuenDaten',
    abgelaufen: 'abgelaufen', ueberholt: 'ueberholt',
};

/**
 * Beispielfall für den Testbetrieb nach Dateiname bzw. Endung, damit sich jeder Fall im Shop ausprobieren lässt
 * (z. B. „schild-rgb.pdf“ → Beschnitt fehlt + RGB). Schlüssel = Name in fixtures.uploads.
 * „Übernahme offener Daten“ hängt nur an der Daten-Option der Position, nie am Format: dann gibt es für jede Datei
 * keine automatische Prüfung (Beispielfall zipTakeover). Eine ZIP ohne diese Option ist eine normale Datei.
 */
export const FAKE_CASES = [
    { match: /bohr/i, fixture: 'bohrungen' },
    { match: /ohne-?kontur/i, fixture: 'freiformOhneKontur' },
    { match: /kontur|freiform/i, fixture: 'konturUnklar' },
    { match: /rgb|ohne-?beschnitt/i, fixture: 'ohneBeschnittRgb' },
    { match: /seiten|motive/i, fixture: 'dreiSeiten' },
    { match: /4-?4|rueckseite|rückseite|flyer/i, fixture: 'beidseitigEineSeite' },
];

export function fakeFixtureFor(fileName, { takeover = false } = {}) {
    const ext = extensionOf(fileName);
    if (takeover) return 'zipTakeover';
    if (['jpg', 'jpeg', 'png', 'tif', 'tiff', 'psd'].includes(ext)) return 'jpgAufloesung';
    if (['eps', 'ai'].includes(ext)) return 'epsOhneVorschau';
    return FAKE_CASES.find((c) => c.match.test(fileName))?.fixture || 'pdfOk';
}

/**
 * Spielt den Vertrag nach: prüft Größe und Format wie das Backend (413/415), zählt Teilstücke (422, wenn welche
 * fehlen) und liefert beim Abschluss den passenden Beispielfall mit Name und Größe der Datei.
 * Der Inhalt der Teilstücke wird nicht gelesen. Mit `storage` (z. B. sessionStorage) überlebt der Stand ein
 * Neuladen der Seite – so lässt sich das Wiederaufnehmen im Testbetrieb ausprobieren.
 */
export class FakeClient {
    /** fixtures: { options, uploads: { pdfOk, zipTakeover } } – Inhalte aus docs/contract/fixtures */
    constructor({ fixtures, delayMs = 0, chunkDelayMs = 0, dataOption = null, storage = null } = {}) {
        this.fixtures = fixtures || {};
        this.delayMs = delayMs;
        this.chunkDelayMs = chunkDelayMs;
        this.dataOption = dataOption;
        this.isFake = true;
        this.storage = storage;
        this.uploads = new Map();
        this.load();
    }

    static STORAGE_KEY = 'ldProbaFakeUploads';

    load() {
        try {
            const raw = this.storage?.getItem(FakeClient.STORAGE_KEY);
            for (const [id, u] of Object.entries(raw ? JSON.parse(raw) : {})) this.uploads.set(id, { ...u, received: new Set(u.received) });
        } catch (e) { /* Speicher nicht verfügbar: nur im Arbeitsspeicher */ }
    }

    save() {
        try {
            const obj = {};
            for (const [id, u] of this.uploads) obj[id] = { ...u, received: [...u.received] };
            this.storage?.setItem(FakeClient.STORAGE_KEY, JSON.stringify(obj));
        } catch (e) { /* egal */ }
    }

    newId() {
        const hex = () => Math.floor(Math.random() * 0x10000).toString(16).padStart(4, '0');
        return Array.from({ length: 8 }, hex).join('');
    }

    wait(ms, signal) {
        return new Promise((resolve, reject) => {
            if (signal?.aborted) { reject(abortError()); return; }
            if (!(ms > 0)) { resolve(); return; }
            const timer = setTimeout(() => { signal?.removeEventListener('abort', onAbort); resolve(); }, ms);
            const onAbort = () => { clearTimeout(timer); reject(abortError()); };
            signal?.addEventListener('abort', onAbort, { once: true });
        });
    }

    async options() {
        await this.wait(this.delayMs);
        if (!this.fixtures.options) throw new Error('options fixture missing');
        return structuredClone(this.fixtures.options);
    }

    async uploadStart({ fileName, size }, { signal } = {}) {
        await this.wait(this.delayMs, signal);
        const options = this.fixtures.options;
        const v = validateFile({ name: fileName, size }, options, { dataOption: this.dataOption });
        if (!v.ok && v.code === 'tooLarge') throw new ProbaApiError(413, [{ code: 'PROBA__FILE_TOO_LARGE', detail: 'Datei zu groß' }]);
        if (!v.ok && v.code === 'format') throw new ProbaApiError(415, [{ code: 'PROBA__FORMAT_NOT_ALLOWED', detail: 'Format nicht erlaubt' }]);
        const chunkSize = options.chunkSize;
        const chunks = Math.max(1, Math.ceil(size / chunkSize));
        const uploadId = this.newId();
        this.uploads.set(uploadId, { fileName, size, chunks, received: new Set(), takeover: this.dataOption === 'takeover' });
        this.save();
        return { uploadId, chunkSize, chunks };
    }

    async uploadChunk(uploadId, index, blob, { signal, onProgress } = {}) {
        const u = this.uploads.get(uploadId);
        if (!u) throw new ProbaApiError(404);
        if (index < 0 || index >= u.chunks) throw new ProbaApiError(422, [{ code: 'PROBA__CHUNK_INDEX', detail: 'Teilstück unbekannt' }]);
        // Fortschritt in zwei Schritten, damit die Anzeige wie beim echten Upload wandert
        await this.wait(this.chunkDelayMs / 2, signal);
        onProgress?.(Math.floor(blob.size / 2));
        await this.wait(this.chunkDelayMs / 2, signal);
        onProgress?.(blob.size);
        u.received.add(index);
        this.save();
        const missing = [];
        for (let i = 0; i < u.chunks; i++) if (!u.received.has(i)) missing.push(i);
        return { received: u.received.size, missing };
    }

    async uploadComplete(uploadId, target = {}, { signal } = {}) {
        await this.wait(this.delayMs, signal);
        const u = this.uploads.get(uploadId);
        if (!u) throw new ProbaApiError(404);
        if (u.received.size !== u.chunks) {
            const missing = [];
            for (let i = 0; i < u.chunks; i++) if (!u.received.has(i)) missing.push(i);
            throw new ProbaApiError(422, [{ code: 'PROBA__CHUNKS_MISSING', detail: 'Teilstücke fehlen', meta: { missing } }]);
        }
        const name = fakeFixtureFor(u.fileName, { takeover: u.takeover });
        const base = this.fixtures.uploads[name] || this.fixtures.uploads.pdfOk;
        const upload = { ...structuredClone(base), id: uploadId, fileName: u.fileName, size: u.size };
        if (name === 'zipTakeover') {
            // Beispielfall ist eine ZIP; im Testbetrieb das Format der gewählten Datei nennen
            const ext = extensionOf(u.fileName).toUpperCase();
            for (const r of upload.quickCheck.results) r.message = r.message.replace('(ZIP)', `(${ext})`);
        }
        // Verweise im Beispielfall auf die neue Upload-ID umstellen
        if (upload.preview?.fileUrl) upload.preview.fileUrl = `/ld-proba/upload/${uploadId}/file`;
        for (const s of upload.pages?.suggestion || []) s.uploadId = uploadId;
        return upload;
    }

    async uploadDelete(uploadId) {
        await this.wait(this.delayMs);
        this.uploads.delete(uploadId);
        this.save();
    }

    /** Merkt sich den Payload je Position (mit `storage` auch über Neuladen) und gibt den Stand wie das Backend zurück. */
    async updateLineItemArtwork(lineItemId, payload) {
        await this.wait(this.delayMs);
        if (payload.distribution?.length) {
            // wie das Backend: Summe je Position = Stückzahl (hier aus dem Beispielfall der Datei)
            this.load();
            const sum = payload.distribution.reduce((n, r) => n + r.quantity, 0);
            const quantity = this.fakeUpload(payload.distribution[0].uploadId)?.pages?.quantity;
            if (quantity && sum !== quantity) {
                throw new ProbaApiError(422, [{ code: 'PROBA__DISTRIBUTION_SUM', detail: `Die Aufteilung ergibt ${sum} Stück, bestellt sind ${quantity}.`, meta: { sum, quantity } }]);
            }
        }
        const items = this.loadLineItems();
        const next = { ...(items[lineItemId] || {}), ...payload };
        items[lineItemId] = next;
        this.saveLineItems(items);
        return this.cartItem(lineItemId, next);
    }

    /**
     * Schnellprüfung gegen neue Sollwerte. Testbetrieb: Weicht das Format der Konfiguration vom Beispielfall
     * (1000 × 700 mm) ab, kommt der Beispielfall „Format geändert“, sonst die Ergebnisse der Datei.
     * Mit `target.holes` (0.8.3, festes Bohrbild) kommt `hole.count_mismatch`, wenn ein Motiv der Datei abweicht.
     */
    async quickCheck({ uploadIds, target }) {
        await this.wait(this.delayMs);
        this.load();
        const format = target?.configuration?.format;
        const changed = format && (Number(format.width) !== 1000 || Number(format.height) !== 700);
        const uploads = (uploadIds || []).map((id) => {
            const u = this.fakeUpload(id);
            if (!u) throw new ProbaApiError(404);
            const alt = this.fixtures.quickCheck?.formatGeaendert?.uploads?.[0];
            const results = structuredClone(changed && alt ? alt.results : u.quickCheck.results);
            let status = changed && alt ? alt.status : u.quickCheck.status;
            const mismatch = fakeHoleMismatch(u, target?.holes);
            if (mismatch) {
                results.push(mismatch);
                if (status === 'ok') status = 'warning';
            }
            return { uploadId: id, status, results };
        });
        const order = ['error', 'warning', 'not_checked', 'skipped', 'ok'];
        const status = uploads.map((u) => u.status).sort((a, b) => order.indexOf(a) - order.indexOf(b))[0] || 'ok';
        return { status, uploads };
    }

    /**
     * Link aus der Fehlermeldung: Beispielfall „offen“; Token „abgelaufen“/„benutzt“ spielen die anderen Zustände,
     * Token „tausch“ liefert den Beispielfall „Datentausch“ (Position schon übergeben, Vertrag 0.6).
     */
    async artworkLink(token) {
        await this.wait(this.delayMs);
        const base = token === 'tausch' ? this.fixtures.link?.datentausch : this.fixtures.link?.fehlermeldungOffen;
        if (!base || token === 'unbekannt') throw new ProbaApiError(404, [{ code: 'PROBA__LINK_INVALID', detail: 'Unbekannter Link' }]);
        const link = structuredClone(base);
        if (token === 'abgelaufen') Object.assign(link, { state: 'expired', canUpload: false });
        if (token === 'benutzt' || this.usedLinks?.has(token)) Object.assign(link, { state: 'used', canUpload: false });
        return link;
    }

    async attachArtworkLink(token, { uploadId, acknowledgements = [], distribution = [], answers = [] }) {
        await this.wait(this.delayMs);
        this.load();
        const link = await this.artworkLink(token);
        if (link.state !== 'open') throw new ProbaApiError(410, [{ code: link.state === 'used' ? 'PROBA__LINK_USED' : 'PROBA__LINK_EXPIRED', detail: 'Link nicht mehr gültig' }]);
        const upload = this.fakeUpload(uploadId);
        if (!upload) throw new ProbaApiError(404);
        const open = upload.quickCheck.results.filter((r) => r.customerApproval && !acknowledgements.some((a) => a.key === r.key));
        if (open.length) throw new ProbaApiError(422, [{ code: 'PROBA__APPROVAL_MISSING', detail: 'Bitte bestätigen Sie die Hinweise zu Ihrer Datei.' }]);
        // Vertrag 0.4: offene Frage zur Rückseite, Summe der Aufteilung
        const q = upload.pages?.question;
        if (q && !(answers || []).some((a) => a.key === q.key)) {
            throw new ProbaApiError(422, [{ code: 'PROBA__ANSWER_MISSING', detail: 'Bitte beantworten Sie die Frage zu Ihrer Datei.' }]);
        }
        if ((distribution || []).length) {
            const sum = distribution.reduce((n, r) => n + r.quantity, 0);
            if (sum !== link.target?.quantity) {
                throw new ProbaApiError(422, [{ code: 'PROBA__DISTRIBUTION_SUM', detail: `Die Aufteilung ergibt ${sum} Stück, bestellt sind ${link.target?.quantity}.` }]);
            }
        }
        this.usedLinks = this.usedLinks || new Set();
        this.usedLinks.add(token);
        return { ...link, state: 'used', canUpload: false, uploads: [upload] };
    }

    /**
     * Druckfreigabe (Vertrag 0.5): Token wählt den Beispielfall (FAKE_APPROVALS), „unbekannt“ → 404.
     * Entschiedene Links merkt sich der Client im Arbeitsspeicher.
     */
    async approval(token) {
        await this.wait(this.delayMs);
        const all = this.fixtures.approval || {};
        if (!all.offen || token === 'unbekannt') throw new ProbaApiError(404, [{ code: 'PROBA__APPROVAL_INVALID', detail: 'Unbekannter Link' }]);
        this.decided = this.decided || new Map();
        if (this.decided.has(token)) return structuredClone(this.decided.get(token));
        return structuredClone(all[FAKE_APPROVALS[token]] || all.offen);
    }

    async decideApproval(token, body = {}) {
        await this.wait(this.delayMs);
        this.load();
        const a = await this.approval(token);
        if (a.state === 'expired') throw new ProbaApiError(410, [{ code: 'PROBA__APPROVAL_EXPIRED', detail: 'Link abgelaufen' }]);
        if (a.state !== 'open') {
            const code = a.state === 'superseded' ? 'PROBA__APPROVAL_SUPERSEDED' : 'PROBA__APPROVAL_DECIDED';
            throw new ProbaApiError(a.state === 'superseded' ? 409 : 410, [{ code, detail: 'Schon entschieden oder überholt', meta: { approval: a } }]);
        }
        if (body.versionId !== a.proof.versionId) throw new ProbaApiError(409, [{ code: 'PROBA__APPROVAL_SUPERSEDED', detail: 'Es gibt einen neueren Korrekturabzug.', meta: { approval: a } }]);
        const name = body.name || null;
        const decidedAt = new Date().toISOString();
        let next;
        if (body.decision === 'approve') {
            if (body.approvalTextHash !== a.approvalText.hash) throw new ProbaApiError(409, [{ code: 'PROBA__APPROVAL_TEXT_CHANGED', detail: 'Der Wortlaut der Freigabe hat sich geändert.', meta: { approval: a } }]);
            const open = (a.acknowledgements || []).filter((x) => !(body.acknowledgements || []).some((k) => k.key === x.key));
            if (open.length) throw new ProbaApiError(422, [{ code: 'PROBA__APPROVAL_MISSING', detail: 'Bitte bestätigen Sie die Hinweise.' }]);
            next = { ...a, state: 'approved', decision: { result: 'approved', decidedAt, name, comment: null, newVersion: false } };
        } else if (body.decision === 'reject') {
            if (body.uploadId) {
                if (!a.canUpload) throw new ProbaApiError(422, [{ code: 'PROBA__UPLOAD_NOT_ALLOWED', detail: 'Neue Daten sind hier nicht möglich.' }]);
                const upload = this.fakeUpload(body.uploadId);
                if (!upload) throw new ProbaApiError(404, [{ code: 'PROBA__APPROVAL_INVALID', detail: 'Upload unbekannt' }]);
                const openAcks = upload.quickCheck.results.filter((r) => r.customerApproval && !(body.acknowledgements || []).some((k) => k.key === r.key));
                if (openAcks.length) throw new ProbaApiError(422, [{ code: 'PROBA__APPROVAL_MISSING', detail: 'Bitte bestätigen Sie die Hinweise zu Ihrer Datei.' }]);
                const q = upload.pages?.question;
                if (q && !(body.answers || []).some((x) => x.key === q.key)) throw new ProbaApiError(422, [{ code: 'PROBA__ANSWER_MISSING', detail: 'Bitte beantworten Sie die Frage zu Ihrer Datei.' }]);
            } else if (!String(body.comment || '').trim()) {
                throw new ProbaApiError(422, [{ code: 'PROBA__COMMENT_REQUIRED', detail: 'Bitte beschreiben Sie, was wir ändern sollen.' }]);
            }
            next = { ...a, state: 'rejected', decision: { result: 'rejected', decidedAt, name, comment: body.comment || null, newVersion: !!body.uploadId } };
        } else {
            throw new ProbaApiError(422, [{ code: 'PROBA__DECISION_INVALID', detail: 'Entscheidung fehlt.' }]);
        }
        Object.assign(next, { canDecide: false, canUpload: false });
        this.decided.set(token, next);
        return structuredClone(next);
    }

    /**
     * Kundenkonto (Vertrag 0.7): jede Bestellung liefert den Beispielfall „gemischt“ (mit der gefragten orderId);
     * attach und Freigabe ändern den Stand der Position im Arbeitsspeicher wie das Backend.
     */
    async accountSummary(orderIds = []) {
        await this.wait(this.delayMs);
        const orders = this.fixtures.account?.uebersicht?.orders || [];
        return { orders: structuredClone(orders.filter((o) => orderIds.includes(o.orderId))) };
    }

    async accountOrder(orderId) {
        await this.wait(this.delayMs);
        const base = this.fixtures.account?.bestellungGemischt;
        if (!base || orderId === 'unbekannt') throw new ProbaApiError(404, [{ code: 'PROBA__ORDER_NOT_FOUND', detail: 'Bestellung nicht gefunden' }]);
        this.accountItems = this.accountItems || new Map();
        const order = structuredClone(base);
        order.orderId = orderId;
        order.items = order.items.map((i) => structuredClone(this.accountItems.get(i.orderLineItemId) || i));
        return order;
    }

    accountItem(orderLineItemId) {
        const base = this.fixtures.account?.bestellungGemischt?.items?.find((i) => i.orderLineItemId === orderLineItemId);
        return structuredClone(this.accountItems?.get(orderLineItemId) || base || null);
    }

    async attachAccount(orderLineItemId, { uploadId, currentVersionId = null, acknowledgements = [], answers = [] } = {}) {
        await this.wait(this.delayMs);
        this.load();
        this.accountItems = this.accountItems || new Map();
        const item = this.accountItem(orderLineItemId);
        if (!item) throw new ProbaApiError(404, [{ code: 'PROBA__LINE_ITEM_NOT_FOUND', detail: 'Position nicht gefunden' }]);
        if (!item.canUpload) throw new ProbaApiError(409, [{ code: 'PROBA__UPLOAD_NOT_ALLOWED', detail: 'Gerade nicht möglich', meta: { uploadBlockedReason: item.uploadBlockedReason, item } }]);
        if ((item.currentFile?.versionId ?? null) !== currentVersionId) throw new ProbaApiError(409, [{ code: 'PROBA__VERSION_OUTDATED', detail: 'Es gibt eine neuere Version', meta: { item } }]);
        const upload = this.fakeUpload(uploadId);
        if (!upload) throw new ProbaApiError(404, [{ code: 'PROBA__ORDER_NOT_FOUND', detail: 'Upload unbekannt' }]);
        const open = upload.quickCheck.results.filter((r) => r.customerApproval && !acknowledgements.some((a) => a.key === r.key));
        if (open.length) throw new ProbaApiError(422, [{ code: 'PROBA__APPROVAL_MISSING', detail: 'Bitte bestätigen Sie die Hinweise zu Ihrer Datei.' }]);
        const q = upload.pages?.question;
        if (q && !answers.some((a) => a.key === q.key)) throw new ProbaApiError(422, [{ code: 'PROBA__ANSWER_MISSING', detail: 'Bitte beantworten Sie die Frage zu Ihrer Datei.' }]);
        const now = new Date().toISOString();
        if (item.exchange) {
            Object.assign(item, { status: 'exchange_requested', nextAction: null, exchangeRequest: { status: 'open', requestedAt: now, decidedAt: null, fileName: upload.fileName, text: null } });
        } else {
            Object.assign(item, {
                status: 'manual_review', nextAction: null, message: null, deliveryNote: null,
                currentFile: { versionId: this.newId(), versionNumber: (item.currentFile?.versionNumber || 0) + 1, fileName: upload.fileName, uploadedAt: now, source: 'customer', fileUrl: `/ld-proba/account/line-item/${orderLineItemId}/file`, pageCount: upload.pageCount || 1 },
            });
        }
        this.accountItems.set(orderLineItemId, item);
        return structuredClone(item);
    }

    async accountApproval(orderLineItemId) {
        await this.wait(this.delayMs);
        const item = this.accountItem(orderLineItemId);
        if (!item) throw new ProbaApiError(404, [{ code: 'PROBA__LINE_ITEM_NOT_FOUND', detail: 'Position nicht gefunden' }]);
        const a = await this.approval(`account:${orderLineItemId}`);
        if (item.status !== 'awaiting_approval' && a.state === 'open') throw new ProbaApiError(404, [{ code: 'PROBA__APPROVAL_NOT_OPEN', detail: 'Keine Freigabe offen' }]);
        a.proof.preview.fileUrl = `/ld-proba/account/line-item/${orderLineItemId}/approval/file`;
        return a;
    }

    async decideAccountApproval(orderLineItemId, body) {
        const item = this.accountItem(orderLineItemId);
        if (!item) throw new ProbaApiError(404, [{ code: 'PROBA__LINE_ITEM_NOT_FOUND', detail: 'Position nicht gefunden' }]);
        const res = await this.decideApproval(`account:${orderLineItemId}`, body);
        Object.assign(item, res.state === 'approved'
            ? { status: 'approved', nextAction: null, canUpload: true, uploadBlockedReason: null }
            : { status: 'manual_review', nextAction: null, canUpload: true, uploadBlockedReason: null });
        this.accountItems = this.accountItems || new Map();
        this.accountItems.set(orderLineItemId, item);
        return res;
    }

    async cartArtwork() {
        await this.wait(this.delayMs);
        // Andere Bausteine der Seite haben eigene Fake-Clients: gemeinsamen Speicher neu lesen
        this.load();
        const items = Object.entries(this.loadLineItems()).map(([id, a]) => this.cartItem(id, a));
        const blocks = (i) => i.state === 'choice_missing' || i.state === 'approval_missing'
            || (i.reminder && i.uploads.some((u) => u.pages?.question || u.cutContour?.status === 'choose'));
        return { canOrder: !items.some(blocks), items };
    }

    /**
     * Stand einer Position wie /cart/artwork (vereinfacht): Lieferweg, Liefertermin-Hinweis, Uploads aus den
     * Beispielfällen, offene Kundenfreigaben (approval_missing) und Fragen zu den Seiten (reminder).
     */
    cartItem(lineItemId, artwork) {
        const delivery = artwork.delivery || null;
        const later = delivery === 'later' || delivery === 'external';
        const uploads = delivery === 'upload' ? (artwork.uploadIds || []).map((id) => this.fakeUpload(id)).filter(Boolean) : [];
        const acks = artwork.acknowledgements || [];
        const openApprovals = uploads.flatMap((u) => u.quickCheck.results.filter((r) => r.customerApproval && !acks.some((a) => a.uploadId === u.id && a.key === r.key))
            .map((r) => ({ uploadId: u.id, key: r.key, message: r.message })));
        const question = uploads.find((u) => u.pages?.question && !(artwork.answers || []).some((a) => a.uploadId === u.id));
        const contour = uploads.some((u) => u.cutContour?.status === 'choose') && !artwork.cutContourColor;
        const worst = uploads.map((u) => u.quickCheck.status).includes('error') ? 'upload_error' : uploads.some((u) => u.quickCheck.status === 'warning') ? 'upload_warning' : 'upload_ok';
        let state = 'choice_missing';
        if (delivery === 'later') state = 'later';
        else if (delivery === 'external') state = 'external';
        else if (delivery === 'upload') state = openApprovals.length ? 'approval_missing' : worst;
        let reminder = null;
        if (openApprovals.length) reminder = 'Bitte bestätigen Sie die Hinweise zu Ihrer Datei oder laden Sie eine bessere Datei hoch.';
        else if (question) reminder = `Bitte beantworten Sie die Frage zu Ihrer Datei: ${question.pages.question.text}`;
        else if (contour) reminder = 'Bitte wählen Sie, welche Volltonfarbe Ihre Schneidlinie ist.';
        return {
            lineItemId, requiresArtwork: true, artwork: structuredClone(artwork), state, uploads, openApprovals, reminder,
            deliveryNote: later ? 'Der Liefertermin gilt ab Eingang der Druckdaten.' : null,
        };
    }

    /** Upload mit Schnellprüfung aus dem gemerkten Stand (Beispielfall nach Dateiname). */
    fakeUpload(uploadId) {
        const u = this.uploads.get(uploadId);
        if (!u) return null;
        const base = this.fixtures.uploads?.[fakeFixtureFor(u.fileName, { takeover: u.takeover })] || this.fixtures.uploads?.pdfOk;
        return base ? { ...structuredClone(base), id: uploadId, fileName: u.fileName, size: u.size } : null;
    }

    static LINE_ITEMS_KEY = 'ldProbaFakeLineItems';

    loadLineItems() {
        try {
            if (this.storage) return JSON.parse(this.storage.getItem(FakeClient.LINE_ITEMS_KEY) || '{}');
        } catch (e) { /* kaputt oder gesperrt */ }
        this.memoryLineItems = this.memoryLineItems || {};
        return this.memoryLineItems;
    }

    saveLineItems(items) {
        try {
            if (this.storage) { this.storage.setItem(FakeClient.LINE_ITEMS_KEY, JSON.stringify(items)); return; }
        } catch (e) { /* egal */ }
        this.memoryLineItems = items;
    }
}

/**
 * Testbetrieb (Vertrag 0.8.3): `hole.count_mismatch` wie im Backend (ContourCheck), vereinfacht – festes Bohrbild
 * (countSource fixed/manual) mit perPiece, gezählte Bohrungen je Motiv aus contours.hole.pages; sonst null.
 */
export function fakeHoleMismatch(upload, holes) {
    const expected = Number(holes?.perPiece);
    if (!holes || !['fixed', 'manual'].includes(holes.countSource) || !Number.isFinite(expected)) return null;
    const off = (upload?.contours?.hole?.pages || []).filter((p) => p.count !== null && p.count !== expected);
    if (!off.length) return null;
    const motifs = off.map((p) => p.motif ?? p.page).join(', ');
    return {
        key: 'hole.count_mismatch', status: 'warning', customerApproval: false,
        message: `Bohrungen weichen ab: Motiv ${motifs} hat ${off.map((p) => p.count).join(', ')}, bestellt sind ${expected} je Stück.`,
        fix: 'Es gilt die Zahl aus der Datei, sonst Datei oder Bohrbild anpassen.', value: off[0].count, expected,
    };
}
