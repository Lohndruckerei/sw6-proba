// Upload im Konfigurator (F5, V1, S2): Ziel aus der Mensura-Konfiguration, neue Prüfung bei Änderung, Übergabe an
// die neue Warenkorbposition.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadFakeFixtures, loadFixture, readSource, SRC } from './helpers.mjs';

const C = await import(join(SRC, 'configurator.js'));
const U = await import(join(SRC, 'uploader.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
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

// Vertrag 0.8.3: Bohrbild-Soll vor der Bestellung (holes aus ldMensura:configurationChange, Warenkorb-Nachprüfung)
const holes4 = { pattern: 'corners', perPiece: 4, total: 8, countSource: 'fixed', diameterMm: 5, edgeMm: 10 };

test('0.8.3 Ziel: holes nur zusammen mit Konfiguration, ältere Mensura ohne Feld wie bisher', () => {
    assert.deepEqual(C.configuratorTarget('p1', cfg(600, 400), holes4), { productId: 'p1', configuration: cfg(600, 400), holes: holes4 });
    assert.deepEqual(C.configuratorTarget('p1', cfg(600, 400), null), { productId: 'p1', configuration: cfg(600, 400) });
    assert.deepEqual(C.configuratorTarget('p1', cfg(600, 400), undefined), { productId: 'p1', configuration: cfg(600, 400) });
    assert.deepEqual(C.configuratorTarget('p1', null, holes4), {}, 'ohne Konfiguration kein Soll');
});

test('0.8.3 Änderung nur am Bohrbild zählt als Änderung (neue Prüfung), fehlend und null gelten als gleich', () => {
    assert.equal(C.sameConfiguration(cfg(600, 400), cfg(600, 400), holes4, holes4), true);
    assert.equal(C.sameConfiguration(cfg(600, 400), cfg(600, 400), holes4, { ...holes4, perPiece: 2 }), false);
    assert.equal(C.sameConfiguration(cfg(600, 400), cfg(600, 400), holes4, null), false);
    assert.equal(C.sameConfiguration(cfg(600, 400), cfg(600, 400), undefined, null), true);
});

test('0.8.3 Warenkorb-Nachprüfung: nur mit Position und nicht im Konfigurator bzw. auf der Link-Seite', () => {
    assert.deepEqual(C.cartRecheckTarget('cart', { lineItemId: 'li1' }), { lineItemId: 'li1' });
    assert.equal(C.cartRecheckTarget('cart', {}), null);
    assert.equal(C.cartRecheckTarget('cart', undefined), null);
    assert.equal(C.cartRecheckTarget('configurator', { lineItemId: 'li1' }), null);
    assert.equal(C.cartRecheckTarget('link', { linkToken: 't' }), null);
});

test('0.8.3 Testbetrieb: festes Bohrbild 4 gegen Datei mit 4 Bohrungen ok, gegen Soll 2 Hinweis hole.count_mismatch', async () => {
    const client = new FakeClient({ fixtures: fx });
    const target = C.configuratorTarget('p1', cfg(1000, 700), holes4);
    const { uploadId } = await U.uploadFile(client, fakeFile('bohrungen.pdf'), { target });
    const ok = await client.quickCheck({ uploadIds: [uploadId], target });
    assert.equal(ok.uploads[0].results.some((r) => r.key === 'hole.count_mismatch'), false);
    const off = await client.quickCheck({ uploadIds: [uploadId], target: C.configuratorTarget('p1', cfg(1000, 700), { ...holes4, perPiece: 2 }) });
    const hint = off.uploads[0].results.find((r) => r.key === 'hole.count_mismatch');
    assert.equal(hint.status, 'warning');
    assert.equal(hint.expected, 2);
    assert.notEqual(off.status, 'ok');
    const free = await client.quickCheck({ uploadIds: [uploadId], target: C.configuratorTarget('p1', cfg(1000, 700), { ...holes4, perPiece: 2, countSource: 'file' }) });
    assert.equal(free.uploads[0].results.some((r) => r.key === 'hole.count_mismatch'), false, 'Zahl aus der Datei: kein Vergleich');
});

test('0.8.3 Plugin: holes gemerkt und mitgeschickt (auch beim ersten Upload), Warenkorb prüft einmal je Laden nach', () => {
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/upload.plugin.js');
    // ab 0.9 zusätzlich print (Druckangaben aus Mensura)
    assert.match(src, /sameConfiguration\(d\.configuration, this\.configuration, d\.holes, this\.holes, d\.print, this\.print\)/);
    assert.match(src, /this\.holes = d\.holes \|\| null;/);
    assert.match(src, /configuratorTarget\(this\.options\.productId, this\.configuration, this\.holes, this\.print\)/);
    // Erster Upload und Neuprüfung nutzen dasselbe Ziel
    assert.match(src, /const target = this\.currentTarget\(\);\s*const \{ upload \} = await uploadFile\(this\.client, file, \{\s*target,/);
    // N27: gemerkte Meldung nachholen und nach einem Upload mit veralteten Werten nachprüfen
    assert.match(src, /if \(last\) onChange\(\{ detail: last \}\);/);
    assert.match(src, /JSON\.stringify\(target\) !== JSON\.stringify\(this\.currentTarget\(\)\)\) this\.recheck\(\);/);
    // Warenkorb: nach restore() genau einmal, ohne Ansage, mit options.target
    // ab 0.9: eine Datei → recheckCart, mehrere → refreshParts (prüft ebenfalls mit der Position nach)
    assert.match(src, /this\.changed\(\);\s*if \(uploaded\.length > 1\) this\.refreshParts\(\);\s*else this\.recheckCart\(\);\s*return;/);
    assert.match(src, /if \(!target \|\| this\.cartRechecked\) return;\s*this\.cartRechecked = true;\s*this\.recheck\(\{ target, silent: true \}\);/);
    assert.equal((src.match(/this\.recheckCart\(\)/g) || []).length, 1, 'nur aus restore()');
    // Nach dem Anhängen aus dem Konfigurator: Nachprüfung mit der neuen Position
    // ab 0.9 mit allen Teilen
    assert.match(src, /quickCheck\?\.\(\{ uploadIds: done\.map\(\(e\) => e\.upload\.id\), target: \{ lineItemId \} \}\)/);
});
