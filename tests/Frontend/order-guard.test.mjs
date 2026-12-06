// Bestellsperre (F4, U6, S9, Q1): sperrende Positionen und Gründe aus /ld-proba/cart/artwork, Texte, Testbetrieb.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadFixture, loadSnippets, readSource, SRC } from './helpers.mjs';

const G = await import(join(SRC, 'order-guard.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const U = await import(join(SRC, 'uploader.js'));
const fx = loadFakeFixtures();
const MiB = 1024 * 1024;
const fakeFile = (name, size = MiB) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a }) });

test('Beispielfall: eine Position fertig, eine ohne Lieferweg, Zubehör ohne Druck → gesperrt wegen Lieferweg', () => {
    const cart = loadFixture('cart/zwei-positionen-eine-offen');
    const r = G.evaluate(cart);
    assert.equal(r.canOrder, false);
    const open = cart.items.find((i) => i.state === 'choice_missing');
    assert.deepEqual(r.blockers.map((b) => [b.lineItemId, b.reason]), [[open.lineItemId, 'choice']]);
    assert.equal(G.blockReason(cart.items.find((i) => i.requiresArtwork === false)), null);
});

test('Beispielfall: Hinweis zur Auflösung offen → gesperrt wegen Bestätigung mit Text vom Backend; „später“ sperrt nicht', () => {
    const cart = loadFixture('cart/hinweis-freigabe-offen-und-spaeter');
    const r = G.evaluate(cart);
    assert.equal(r.canOrder, false);
    assert.equal(r.blockers.length, 1);
    assert.equal(r.blockers[0].reason, 'approval');
    assert.match(r.blockers[0].reminder, /Auflösung/);
    assert.equal(r.blockers[0].label, 'Banner 2000 × 1000 mm, 1 Stück');
});

test('offene Frage zu den Seiten sperrt, beantwortet nicht mehr', () => {
    const upload = { ...fx.uploads.beidseitigEineSeite, id: 'u1' };
    const item = { lineItemId: 'a', requiresArtwork: true, state: 'upload_warning', artwork: { answers: [] }, uploads: [upload] };
    assert.equal(G.blockReason(item), 'question');
    assert.deepEqual(G.openQuestions(item).map((q) => q.key), ['pages.sides']);
    item.artwork.answers = [{ uploadId: 'u1', key: 'pages.sides', answer: 'back_blank' }];
    assert.equal(G.blockReason(item), null);
});

test('Reihenfolge und Bezeichnung wie im Warenkorb; Positionen ohne Eintrag nur im Testbetrieb als fehlend', () => {
    const cart = { canOrder: false, items: [{ lineItemId: 'b', requiresArtwork: true, state: 'choice_missing' }] };
    const lineItems = [{ id: 'a', label: 'Schild' }, { id: 'b', label: 'Banner' }];
    assert.deepEqual(G.evaluate(cart, { lineItems }).blockers.map((b) => b.label), ['Banner']);
    assert.deepEqual(G.evaluate(cart, { lineItems, assumeMissing: true }).blockers.map((b) => b.label), ['Schild', 'Banner']);
});

test('Backend sagt canOrder: false ohne erkennbaren Grund → trotzdem gesperrt (sicherer Weg); alles ok → frei', () => {
    assert.deepEqual(G.evaluate({ canOrder: false, items: [] }).blockers.map((b) => b.reason), ['other']);
    assert.equal(G.evaluate({ canOrder: true, items: [{ lineItemId: 'a', requiresArtwork: true, state: 'later' }] }).canOrder, true);
    assert.equal(G.anchorId('abc'), 'lp-line-abc');
});

test('Testbetrieb: Datei mit RGB-Hinweis sperrt bis zur Bestätigung; 4/4-Frage sperrt mit Erinnerung', async () => {
    const client = new FakeClient({ fixtures: fx });
    const { uploadId } = await U.uploadFile(client, fakeFile('schild-rgb.pdf'));
    await client.updateLineItemArtwork('li', { delivery: 'upload', uploadIds: [uploadId], acknowledgements: [] });
    let r = G.evaluate(await client.cartArtwork(), { lineItems: [{ id: 'li', label: 'Schild' }], assumeMissing: true });
    assert.deepEqual(r.blockers.map((b) => b.reason), ['approval']);
    await client.updateLineItemArtwork('li', { acknowledgements: [{ uploadId, key: 'color.space' }] });
    r = G.evaluate(await client.cartArtwork(), { lineItems: [{ id: 'li', label: 'Schild' }], assumeMissing: true });
    assert.equal(r.canOrder, true, 'Fehler (Beschnitt) sperrt nicht – den klärt die Datenprüfung');

    const flyer = await U.uploadFile(client, fakeFile('flyer-4-4.pdf'));
    await client.updateLineItemArtwork('fl', { delivery: 'upload', uploadIds: [flyer.uploadId] });
    const cart = await client.cartArtwork();
    assert.equal(cart.canOrder, false);
    r = G.evaluate(cart);
    assert.deepEqual(r.blockers.map((b) => [b.lineItemId, b.reason]), [['fl', 'question']]);
    assert.match(r.blockers[0].reminder, /Rückseite/);
});

test('Texte: alle Gründe und Titel in de-DE/en-GB, Twig reicht genau sie durch; Snippet für den Warenkorb-Fehler', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-proba/order-guard.html.twig');
    const keys = [...twig.match(/lpGuardKeys = \[([\s\S]*?)\]/)[1].matchAll(/'([^']+)'/g)].map((m) => m[1]);
    for (const loc of ['de-DE', 'en-GB']) {
        const s = loadSnippets(loc);
        const u = flatten(s.ldProba.upload);
        for (const k of keys) assert.ok(u[k], `${loc} ${k}`);
        for (const r of ['choice', 'approval', 'question', 'other']) assert.ok(keys.includes(`guard.reason.${r}`), r);
        assert.match(s.checkout['ld-proba-artwork-missing'], /%name%/);
    }
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/order-guard.plugin.js');
    for (const m of src.matchAll(/'(guard\.[a-zA-Z.]+)'/g)) assert.ok(keys.includes(m[1]), m[1]);
});

test('Testbetrieb: zweiter Fake-Client (Bestellsperre) sieht Uploads des ersten (Upload-Baustein) über den Speicher', async () => {
    const m = new Map();
    const storage = { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k) };
    const guard = new FakeClient({ fixtures: fx, storage });
    const upload = new FakeClient({ fixtures: fx, storage });
    const { uploadId } = await U.uploadFile(upload, fakeFile('schild-rgb.pdf'));
    await upload.updateLineItemArtwork('li', { delivery: 'upload', uploadIds: [uploadId] });
    const r = G.evaluate(await guard.cartArtwork());
    assert.deepEqual(r.blockers.map((b) => b.reason), ['approval']);
});
