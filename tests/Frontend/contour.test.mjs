// Schneidlinie bei Freiformschnitt (F8, S7, V3): Konturfarbe wählen, Anleitung bei fehlender Linie, Bestellsperre.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadSnippets, readSource, SRC } from './helpers.mjs';

const C = await import(join(SRC, 'contour.js'));
const RC = await import(join(SRC, 'render-contour.js'));
const L = await import(join(SRC, 'file-list.js'));
const G = await import(join(SRC, 'order-guard.js'));
const U = await import(join(SRC, 'uploader.js'));
const R = await import(join(SRC, 'render.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const de = flatten(loadSnippets('de-DE').ldProba.upload);
const en = flatten(loadSnippets('en-GB').ldProba.upload);
const ctx = { t: R.translator(de) };
const unklar = fx.uploads.konturUnklar;
const fehlt = fx.uploads.freiformOhneKontur;
const fakeFile = (name) => ({ name, size: 1024, type: '', slice: (a, b) => ({ size: b - a }) });

test('Zustand: wählen bei choose, Anleitung bei missing, nichts bei found/ohne Freiform', () => {
    assert.equal(C.needsContourChoice(unklar), true);
    assert.equal(C.contourMissing(fehlt), true);
    assert.equal(C.needsContourChoice(fx.uploads.pdfOk), false);
    assert.equal(C.needsContourChoice({ cutContour: { status: 'found', candidates: ['CutContour'] } }), false);
    assert.equal(C.savedContour(unklar, 'Linie'), 'Linie');
    assert.equal(C.savedContour(unklar, 'Unbekannt'), null);
    assert.equal(C.contourOpen({ status: 'done', upload: unklar, contour: null }), true);
    assert.equal(C.contourOpen({ status: 'done', upload: unklar, contour: 'Linie' }), false);
    assert.equal(C.contourOpen({ status: 'done', upload: unklar, contour: C.NONE }), true, '„keine davon“ bleibt offen');
});

test('Anzeige Auswahl: Frage, gefundene Farben plus „keine davon“, offen-Hinweis; „keine davon“ mit Anleitung zur neuen Datei', () => {
    const html = RC.renderContour({ id: 'e', status: 'done', upload: unklar, contour: null }, ctx);
    assert.match(html, /Welche Farbe ist Ihre Schneidlinie\?/);
    assert.match(html, /<span class="lp-contour__name">PANTONE 485 C<\/span>/);
    assert.match(html, /value="Linie"/);
    assert.match(html, /Keine davon – die Schneidlinie fehlt/);
    assert.equal((html.match(/type="radio"/g) || []).length, 3);
    assert.match(html, /vorher können Sie nicht bestellen/);
    const chosen = RC.renderContour({ id: 'e', status: 'done', upload: unklar, contour: 'Linie' }, ctx);
    assert.match(chosen, /value="Linie" data-lp-contour-choice="e" checked/);
    assert.doesNotMatch(chosen, /vorher können Sie nicht bestellen/);
    const none = RC.renderContour({ id: 'e', status: 'done', upload: unklar, contour: C.NONE }, ctx);
    assert.match(none, /„Andere Datei wählen“/);
});

test('Anzeige bei fehlender Schneidlinie: aufklappbare Anleitung in vier Schritten; Link-Seite ohne', () => {
    const html = RC.renderContour({ id: 'e', status: 'done', upload: fehlt }, ctx);
    assert.match(html, /<summary>So legen Sie eine Schneidlinie an<\/summary>/);
    assert.equal((html.match(/<li>/g) || []).length, 4);
    assert.match(html, /„CutContour“/);
    assert.equal(RC.renderContour({ id: 'e', status: 'done', upload: unklar }, { ...ctx, contourDisabled: true }), '', 'Link-Seite: Konturfarbe nicht im attach-Vertrag');
    assert.equal(RC.renderContour({ id: 'e', status: 'done', upload: fx.uploads.pdfOk }, ctx), '');
});

test('Stand nach Neuladen; Bestellsperre mit Grund contour, bis eine Farbe gespeichert ist', () => {
    const e = L.uploadedEntry({ ...unklar, id: 'u1' }, [], { cutContourColor: 'Linie' });
    assert.equal(e.contour, 'Linie');
    const item = { lineItemId: 'a', requiresArtwork: true, state: 'upload_warning', artwork: { cutContourColor: null }, uploads: [{ ...unklar, id: 'u1' }] };
    assert.equal(G.blockReason(item), 'contour');
    assert.equal(G.blockReason({ ...item, artwork: { cutContourColor: 'Linie' } }), null);
});

test('Testbetrieb: Konturfarbe offen sperrt, gespeichert gibt frei', async () => {
    const client = new FakeClient({ fixtures: fx });
    const { uploadId } = await U.uploadFile(client, fakeFile('folie-kontur.pdf'));
    await client.updateLineItemArtwork('li', { delivery: 'upload', uploadIds: [uploadId] });
    let cart = await client.cartArtwork();
    assert.equal(cart.canOrder, false);
    assert.deepEqual(G.evaluate(cart).blockers.map((b) => b.reason), ['contour']);
    await client.updateLineItemArtwork('li', { cutContourColor: 'Linie' });
    cart = await client.cartArtwork();
    assert.equal(cart.canOrder, true);
});

test('Texte: contour.* in beiden Sprachen und im Twig-Template, Grund contour in der Bestellsperre', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-proba/upload.html.twig');
    for (const k of Object.keys(de).filter((k) => k.startsWith('contour.'))) {
        assert.ok(en[k], `en ${k}`);
        assert.match(twig, new RegExp(`'${k.replace('.', '\\.')}'`), k);
    }
    assert.ok(de['guard.reason.contour'] && en['guard.reason.contour']);
    assert.match(readSource('src/Resources/views/storefront/component/ld-proba/order-guard.html.twig'), /'guard\.reason\.contour'/);
});

test('Vertrag 0.4.1: Farbmuster aus der Ersatzfarbe (CMYK, RGB, Grau, Lab), ohne Ersatzfarbe kein Muster', () => {
    assert.equal(C.swatchCss({ space: 'cmyk', values: [0, 1, 0, 0] }), 'rgb(255, 0, 255)');
    assert.equal(C.swatchCss({ space: 'cmyk', values: [0, 0, 0, 1] }), 'rgb(0, 0, 0)');
    assert.equal(C.swatchCss({ space: 'rgb', values: [1, 0.5, 0] }), 'rgb(255, 128, 0)');
    assert.equal(C.swatchCss({ space: 'gray', values: [0.5] }), 'rgb(128, 128, 128)');
    assert.match(C.swatchCss({ space: 'lab', values: [100, 0, 0] }), /^rgb\((25[0-5]), \1, \1\)$/, 'Lab-Weiß ≈ weiß');
    assert.match(C.swatchCss({ space: 'lab', values: [0, 0, 0] }), /^rgb\(0, 0, 0\)$/);
    assert.equal(C.swatchCss(null), null);
    assert.equal(C.swatchCss({ space: 'cmyk', values: [1] }), null);
    assert.equal(C.swatchCss({ space: 'xyz', values: [1, 1, 1] }), null);
    const html = RC.renderContour({ id: 'e', status: 'done', upload: unklar, contour: null }, ctx);
    assert.match(html, /<span class="lp-contour__swatch" style="background-color: rgb\(255, 0, 255\)" aria-hidden="true"><\/span><span class="lp-contour__name">Linie<\/span>/);
    assert.match(html, /background-color: rgb\(255, 13, 0\)/, 'PANTONE 485 C ≈ rot');
    const noAlt = { ...unklar, spotColors: unklar.spotColors.map((s) => ({ ...s, alternate: null })) };
    assert.doesNotMatch(RC.renderContour({ id: 'e', status: 'done', upload: noAlt }, ctx), /lp-contour__swatch/);
});

