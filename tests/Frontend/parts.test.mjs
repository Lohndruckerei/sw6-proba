// Mehrere Dateien je Position (Store-API 0.9 (1)): Teile a, b …, Reihenfolge, Seiten fortlaufend, nur PDF, Formatvergleich.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadFixture, SRC } from './helpers.mjs';

const P = await import(join(SRC, 'parts.js'));
const R = await import(join(SRC, 'render.js'));
const base = loadFixture('options');
const options = { ...base, maxFiles: 3 };
let n = 0;
const idFn = () => `e${n++}`;
const t = R.translator({});
const done = (id, uploadId, { pages = 1, w = 1000, h = 700, type = 'pdf' } = {}) => ({
    id, name: `${uploadId}.pdf`, size: 10, status: 'done', meta: { type },
    upload: { id: uploadId, type, pageCount: pages, pageList: [{ page: 1, trimMm: { width: w, height: h } }], quickCheck: { status: 'ok', results: [] } },
});

test('maxFiles: fehlt = 1, sonst die Einstellung (höchstens 26)', () => {
    assert.equal(P.maxFilesOf({}), 1);
    assert.equal(P.maxFilesOf({ maxFiles: 4 }), 4);
    assert.equal(P.maxFilesOf({ maxFiles: 0 }), 1);
    assert.equal(P.maxFilesOf({ maxFiles: 99 }), 26);
    assert.equal(P.maxFilesOf(loadFixture('options')), P.maxFilesOf(base));
});

test('Teile a, b … und Seiten fortlaufend über die Teile', () => {
    const entries = [done('x', 'u1', { pages: 3 }), { id: 'r', status: 'rejected' }, done('y', 'u2', { pages: 2 }), { id: 'q', status: 'queued' }];
    const parts = P.partsOf(entries);
    assert.deepEqual(parts.map((p) => [p.key, p.label, p.pageOffset, p.firstPage, p.lastPage]), [
        ['a', 'A', 0, 1, 3], ['b', 'B', 3, 4, 5], ['c', 'C', 5, 6, 6],
    ]);
    assert.equal(P.partOf(entries, 'y').key, 'b');
    assert.equal(P.partOf([done('x', 'u1')], 'x'), null, 'eine Datei: kein Teil');
});

test('Dateien anhängen bis maxFiles, Rest wird nicht übernommen', () => {
    const files = ['a.pdf', 'b.pdf', 'c.pdf', 'd.pdf'].map((name) => ({ name, size: 100 }));
    const r = P.addFiles([], files, options, { idFn });
    assert.deepEqual(r.entries.map((e) => [e.name, e.status]), [['a.pdf', 'queued'], ['b.pdf', 'queued'], ['c.pdf', 'queued']]);
    assert.equal(r.tooMany, 1);
    assert.equal(r.added.length, 3);
});

test('mehrere Teile nur als PDF: neue JPG wird abgelehnt, eine einzelne JPG bleibt erlaubt', () => {
    const one = P.addFiles([], [{ name: 'foto.jpg', size: 10 }], options, { idFn });
    assert.equal(one.entries[0].status, 'queued');
    const two = P.addFiles([done('x', 'u1')], [{ name: 'foto.jpg', size: 10 }], options, { idFn });
    assert.equal(two.entries[1].status, 'rejected');
    assert.equal(two.entries[1].code, 'partsPdfOnly');
    const after = P.addFiles(one.entries, [{ name: 'b.pdf', size: 10 }], options, { idFn });
    assert.equal(after.entries[1].code, 'partsPdfOnly', 'schon ein Teil ist kein PDF');
    const msg = R.rejectMessage({ code: 'partsPdfOnly' }, { formats: [], options, t, locale: 'de-DE' });
    assert.equal(msg, 'error.partsPdfOnly');
});

