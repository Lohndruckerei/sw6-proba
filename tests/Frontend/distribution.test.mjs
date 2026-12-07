// Aufteilung mehrseitiger Daten und Fragen zu den Seiten (F7, M1–M5, Q6).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadSnippets, readSource, SRC } from './helpers.mjs';

const D = await import(join(SRC, 'distribution.js'));
const RP = await import(join(SRC, 'render-pages.js'));
const L = await import(join(SRC, 'file-list.js'));
const U = await import(join(SRC, 'uploader.js'));
const R = await import(join(SRC, 'render.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const de = flatten(loadSnippets('de-DE').ldProba.upload);
const en = flatten(loadSnippets('en-GB').ldProba.upload);
const ctx = { t: R.translator(de), locale: 'de-DE' };
const drei = fx.uploads.dreiSeiten;
const flyer = fx.uploads.beidseitigEineSeite;
const fakeFile = (name, size = 1024) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a }) });

test('wann aufteilen, wann fragen: even/manual mit mehreren Seiten; ask mit Antworten', () => {
    assert.equal(D.needsDistribution(drei.pages), true);
    assert.equal(D.needsDistribution(fx.uploads.pdfOk.pages), false, 'match');
    assert.equal(D.needsDistribution({ mode: 'manual', total: 1 }), false);
    assert.equal(D.pagesQuestion(drei.pages), null);
    assert.equal(D.pagesQuestion(flyer.pages).key, 'pages.sides');
});

test('Zeilen: Vorschlag 3 × 10, gespeicherte Aufteilung geht vor, fehlende Seiten leer bzw. 0', () => {
    assert.deepEqual(D.distributionRows(drei).map((r) => [r.page, r.quantity]), [[1, 10], [2, 10], [3, 10]]);
    const saved = [{ uploadId: drei.id, page: 1, quantity: 20 }, { uploadId: drei.id, page: 3, quantity: 10 }];
    assert.deepEqual(D.distributionRows(drei, saved).map((r) => [r.page, r.quantity]), [[1, 20], [2, 0], [3, 10]]);
    const manual = { ...drei, pages: { ...drei.pages, mode: 'manual', suggestion: [] } };
    assert.deepEqual(D.distributionRows(manual).map((r) => r.quantity), [null, null, null]);
});

test('Eingabe und Summe: nur ganze Zahlen ≥ 0; Summe muss die Stückzahl ergeben', () => {
    assert.equal(D.parseQuantity(' 12 '), 12);
    assert.equal(D.parseQuantity('-1'), null);
    assert.equal(D.parseQuantity('1,5'), null);
    assert.equal(D.parseQuantity(''), null);
    assert.deepEqual(D.distributionStatus([{ quantity: 10 }, { quantity: 19 }, { quantity: 1 }], 30), { sum: 30, quantity: 30, diff: 0, empty: false, valid: true });
    assert.equal(D.distributionStatus([{ quantity: 10 }, { quantity: null }], 30).valid, false);
    assert.equal(D.distributionStatus([{ quantity: 40 }], 30).diff, -10);
    assert.deepEqual(D.distributionPayload('u', [{ page: 1, quantity: 5 }, { page: 2, quantity: null }]), [{ uploadId: 'u', page: 1, quantity: 5 }, { uploadId: 'u', page: 2, quantity: 0 }]);
});

test('Anzeige Aufteilung: Erklärung, Felder je Seite mit Label, Summe mit Symbol + Text, Speichern nur bei passender Summe', () => {
    const entry = { id: 'e', status: 'done', upload: drei, ...L.pagesState(drei) };
    const html = RP.renderPages(entry, ctx);
    assert.match(html, /Ihre Datei hat 3 Seiten\. Wir drucken jede Seite 10-mal \(zusammen 30 Stück\)/);
    assert.equal((html.match(/data-lp-dist-qty/g) || []).length, 3);
    assert.match(html, /<label for="lp-dist-e-2">Seite 2<\/label>/);
    assert.match(html, /✓<\/span> Summe 30 von 30 Stück – passt\./);
    assert.match(html, /data-lp-dist-save="e">Aufteilung speichern</);
    const wrong = { ...entry, distRows: [{ page: 1, quantity: 10 }, { page: 2, quantity: 10 }, { page: 3, quantity: 5 }] };
    const w = RP.renderPages(wrong, ctx);
    assert.match(w, /es fehlen noch 5/);
    assert.match(w, /data-lp-dist-save="e" disabled/);
    const saved = RP.renderPages({ ...entry, distSaved: entry.distRows }, ctx);
    assert.match(saved, /data-lp-dist-save="e" disabled/);
    assert.match(saved, /data-lp-dist-saved>/);
    assert.equal(RP.renderPages(entry, { ...ctx, pagesDisabled: true }), '', 'Link-Seite');
});

test('Anzeige Frage: Antworten als Radiogruppe, offene Frage mit Hinweis, „Rückseite hochladen“ mit Anleitung', () => {
    const entry = { id: 'f', status: 'done', upload: flyer, ...L.pagesState(flyer) };
    const html = RP.renderPages(entry, ctx);
    assert.match(html, /<legend class="lp-pages__legend">Wie sollen wir die Rückseite drucken\?<\/legend>/);
    assert.equal((html.match(/type="radio"/g) || []).length, 3);
    assert.match(html, /vorher können Sie nicht bestellen/);
    assert.doesNotMatch(html, /data-lp-dist-qty/, 'eine Seite: keine Aufteilung');
    const more = RP.renderPages({ ...entry, answer: 'upload_more' }, ctx);
    assert.match(more, /value="upload_more" data-lp-answer="f" checked/);
    assert.match(more, /„Andere Datei wählen“/);
    assert.doesNotMatch(more, /vorher können Sie nicht bestellen/);
    assert.match(RP.renderPages(entry, { ...ctx, linkPage: true }), /vorher können Sie die neuen Daten nicht senden/, 'Link-Seite: schon bestellt');
});

