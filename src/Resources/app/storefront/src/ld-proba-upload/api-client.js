/**
 * Zugriff auf Proba (docs/contract/store-api.yaml). Im Shop über die Storefront-Routen `/ld-proba/…` (gleiche Bodies
 * und Antworten wie die Store-API, Sitzungskontext – docs/contract/README.md).
 *
 * `FakeClient` (fake-client.js) bedient dieselbe Schnittstelle aus den Beispielfällen in docs/contract/fixtures für
 * Testbetrieb und Tests. Er liegt in einem eigenen Modul und wird nur im Testbetrieb nachgeladen, damit er nicht in
 * jedem Baustein mitkommt.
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
 *   template({ target }) → Druckvorlage als PDF-Blob { blob, fileName } (Store-API 0.9.5)
 *   artworkLink(token) → Stand des Links aus der Fehlermeldung (artwork-link.schema.json)
 *   attachArtworkLink(token, { uploadId, acknowledgements }) → neuer Stand (state used)
 *   approval(token) → Korrekturabzug zur Druckfreigabe (approval.schema.json, Vertrag 0.5)
 *   decideApproval(token, { decision, versionId, … }) → neuer Stand (state approved/rejected)
 *   accountSummary(orderIds) / accountOrder(orderId) / attachAccount(orderLineItemId, body) → Kundenkonto (0.7)
 *   replyAccount(orderLineItemId, { text, currentVersionId }) → neuer Stand der Position (0.9.9, Antwort auf eine Rückfrage)
 *   accountApproval(orderLineItemId) / decideAccountApproval(orderLineItemId, body) → Freigabe im Konto (0.7)
 * Fehler: ProbaApiError (status, errors aus dem Vertrag), Abbruch: DOMException 'AbortError'.
 */

export class ProbaApiError extends Error {
    constructor(status, errors = []) {
        super(errors[0]?.detail || `HTTP ${status}`);
        this.name = 'ProbaApiError';
        this.status = status;
        this.errors = errors;
        this.code = errors[0]?.code || null;
    }
}

export const abortError = () => new DOMException('Abgebrochen', 'AbortError');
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

    quickCheck({ uploadIds, target, persist }, { signal } = {}) {
        return this.request('POST', '/ld-proba/quick-check', { uploadIds, target, ...(persist === false ? { persist } : {}) }, signal);
    }

    /** Druckvorlage (PDF) zur Konfiguration bzw. Position; Fehler wie bei den anderen Aufrufen (z. B. PROBA__TEMPLATE_NO_FORMAT). */
    async template({ target }) {
        const res = await this.fetch(`${this.baseUrl}/ld-proba/template`, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/pdf, application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json' },
            body: JSON.stringify({ target }),
        });
        if (!res.ok) {
            let json = null;
            try { json = await res.json(); } catch (e) { json = null; }
            throw new ProbaApiError(res.status, json?.errors || []);
        }
        const match = /filename="?([^";]+)"?/.exec(res.headers.get('Content-Disposition') || '');
        return { blob: await res.blob(), fileName: match ? match[1] : 'Druckvorlage.pdf' };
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

    replyAccount(orderLineItemId, payload) {
        return this.request('POST', `/ld-proba/account/line-item/${enc(orderLineItemId)}/reply`, payload);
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
