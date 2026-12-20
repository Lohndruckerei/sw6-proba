// Vorschau (F6a, V2): Geometrie, Bildquelle, Linien, Legende, Ereignis ldProba:preview.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadSnippets, SRC } from './helpers.mjs';

const P = await import(join(SRC, 'preview.js'));
const R = await import(join(SRC, 'render.js'));
const V = await import(join(SRC, 'validate.js'));
const fx = loadFakeFixtures();
const de = flatten(loadSnippets('de-DE').ldProba.upload);
const t = R.translator(de);
const ctx = { t, locale: 'de-DE', storefrontUrl: 'http://shop.test/de' };

test('Seite: Endformat, Beschnitt und Dateigröße in mm', () => {
    const info = P.pageInfo(fx.uploads.pdfOk);
    assert.deepEqual(info.trimMm, { width: 1000, height: 700 });
    assert.deepEqual(info.mediaMm, { width: 1010, height: 710 });
    assert.equal(P.pageInfo({ pageList: [] }), null);
    assert.equal(P.pageInfo(fx.uploads.dreiSeiten, 2).page, 2);
});

test('Rechtecke: Endformat innerhalb des Beschnitts, Sicherheitsabstand innen; zu klein → ohne', () => {
    const b = P.boxes(P.pageInfo(fx.uploads.pdfOk), 3);
    assert.deepEqual(b.trim, { x: 5, y: 5, width: 1000, height: 700 });
    assert.deepEqual(b.safety, { x: 8, y: 8, width: 994, height: 694 });
    assert.equal(b.hasBleed, true);
    const jpg = P.boxes(P.pageInfo(fx.uploads.jpgAufloesung));
    assert.equal(jpg.hasBleed, false);
    assert.equal(P.boxes({ trimMm: { width: 5, height: 5 }, bleedMm: { top: 0, right: 0, bottom: 0, left: 0 }, mediaMm: { width: 5, height: 5 } }, 3).safety, null);
});

test('Bildquelle: Server-Vorschau vor Originalbild; PDF ohne Server-Bild braucht pdf.js; EPS ohne Bild', () => {
    const server = { ...fx.uploads.pdfOk, id: 'abc', preview: { browser: true, server: true, fileUrl: '/x' } };
    assert.equal(P.imageUrl(server, { storefrontUrl: 'http://shop.test/de/' }), 'http://shop.test/de/ld-proba/upload/abc/preview/1');
    const jpg = { ...fx.uploads.jpgAufloesung };
    assert.equal(P.imageUrl(jpg, { storefrontUrl: 'http://shop.test/de' }), `http://shop.test/de${jpg.preview.fileUrl}`);
    assert.equal(P.imageUrl(fx.uploads.pdfOk, ctx), null);
    assert.equal(P.needsPdfJs(fx.uploads.pdfOk), true);
    assert.equal(P.needsPdfJs(server), false);
    assert.equal(P.imageUrl(fx.uploads.epsOhneVorschau, ctx), null);
    assert.equal(P.needsPdfJs(fx.uploads.epsOhneVorschau), false);
});