test('Stand nach Neuladen aus /cart/artwork und Payload für PATCH', () => {
    const e = L.uploadedEntry({ ...flyer, id: 'u1' }, [], { answers: [{ uploadId: 'u1', key: 'pages.sides', answer: 'back_blank' }] });
    assert.equal(e.answer, 'back_blank');
    assert.deepEqual(L.answersPayload([e]), [{ uploadId: 'u1', key: 'pages.sides', answer: 'back_blank' }]);
    const d = L.uploadedEntry({ ...drei, id: 'u2' }, [], { distribution: [{ uploadId: 'u2', page: 1, quantity: 30 }] });
    assert.deepEqual(d.distSaved.map((r) => r.quantity), [30, 0, 0]);
});

test('Testbetrieb: falsche Summe → 422 wie im Backend; Antwort hebt die Bestellsperre auf', async () => {
    const client = new FakeClient({ fixtures: fx });
    const { uploadId } = await U.uploadFile(client, fakeFile('aufkleber-3-seiten.pdf'));
    await assert.rejects(client.updateLineItemArtwork('li', { delivery: 'upload', uploadIds: [uploadId], distribution: [{ uploadId, page: 1, quantity: 5 }] }),
        (e) => e.code === 'PROBA__DISTRIBUTION_SUM' && /5 Stück, bestellt sind 30/.test(e.errors[0].detail));
    await client.updateLineItemArtwork('li', { delivery: 'upload', uploadIds: [uploadId], distribution: [{ uploadId, page: 1, quantity: 30 }] });
    const flyerUp = await U.uploadFile(client, fakeFile('flyer-4-4.pdf'));
    await client.updateLineItemArtwork('fl', { delivery: 'upload', uploadIds: [flyerUp.uploadId] });
    assert.equal((await client.cartArtwork()).canOrder, false);
    await client.updateLineItemArtwork('fl', { answers: [{ uploadId: flyerUp.uploadId, key: 'pages.sides', answer: 'back_blank' }] });
    assert.equal((await client.cartArtwork()).canOrder, true);
});

test('Texte: alle pages.*-Schlüssel in beiden Sprachen und im Twig-Template', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-proba/upload.html.twig');
    for (const k of Object.keys(de).filter((k) => k.startsWith('pages.'))) {
        assert.ok(en[k], `en ${k}`);
        assert.match(twig, new RegExp(`'${k.replace('.', '\\.')}'`), k);
    }
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/render-pages.js') + readSource('src/Resources/app/storefront/src/ld-proba-upload/upload.plugin.js');
    for (const m of src.matchAll(/'(pages\.[a-zA-Z]+)'/g)) assert.ok(de[m[1]], m[1]);
});

test('beidseitig (4/4): Seite 1+2, 3+4 je ein Motiv, aufgeteilt nur auf die Vorderseiten, Summe = Stückzahl', () => {
    const pages = { total: 4, quantity: 10, sides: 2, mode: 'even', suggestion: [{ uploadId: 'u', page: 1, quantity: 5 }, { uploadId: 'u', page: 3, quantity: 5 }] };
    const upload = { id: 'u', pages, pageCount: 4 };
    assert.deepEqual(D.motifsOf(pages, 4), [{ motif: 1, page: 1, back: 2 }, { motif: 2, page: 3, back: 4 }]);
    assert.deepEqual(D.motifsOf(pages, 3).at(-1), { motif: 2, page: 3, back: null }, 'ungerade: letzte Rückseite fehlt');
    assert.equal(D.needsDistribution(pages), true);
    assert.equal(D.needsDistribution({ ...pages, total: 2 }), false, 'ein Motiv: nichts aufzuteilen');
    const rows = D.distributionRows(upload);
    assert.deepEqual(rows.map((r) => [r.page, r.back, r.quantity]), [[1, 2, 5], [3, 4, 5]]);
    assert.equal(D.distributionStatus(rows, 10).valid, true);
    assert.deepEqual(D.distributionPayload('u', rows), [{ uploadId: 'u', page: 1, quantity: 5 }, { uploadId: 'u', page: 3, quantity: 5 }]);
    const html = RP.renderPages({ id: 'e', status: 'done', upload, ...L.pagesState(upload) }, ctx);
    assert.match(html, /4 Seiten, also 2 Motive mit Vorder- und Rückseite\. Wir drucken jedes Motiv 5-mal \(zusammen 10 Stück\)/);
    assert.match(html, /<label for="lp-dist-e-1">Motiv 1 \(Seite 1 \+ 2\)<\/label>/);
    assert.match(html, /<label for="lp-dist-e-3">Motiv 2 \(Seite 3 \+ 4\)<\/label>/);
    assert.doesNotMatch(html, /data-lp-dist-page="2"/);
    assert.match(html, /Summe 10 von 10 Stück – passt/);
});

