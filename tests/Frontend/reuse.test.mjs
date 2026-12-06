// Nachbestellung „Dieselben Druckdaten“ (Store-API 0.8.4): Hinweis statt Pflichtfrage, Bestellsperre, Fallback.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFixture, loadSnippets, readSource, SRC } from './helpers.mjs';

const R = await import(join(SRC, 'reuse.js'));
const D = await import(join(SRC, 'render-delivery.js'));
const G = await import(join(SRC, 'order-guard.js'));
const { translator } = await import(join(SRC, 'render.js'));
const t = translator(flatten(loadSnippets('de-DE').ldProba.upload));
const tEn = translator(flatten(loadSnippets('en-GB').ldProba.upload));

const LINE = 'a'.repeat(32);
const reuseItem = (over = {}) => ({
    lineItemId: LINE, label: 'Visitenkarten 85 × 55 mm, 500 Stück', requiresArtwork: true,
    artwork: { delivery: null, uploadIds: [] }, state: 'reuse', uploads: [], reminder: null, openApprovals: [],
    reuse: { sourceOrderNumber: '10250', sourceLineItemId: 'b'.repeat(32), fileName: 'visitenkarte_final.pdf', versionNumber: 2 },
    ...over,
});

test('reuseOf: nur bei state reuse mit reuse-Angaben', () => {
    assert.deepEqual(R.reuseOf(reuseItem()), { sourceOrderNumber: '10250', fileName: 'visitenkarte_final.pdf', versionNumber: 2 });
    assert.equal(R.reuseOf(reuseItem({ reuse: null })), null);
    assert.equal(R.reuseOf(reuseItem({ state: 'choice_missing' })), null);
    assert.equal(R.reuseOf({ ...reuseItem(), state: 'upload_ok' }), null);
    assert.equal(R.reuseOf(null), null);
});

test('Hinweis: Bestellnummer und Dateiname, role="status", kein Formularfeld, Texte escaped', () => {
    const html = D.renderReuse(R.reuseOf(reuseItem()), { t });
    assert.match(html, /role="status"/);
    assert.match(html, /Druckdaten aus Bestellung 10250 werden übernommen <span class="lp-reuse__file">\(visitenkarte_final\.pdf\)<\/span>/);
    assert.match(html, /<span class="lp-reuse__icon" aria-hidden="true">✓<\/span>/);
    assert.doesNotMatch(html, /<input|<fieldset|<select|required|Wie kommen Ihre Druckdaten/);
    const evil = D.renderReuse(R.reuseOf(reuseItem({ reuse: { ...reuseItem().reuse, fileName: '<img src=x>.pdf' } })), { t });
    assert.match(evil, /&lt;img src=x&gt;\.pdf/);
    assert.doesNotMatch(D.renderReuse({ sourceOrderNumber: '1', fileName: '' }, { t }), /lp-reuse__file/);
    assert.match(D.renderReuse(R.reuseOf(reuseItem()), { t: tEn }), /Print files from order 10250 will be reused/);
});

test('Order-Guard: Position mit reuse sperrt nicht, auch ohne Lieferweg; andere Positionen wie bisher', () => {
    assert.equal(G.blockReason(reuseItem()), null);
    const base = loadFixture('cart/zwei-positionen-eine-offen');
    const cart = { canOrder: true, items: [reuseItem()] };
    assert.deepEqual(G.evaluate(cart), { canOrder: true, blockers: [] });
    const mixed = { canOrder: false, items: [...base.items, reuseItem()] };
    const r = G.evaluate(mixed);
    assert.equal(r.canOrder, false);
    assert.ok(!r.blockers.some((b) => b.lineItemId === LINE));
    assert.deepEqual(r.blockers.map((b) => b.reason), ['choice']);
});

test('reuse null: alles wie ohne Nachbestellung, reminder erklärt den Grund (nur bei Nachbestellung „reuse“)', () => {
    const reminder = 'Die Druckdaten aus Bestellung 10250 können nicht übernommen werden. Bitte liefern Sie neue Daten.';
    const fallback = reuseItem({ state: 'choice_missing', reuse: null, reminder });
    assert.equal(R.reuseFallbackReminder(fallback, 'reuse'), reminder);
    assert.equal(R.reuseFallbackReminder(fallback, 'new'), null);
    assert.equal(R.reuseFallbackReminder(fallback, null), null);
    assert.equal(R.reuseFallbackReminder(reuseItem(), 'reuse'), null);
    assert.equal(G.blockReason(fallback), 'choice');
    const html = D.renderReuseFallback(R.reuseFallbackReminder(fallback, 'reuse'));
    assert.match(html, /role="note"/);
    assert.match(html, /können nicht übernommen werden/);
    assert.equal(D.renderReuseFallback(null), '');
});

test('Baustein im Warenkorb: bei reuse nur der Hinweis, keine Pflichtfrage und kein Upload', async () => {
    const plugin = await mountUploadPlugin({ canOrder: true, items: [reuseItem()] });
    assert.match(plugin.el.innerHTML, /data-lp-reuse/);
    assert.match(plugin.el.innerHTML, /Druckdaten aus Bestellung 10250 werden übernommen/);
    assert.doesNotMatch(plugin.el.innerHTML, /data-lp-delivery|data-lp-drop|type="file"/);
    assert.deepEqual(plugin.events, ['ldProbaUpload/ready']);
    assert.equal(plugin.reuse.sourceOrderNumber, '10250');
});

test('Baustein: reuse im Konfigurator und auf der Link-Seite ignoriert; Twig reicht ldPartnerportalReorder.artwork durch', () => {
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/upload.plugin.js');
    assert.match(src, /this\.inConfigurator \|\| this\.onLinkPage \? null : reuseOf\(this\.cartItem\)/);
    assert.match(src, /renderReuseFallback\(reuseFallbackReminder\(this\.cartItem, this\.options\.reorder\)\)/);
    const line = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
    assert.match(line, /lpReorder: lineItem\.payload\.ldPartnerportalReorder\.artwork \?\? null/);
    const upload = readSource('src/Resources/views/storefront/component/ld-proba/upload.html.twig');
    assert.match(upload, /reorder: lpReorder \?\? null/);
});

/** Upload-Plugin mit minimalem window/Element und festem Warenkorb-Stand starten (Pfad ohne DOM-Abfragen). */
async function mountUploadPlugin(cart) {
    globalThis.window ??= globalThis;
    window.PluginBaseClass ??= class {
        constructor(el, options = {}) {
            this.el = el;
            this.options = { ...this.constructor.options, ...options };
            this.init();
        }
    };
    const { default: Plugin } = await import(join(SRC, 'upload.plugin.js'));
    const events = [];
    class TestPlugin extends Plugin {
        createClient() {
            return { options: async () => loadFixture('options'), cartArtwork: async () => cart };
        }
    }
    TestPlugin.options = Plugin.options;
    const el = { innerHTML: '', closest: () => null };
    const texts = flatten(loadSnippets('de-DE').ldProba.upload);
    const plugin = Object.assign(Object.create(TestPlugin.prototype), { $emitter: { publish: (n) => events.push(n) } });
    plugin.el = el;
    plugin.options = { ...Plugin.options, target: { lineItemId: LINE }, texts, reorder: 'reuse' };
    plugin.init();
    await plugin.ready;
    plugin.events = events;
    return plugin;
}