test('Anzeige: SVG mit Bild, Beschnitt-Fläche, Endformat- und Sicherheitslinie, Legende mit Text', () => {
    const html = P.renderPreview(fx.uploads.jpgAufloesung, ctx);
    assert.match(html, /viewBox="0 0 2000 1000"/);
    assert.match(html, /<image href="http:\/\/shop\.test\/de\/ld-proba\/upload\/[0-9a-f]+\/file"/);
    assert.match(html, /role="img" aria-label="Vorschau von banner-foto\.jpg, Seite 1, Endformat 2\.000 × 1\.000 mm"/);
    assert.doesNotMatch(html, /lp-preview__bleed"/, 'JPG ohne Beschnitt');
    assert.match(html, /Endformat 2\.000 × 1\.000 mm \(hier wird geschnitten\)/);
    assert.match(html, /Sicherheitsabstand 3 mm/);
    const pdf = P.renderPreview(fx.uploads.pdfOk, ctx);
    assert.match(pdf, /class="lp-preview__bleed"/);
    assert.match(pdf, /Beschnitt \(wird abgeschnitten\)/);
    assert.match(pdf, /lp-preview__placeholder/);
    assert.match(pdf, /Die Vorschau der PDF wird erstellt/);
    // pdf.js ersetzt den Platzhalter: Gruppe mit Datei-URL, Seite und Maßen im SVG-Maßstab
    assert.match(pdf, new RegExp(`<g data-lp-preview-pdf="http://shop\\.test/de/ld-proba/upload/${fx.uploads.pdfOk.id}/file" data-lp-preview-page="1" data-lp-preview-w="1010" data-lp-preview-h="710">`));
    assert.match(pdf, /data-lp-preview-note/);
    assert.match(P.renderPreview(fx.uploads.epsOhneVorschau, ctx), /keine Vorschau, nur die Maße/);
    assert.equal(P.renderPreview({ pageList: [] }, ctx), '');
});

test('fertige Datei in der Zeile: Vorschau eingeklappt im Warenkorb, offen im Konfigurator', () => {
    const entry = { id: 'e', name: 'banner-foto.jpg', size: 1, status: 'done', upload: fx.uploads.jpgAufloesung, loaded: 1, acks: [] };
    const base = { ...ctx, formats: V.allowedFormats(fx.options), options: fx.options };
    assert.match(R.renderItem(entry, base), /<details class="lp-preview-toggle"><summary>Vorschau anzeigen<\/summary>/);
    assert.match(R.renderItem(entry, { ...base, previewOpen: true }), /<details class="lp-preview-toggle" open>/);
});

test('Ereignis für Mensura: Bild, Maße, Seiten, Bezug', () => {
    const d = P.previewDetail(fx.uploads.dreiSeiten, { storefrontUrl: 'http://shop.test', productId: 'p1' });
    assert.equal(d.uploadId, fx.uploads.dreiSeiten.id);
    assert.equal(d.pages, 3);
    assert.deepEqual(d.mediaMm, { width: 104, height: 104 });
    assert.equal(d.productId, 'p1');
    assert.equal(d.imageUrl, null);
    assert.equal(P.PROBA_PREVIEW, 'ldProba:preview');
});

test('Datei-URL für pdf.js: relativ zur Storefront-URL, absolute bleibt; ohne fileUrl null', () => {
    assert.equal(P.fileUrl({ preview: { fileUrl: '/ld-proba/upload/a/file' } }, { storefrontUrl: 'http://shop.test/en/' }), 'http://shop.test/en/ld-proba/upload/a/file');
    assert.equal(P.fileUrl({ preview: { fileUrl: 'https://cdn.test/x.pdf' } }, { storefrontUrl: 'http://shop.test' }), 'https://cdn.test/x.pdf');
    assert.equal(P.fileUrl({ preview: { fileUrl: null } }), null);
});

test('pdf.js steht als Abhängigkeit im Storefront und wird nur bei Bedarf geladen', async () => {
    const { readFileSync } = await import('node:fs');
    const { ROOT } = await import('./helpers.mjs');
    const pkg = JSON.parse(readFileSync(join(ROOT, 'src/Resources/app/storefront/package.json'), 'utf8'));
    assert.match(pkg.dependencies['pdfjs-dist'], /^4\./);
    const src = readFileSync(join(SRC, 'pdf-render.js'), 'utf8');
    assert.match(src, /import\(\/\* webpackChunkName: "pdfjs" \*\/ 'pdfjs-dist\/legacy\/build\/pdf\.min\.mjs'\)/);
    assert.match(src, /globalThis\.pdfjsWorker = worker/);
});

test('Vertrag 0.4: Sicherheitsabstand je Seite aus dem Prüfprofil geht vor dem Standard', () => {
    const u = { ...fx.uploads.pdfOk, pageList: [{ ...fx.uploads.pdfOk.pageList[0], safetyMm: 10 }] };
    assert.equal(P.pageInfo(u).safetyMm, 10);
    const html = P.renderPreview(u, { ...ctx, safetyMm: 3 });
    assert.match(html, /Sicherheitsabstand 10 mm/);
    assert.match(html, /x="15" y="15" width="980" height="680"/, 'Linie 10 mm innen am Endformat (Beschnitt 5 mm)');
    assert.equal(P.previewDetail(u).safetyMm, 10);
    const old = { ...fx.uploads.pdfOk, pageList: [{ ...fx.uploads.pdfOk.pageList[0], safetyMm: undefined }] };
    assert.match(P.renderPreview(old, ctx), /Sicherheitsabstand 3 mm/, 'ohne Wert: Standard');
});


test('Nachfrage ldMensura:previewRequest: letzter Stand, fremdes Produkt ignoriert', () => {
    assert.equal(P.MENSURA_PREVIEW_REQUEST, 'ldMensura:previewRequest');
    const last = P.previewDetail(fx.uploads.pdfOk, { productId: 'p1', storefrontUrl: 'http://shop.test/de' });
    const reply = P.previewReply({ productId: 'p1' }, { productId: 'p1', last });
    assert.deepEqual(reply, last);
    assert.notEqual(reply, last, 'Kopie, nicht derselbe Gegenstand');
    assert.equal(P.previewReply({ productId: 'p2' }, { productId: 'p1', last }), null);
    assert.deepEqual(P.previewReply({}, { productId: 'p1', last }), last, 'ohne productId: antworten');
    assert.deepEqual(P.previewReply({ productId: 'p1' }, { productId: 'p1' }), { uploadId: null, productId: 'p1', lineItemId: null });
});

test('Konturschnitt: Schneidlinie aus der Datei als Overlay, Endformat ohne „hier wird geschnitten“ (Vertrag 0.9.6)', () => {
    const base = { ...fx.uploads.pdfOk, id: 'c1', cutContour: { status: 'found', selected: 'CutContour', candidates: ['CutContour'] } };
    const upload = { ...base, cutLines: { truncated: false, colors: { CutContour: [
        { page: 1, closed: true, points: [[10, 10], [60, 10], [60, 40]] },
        { page: 2, closed: false, points: [[0, 0], [5, 5]] },
    ] } } };
    const html = P.renderPreview(upload, ctx);
    assert.match(html, /class="lp-preview__cut" d="M15 15L65 15L65 45Z"/, 'Seite 1, Ursprung am Endformat (Beschnitt 5 mm)');
    assert.doesNotMatch(html, /d="M5 5L/, 'Seite 2 bleibt weg');
    assert.match(html, /Schneidlinie aus Ihrer Datei \(Sonderfarbe „CutContour“\)/);
    assert.doesNotMatch(html, /hier wird geschnitten\)/, 'Endformat ist bei Kontur nicht die Schneidlinie');
    // ohne Linien, aber erkannt: der feste Hinweis
    assert.match(P.renderPreview({ ...base }, ctx), /wird aus Ihrer Datei \(Sonderfarbe CutContour\) gelesen und bei der Prüfung kontrolliert/);
    // Linie fehlt ganz: klarer Hinweis passend zur Prüfung
    const missing = P.renderPreview({ ...fx.uploads.pdfOk, id: 'c2', cutContour: { status: 'missing', selected: null, candidates: [] } }, ctx);
    assert.match(missing, /data-lp-preview-cut[^>]*>In Ihrer Datei haben wir keine Schneidlinie gefunden/);
    // mehrere Farben: gewählte zählt, sonst Hinweis zur Wahl
    const two = { ...fx.uploads.pdfOk, id: 'c3', cutContour: { status: 'choose', selected: null, candidates: ['A', 'B'] },
        cutLines: { colors: { A: [{ page: 1, closed: false, points: [[0, 0], [9, 9]] }], B: [{ page: 1, closed: false, points: [[1, 1], [8, 8]] }] } } };
    assert.match(P.renderPreview(two, ctx), /bitte wählen|Bitte wählen Sie unten die Schneidlinie/i);
    assert.match(P.renderPreview(two, { ...ctx, contour: 'B' }), /d="M6 6L13 13"/);
    // ohne Konturschnitt keine Schneidlinie, Legende wie bisher
    assert.match(P.renderPreview(fx.uploads.pdfOk, ctx), /hier wird geschnitten/);
});

test('Sicherheitsabstand: Stellen aus safety.margin.regions werden markiert (PT-4)', () => {
    const upload = { ...fx.uploads.pdfOk, id: 's1', quickCheck: { status: 'warning', results: [
        { key: 'safety.margin', status: 'warning', message: 'x', regions: [{ page: 1, x: 1.2, y: 5, width: 20, height: 3 }, { page: 2, x: 0, y: 0, width: 1, height: 1 }] },
    ] } };
    const html = P.renderPreview(upload, ctx);
    assert.match(html, /class="lp-preview__near" x="6.2" y="10" width="20" height="3"/);
    assert.equal((html.match(/lp-preview__near"/g) || []).length, 1, 'nur Seite 1');
    assert.match(html, /Zu nah an der Schnittkante/);
    assert.doesNotMatch(P.renderPreview(fx.uploads.pdfOk, ctx), /lp-preview__near/);
});
