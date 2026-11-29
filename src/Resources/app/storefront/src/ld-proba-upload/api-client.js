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
 */

export class StorefrontClient {
    constructor({ baseUrl = '', fetchImpl = null } = {}) {
        this.baseUrl = String(baseUrl || '').replace(/\/$/, '');
        this.fetch = fetchImpl || ((...args) => globalThis.fetch(...args));
    }

    async request(method, path, body = undefined, signal = undefined) {
        const headers = { Accept: 'application/json' };
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        const res = await this.fetch(`${this.baseUrl}${path}`, {
            method, headers, signal, credentials: 'same-origin',
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        let json = null;
        try { json = await res.json(); } catch (e) { json = null; }
        return { status: res.status, ok: res.ok, json };
    }

    async options() {
        const r = await this.request('GET', '/ld-proba/options');
        if (!r.ok || !r.json) throw new Error(`options ${r.status}`);
        return r.json;
    }
}

export class FakeClient {
    /** fixtures: { options, uploads: { [name]: upload } } – Inhalte aus docs/contract/fixtures */
    constructor({ fixtures, delayMs = 0 } = {}) {
        this.fixtures = fixtures || {};
        this.delayMs = delayMs;
        this.isFake = true;
    }

    wait() {
        return this.delayMs > 0 ? new Promise((r) => setTimeout(r, this.delayMs)) : Promise.resolve();
    }

    async options() {
        await this.wait();
        if (!this.fixtures.options) throw new Error('options fixture missing');
        return structuredClone(this.fixtures.options);
    }
}
