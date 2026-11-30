// Upload im Konfigurator (F5, V1, S2): Ziel aus der Mensura-Konfiguration, neue Prüfung bei Änderung, Übergabe an
// die neue Warenkorbposition.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadFakeFixtures, loadFixture, readSource, SRC } from './helpers.mjs';

const C = await import(join(SRC, 'configurator.js'));
const U = await import(join(SRC, 'uploader.js'));
const { FakeClient } = await import(join(SRC, 'api-client.js'));
const fx = loadFakeFixtures();
const fakeFile = (name, size = 1024) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a }) });
const cfg = (width, height) => ({ materialId: 'alu-3mm', format: { width, height }, motifs: 1, perMotif: 5 });

test('Ziel: Produkt + Konfiguration, ohne Konfiguration keine Sollwerte', () => {
    assert.deepEqual(C.configuratorTarget('p1', cfg(600, 400)), { productId: 'p1', configuration: cfg(600, 400) });
    assert.deepEqual(C.configuratorTarget('p1', null), {});
    assert.equal(C.sameConfiguration(cfg(600, 400), cfg(600, 400)), true);
    assert.equal(C.sameConfiguration(cfg(600, 400), cfg(1200, 800)), false);
});

test('Antwort der neuen Schnellprüfung übernehmen: Status, Ergebnisse, Seiten; Bestätigungen zu entfallenen Hinweisen weg', () => {
    const upload = { ...fx.uploads.ohneBeschnittRgb, id: '0190a1b2c3d4e5f60718293a4b5c6d7e' };
    const res = loadFixture('quick-check/format-geaendert');
    const r = C.applyQuickCheck(upload, ['color.space'], res);
    assert.equal(r.upload.quickCheck.status, 'error');
    assert.match(r.upload.quickCheck.results[0].message, /gewählt ist 1200 × 800 mm/);
    assert.deepEqual(r.upload.pages, res.pages);
    assert.equal(r.upload.fileName, upload.fileName);
    assert.deepEqual(r.acks, [], 'RGB-Hinweis gibt es in der neuen Antwort nicht mehr');
    assert.equal(C.applyQuickCheck({ ...upload, id: 'anders' }, [], res), null);
});

test('neue Position nach „In den Warenkorb“: lineItemId aus dem Ereignis, sonst letzte Position des Produkts', () => {
    assert.equal(C.addedLineItemId({ lineItemId: 'li9' }, 'p1'), 'li9');
    const cart = { lineItems: [{ id: 'a', referencedId: 'p1' }, { id: 'b', referencedId: 'p2' }, { id: 'c', referencedId: 'p1' }] };
    assert.equal(C.addedLineItemId({ cart }, 'p1'), 'c');
    assert.equal(C.addedLineItemId({ cart }, 'p3'), null);
    assert.equal(C.addedLineItemId({}, 'p1'), null);
});

test('Testbetrieb: Schnellprüfung neu – gleiches Format behält das Ergebnis, anderes Format liefert „Format geändert“', async () => {
    const client = new FakeClient({ fixtures: fx });
    const { uploadId } = await U.uploadFile(client, fakeFile('schild.pdf'), { target: C.configuratorTarget('p1', cfg(1000, 700)) });
    const same = await client.quickCheck({ uploadIds: [uploadId], target: C.configuratorTarget('p1', cfg(1000, 700)) });
    assert.equal(same.status, 'ok');
    const changed = await client.quickCheck({ uploadIds: [uploadId], target: C.configuratorTarget('p1', cfg(1200, 800)) });
    assert.equal(changed.status, 'error');
    assert.equal(changed.uploads[0].uploadId, uploadId);
    await assert.rejects(client.quickCheck({ uploadIds: ['f'.repeat(32)], target: {} }), (e) => e.status === 404);
});

test('Ereignisnamen stehen so im Plugin und in der Twig-Vorlage für den Mensura-Block', () => {
    assert.equal(C.MENSURA_CHANGE, 'ldMensura:configurationChange');
    assert.equal(C.MENSURA_CART_ADDED, 'ldMensura:cartAdded');
    assert.equal(C.PROBA_CONFIGURATOR_ARTWORK, 'ldProba:configuratorArtwork');
    const twig = readSource('src/Resources/views/storefront/component/ld-mensura/configurator.html.twig');
    assert.match(twig, /sw_extends '@LdMensura\/storefront\/component\/ld-mensura\/configurator\.html\.twig'/);
    assert.match(twig, /block ld_mensura_configurator_artwork/);
    assert.match(twig, /lpContext: 'configurator'/);
});
