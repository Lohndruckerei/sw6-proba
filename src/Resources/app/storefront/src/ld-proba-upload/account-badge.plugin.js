/**
 * Shopware-Storefront-Plugin „LdProbaAccountBadge“: Hinweis an der Bestellung in der Bestellübersicht des Kontos
 * („Druckdaten fehlen“, „Freigabe offen“, „Rückfrage“; Vertrag 0.7). Alle Hinweise einer Seite holen ihren Stand mit
 * einer Anfrage GET /ld-proba/account/artwork?orderIds[]=… (gesammelt im selben Durchlauf).
 */
import { StorefrontClient } from './api-client.js';
import { renderBadge } from './account.js';
import { translator } from './render.js';

let batch = null; // { ids: Set, promise }

function collect(client, orderId) {
    if (!batch) {
        const ids = new Set();
        const promise = new Promise((resolve) => setTimeout(resolve, 0))
            .then(() => { batch = null; return client.accountSummary([...ids]); })
            .catch(() => ({ orders: [] }));
        batch = { ids, promise };
    }
    batch.ids.add(orderId);
    return batch.promise;
}

export default class LdProbaAccountBadgePlugin extends window.PluginBaseClass {
    static options = {
        storefrontUrl: '',
        orderId: '',
        texts: {},
        ordo: false,
        fake: false,
    };

    init() {
        this.t = translator(this.options.texts);
        this.ready = this.start().catch((e) => console.error('[LdProbaAccountBadge]', e));
    }

    async createClient() {
        if (!this.options.fake) return new StorefrontClient({ baseUrl: this.options.storefrontUrl });
        const { FakeClient } = await import('./fake-client.js');
        return new FakeClient({ fixtures: (await import('./fake-fixtures.js')).default });
    }

    async start() {
        const client = await this.createClient();
        const res = await collect(client, this.options.orderId);
        const summary = (res?.orders || []).find((o) => o.orderId === this.options.orderId);
        this.el.innerHTML = renderBadge(summary, { t: this.t, ordo: this.options.ordo });
        this.el.hidden = !this.el.innerHTML;
    }
}