test('abgelehnte Dateien zählen nicht als Teil', () => {
    const r = P.addFiles([{ id: 'r', status: 'rejected' }, done('x', 'u1'), done('y', 'u2')], [{ name: 'c.pdf', size: 1 }], options, { idFn });
    assert.equal(r.tooMany, 0);
    assert.equal(P.partsOf(r.entries).length, 3);
});

test('unterbrochener Upload derselben Datei geht an seiner Stelle weiter', () => {
    const resume = { uploadId: 'u9', name: 'b.pdf', size: 10 };
    const list = [done('x', 'u1'), { id: 'i', name: 'b.pdf', size: 10, status: 'interrupted', resume, uploadId: 'u9', loaded: 5 }];
    const r = P.addFiles(list, [{ name: 'b.pdf', size: 10 }], options, { idFn, sameFile: (s, f) => s.name === f.name });
    assert.equal(r.entries.length, 2);
    assert.equal(r.entries[1].id, 'i');
    assert.equal(r.entries[1].status, 'queued');
    assert.equal(r.entries[1].uploadId, 'u9');
});

test('Teile sortieren: nach oben/unten, Ränder bleiben', () => {
    const list = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];
    assert.deepEqual(P.moveEntry(list, 'b', -1).map((e) => e.id), ['b', 'a', 'c']);
    assert.deepEqual(P.moveEntry(list, 'b', 1).map((e) => e.id), ['a', 'c', 'b']);
    assert.equal(P.moveEntry(list, 'a', -1), list);
    assert.equal(P.moveEntry(list, 'c', 1), list);
});

test('files.size_mismatch am abweichenden Teil, gedreht gilt als gleich, Toleranz 1 mm', () => {
    const list = [done('x', 'u1'), done('y', 'u2', { w: 700.5, h: 1000 }), done('z', 'u3', { w: 500, h: 500 })];
    const m = P.sizeMismatches(list);
    assert.deepEqual(m.map((x) => [x.id, x.key]), [['z', 'c']]);
    const applied = P.applySizeCheck(list, t);
    const r = applied[2].upload.quickCheck.results.find((x) => x.key === 'files.size_mismatch');
    assert.equal(r.status, 'error');
    assert.equal(applied[2].upload.quickCheck.status, 'error');
    assert.equal(applied[0].upload.quickCheck.results.length, 0);
    // Teil entfernt: Fehler fällt wieder weg, Gesamtstand neu
    const back = P.applySizeCheck([applied[0], applied[2]].map((e, i) => (i === 1 ? { ...e, upload: { ...e.upload, pageList: applied[0].upload.pageList } } : e)), t);
    assert.equal(back[1].upload.quickCheck.results.length, 0);
    assert.equal(back[1].upload.quickCheck.status, 'ok');
});

test('Ergebnis vom Backend hat Vorrang (Wortlaut), Fehlercodes beim Anhängen', () => {
    const list = [done('x', 'u1'), done('y', 'u2', { w: 500, h: 500 })];
    const server = P.serverSizeResults({ uploads: [{ id: 'u2', quickCheck: { results: [{ key: 'files.size_mismatch', status: 'error', message: 'Datei B …' }] } }] });
    const applied = P.applySizeCheck(list, t, server);
    assert.equal(applied[1].upload.quickCheck.results[0].message, 'Datei B …');
    assert.equal(P.partErrorKey({ code: 'PROBA__TOO_MANY_FILES' }), 'error.tooMany');
    assert.equal(P.partErrorKey({ errors: [{ code: 'PROBA__PARTS_PDF_ONLY' }] }), 'error.partsPdfOnly');
    assert.equal(P.partErrorKey({ code: 'PROBA__OTHER' }), null);
});

