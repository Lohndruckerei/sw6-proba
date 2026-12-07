// Gezählte Bohrungen (F20): Ereignis ldProba:analysis, Nachfrage von Mensura, Bohrungen je Motiv in der Prüfliste.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFixture, loadSnippets, readSource, SRC } from './helpers.mjs';

const A = await import(join(SRC, 'analysis.js'));
const C = await import(join(SRC, 'render-check.js'));
const R = await import(join(SRC, 'render.js'));
const t = R.translator(flatten(loadSnippets('de-DE').ldProba.upload));
const bohr = loadFixture('upload/pdf-bohrungen-4');

/** Zwei Motive (4/4: Vorderseiten 1 und 3), Motiv 2 mit 6 statt 4 Bohrungen. */
function zweiMotive({ mismatch = true } = {}) {
    const hole = { ...bohr.contours.hole, count: 6, pages: [
        { page: 1, motif: 1, count: 4 }, { page: 2, motif: null, count: 0 }, { page: 3, motif: 2, count: 6 }, { page: 4, motif: null, count: 0 },
    ] };
    const results = [
        { key: 'hole.contour', status: 'ok', message: '6 Bohrungen je Stück erkannt.' },
        { key: 'hole.count_differs', status: 'ok', message: 'Die Motive haben unterschiedlich viele Bohrungen (4, 6).' },
        ...(mismatch ? [{ key: 'hole.count_mismatch', status: 'warning', message: 'Bei Motiv 2 weicht die Zahl ab.', fix: 'Es gilt die Zahl aus der Datei.', value: 6, expected: 4 }] : []),
    ];
    return { ...bohr, contours: { ...bohr.contours, hole }, quickCheck: { status: mismatch ? 'warning' : 'ok', results } };
}

test('Detail: contours der Datei, ohne Datei uploadId und contours null', () => {
    const d = A.analysisDetail(bohr, { productId: 'p1', lineItemId: null });
    assert.deepEqual(d, { productId: 'p1', lineItemId: null, uploadId: bohr.id, contours: bohr.contours });
    assert.deepEqual(A.analysisDetail(null, { productId: 'p1' }), { productId: 'p1', lineItemId: null, uploadId: null, contours: null });
    assert.equal(A.analysisDetail({ ...bohr, contours: undefined }).contours, null);
});

test('Warenkorb: contours der Position gelten nur für die angehängte Datei', () => {
    const own = { hole: { count: 5 }, cut: null };
    const artwork = { uploadIds: [bohr.id], contours: own };
    assert.equal(A.analysisDetail(bohr, { lineItemId: 'l1', artwork }).contours, own);
    assert.equal(A.analysisDetail(bohr, { lineItemId: 'l1', artwork: { uploadIds: ['andere'], contours: own } }).contours, bohr.contours);
    assert.equal(A.analysisDetail(bohr, { lineItemId: 'l1', artwork: { uploadIds: [bohr.id] } }).contours, bohr.contours);
});

test('Nachfrage ldMensura:analysisRequest: letzter Stand, fremdes Produkt → null', () => {
    const last = A.analysisDetail(bohr, { productId: 'p1' });
    assert.deepEqual(A.analysisReply({ productId: 'p1' }, { productId: 'p1', last }), last);
    assert.notEqual(A.analysisReply({ productId: 'p1' }, { productId: 'p1', last }), last);
    assert.equal(A.analysisReply({ productId: 'p2' }, { productId: 'p1', last }), null);
    assert.deepEqual(A.analysisReply({}, { productId: 'p1', lineItemId: 'l1' }), { productId: 'p1', lineItemId: 'l1', uploadId: null, contours: null });
    assert.equal(A.PROBA_ANALYSIS, 'ldProba:analysis');
    assert.equal(A.MENSURA_ANALYSIS_REQUEST, 'ldMensura:analysisRequest');
});

test('Bohrungen je Motiv: Rückseiten zählen nicht, ohne motif die Reihenfolge, null = nicht gezählt', () => {
    assert.deepEqual(A.holeMotifs(zweiMotive().contours), [{ motif: 1, count: 4 }, { motif: 2, count: 6 }]);
    assert.deepEqual(A.holeMotifs({ hole: { pages: [{ page: 1, count: 2 }, { page: 2, count: 3 }] } }), [{ motif: 1, count: 2 }, { motif: 2, count: 3 }]);
    assert.deepEqual(A.holeMotifs({ hole: { pages: [{ page: 1, motif: 1, count: null }] } }), [{ motif: 1, count: null }]);
    assert.deepEqual(A.holeMotifs(null), []);
});

test('Prüfliste: Liste je Motiv beim Hinweis hole.count_mismatch, abweichendes Motiv mit Text markiert', () => {
    const upload = zweiMotive();
    assert.equal(C.holeAnchor(upload), 'hole.count_mismatch');
    const html = C.renderCheck({ id: 'e1', status: 'done', upload, acks: [] }, { t });
    assert.match(html, /Bohrungen je Motiv/);
    assert.match(html, /Motiv 1: 4 Bohrungen je Stück</);
    assert.match(html, /lp-check__motif is-off">Motiv 2: 6 Bohrungen je Stück \(gewählt: 4\)/);
    assert.equal(html.match(/lp-check__motifs"/g).length, 1);
    // ohne Abweichung unter „verschieden“, nichts markiert
    const ok = zweiMotive({ mismatch: false });
    assert.equal(C.holeAnchor(ok), 'hole.count_differs');
    assert.doesNotMatch(C.renderHoleMotifs(ok, { t }), /is-off/);
});

test('Prüfliste: ein Motiv → keine Liste (die Meldung nennt die Zahl)', () => {
    assert.equal(C.holeAnchor(bohr), null);
    assert.equal(C.renderHoleMotifs(bohr, { t }), '');
    assert.doesNotMatch(C.renderCheck({ id: 'e1', status: 'done', upload: bohr, acks: [] }, { t }), /lp-check__motifs/);
});

test('Plugin sendet ldProba:analysis im Konfigurator und Warenkorb und beantwortet die Nachfrage', () => {
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/upload.plugin.js');
    assert.match(src, /\['cart', 'configurator'\]\.includes\(this\.options\.context\)/);
    assert.match(src, /addEventListener\(MENSURA_ANALYSIS_REQUEST/);
    assert.match(src, /this\.emitAnalysis\(\);\n\s+if \(this\.onLinkPage\)/);
    const twig = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
    assert.match(twig, /lpProductId: lineItem\.referencedId/);
});

test('Testbetrieb: Dateiname mit „bohr“ liefert den Beispielfall mit gezählten Bohrungen', async () => {
    const { fakeFixtureFor } = await import(join(SRC, 'fake-client.js'));
    assert.equal(fakeFixtureFor('schild-bohrungen.pdf'), 'bohrungen');
});