test('Aufteilung über die Teile: Zeilen je uploadId + Seite des Teils, Anzeige fortlaufend', () => {
    const list = [done('x', 'u1', { pages: 2 }), done('y', 'u2', { pages: 1 })];
    const pages = { total: 3, quantity: 30, sides: 1, mode: 'even', suggestion: [
        { uploadId: 'u1', page: 1, quantity: 10 }, { uploadId: 'u1', page: 2, quantity: 10 }, { uploadId: 'u2', page: 1, quantity: 10 }] };
    const rows = P.partsDistributionRows(list, pages);
    assert.deepEqual(rows.map((r) => [r.uploadId, r.page, r.globalPage, r.part, r.quantity]), [
        ['u1', 1, 1, 'A', 10], ['u1', 2, 2, 'A', 10], ['u2', 1, 3, 'B', 10]]);
    assert.ok(P.needsPartsDistribution(pages, rows));
    assert.deepEqual(P.partsDistributionPayload(rows)[2], { uploadId: 'u2', page: 1, quantity: 10 });
    // gespeicherte Aufteilung vor Vorschlag; fehlende Zeile = 0
    const saved = P.partsDistributionRows(list, pages, [{ uploadId: 'u1', page: 1, quantity: 30 }]);
    assert.deepEqual(saved.map((r) => r.quantity), [30, 0, 0]);
});

test('beidseitig über Teile: Vorderseiten 1, 3 … je Teil, Rückseite im selben Teil', () => {
    const list = [done('x', 'u1', { pages: 4 }), done('y', 'u2', { pages: 2 })];
    const rows = P.partsDistributionRows(list, { sides: 2, mode: 'manual', quantity: 9, suggestion: [] });
    assert.deepEqual(rows.map((r) => [r.uploadId, r.page, r.back, r.globalPage, r.globalBack]), [
        ['u1', 1, 2, 1, 2], ['u1', 3, 4, 3, 4], ['u2', 1, 2, 5, 6]]);
    assert.equal(P.needsPartsDistribution({ mode: 'match' }, rows), false);
});

test('cart/artwork items[].parts: Uploads in der Reihenfolge der Teile, ohne parts wie geliefert', () => {
    const uploads = [{ id: 'u2' }, { id: 'u1' }, { id: 'u3' }];
    const item = { uploads, parts: [
        { uploadId: 'u1', key: 'a', fileName: 'vorne.pdf', pageCount: 1, pageOffset: 0 },
        { uploadId: 'u2', key: 'b', fileName: 'hinten.pdf', pageCount: 1, pageOffset: 1 }] };
    assert.deepEqual(P.uploadsInPartOrder(item).map((u) => u.id), ['u1', 'u2', 'u3']);
    assert.deepEqual(P.uploadsInPartOrder({ uploads, parts: null }).map((u) => u.id), ['u2', 'u1', 'u3']);
});

test('Anzeige: Datei A · Seiten, Sortierknöpfe am Rand gesperrt, mehrere Dateien wählbar', () => {
    const entries = [done('x', 'u1', { pages: 2 }), done('y', 'u2', { pages: 1 })];
    const parts = P.partsOf(entries);
    const ctx = { t, locale: 'de-DE', options, formats: [], partCount: 2, multiPart: true };
    const html = R.renderItem(entries[0], { ...ctx, part: parts[0] });
    assert.match(html, /parts\.file · parts\.pages/);
    assert.match(html, /data-lp-move="x" data-lp-move-dir="-1"[^>]*disabled/);
    assert.doesNotMatch(html, /data-lp-move="x" data-lp-move-dir="1"[^>]*disabled/);
    const single = R.renderItem(entries[0], { ...ctx, partCount: 1, part: null });
    assert.doesNotMatch(single, /data-lp-move/);
    const shell = R.renderShell({ formats: [], options, t, locale: 'de-DE', inputId: 'i' });
    assert.match(shell, / multiple data-lp-input/);
    assert.match(shell, />\s*multi\s*</);
    assert.doesNotMatch(R.renderShell({ formats: [], options: base, t, locale: 'de-DE', inputId: 'i' }), / multiple /);
});
