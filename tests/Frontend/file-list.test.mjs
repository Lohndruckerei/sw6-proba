// Datei einer Position: genau eine Datei, neue ersetzt die alte, Vorprüfung, Zustände, uploadIds.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { GB, loadFixture, SRC } from './helpers.mjs';

const L = await import(join(SRC, 'file-list.js'));
const options = loadFixture('options');
let n = 0;
const idFn = () => `id${n++}`;

test('erste Datei: wartet auf den Upload, Typ aus der Vorprüfung', () => {
    const file = { name: 'schild.PDF', size: 1000 };
    const r = L.setFile([], file, options, { idFn });
    assert.equal(r.entries.length, 1);
    assert.equal(r.replaced, null);
    assert.equal(r.entry.status, 'queued');
    assert.equal(r.entry.meta.type, 'pdf');
    assert.equal(r.entry.file, file);
    assert.equal(L.nextQueued(r.entries), r.entry);
});

test('neue Datei ersetzt die bisherige (auch eine fertige), Liste hat nie mehr als einen Eintrag', () => {
    const first = L.setFile([], { name: 'alt.pdf', size: 10 }, options, { idFn });
    const done = L.updateEntry(first.entries, first.entry.id, { status: 'done', upload: { id: 'u1' } });
    const r = L.setFile(done, { name: 'neu.pdf', size: 20 }, options, { idFn });
    assert.deepEqual(r.entries.map((e) => e.name), ['neu.pdf']);
    assert.equal(r.replaced.name, 'alt.pdf');
    assert.equal(r.replaced.upload.id, 'u1');
});

test('abgelehnte Datei bleibt mit Grund stehen, wird nicht hochgeladen', () => {
    for (const [file, code] of [[{ name: 'brief.docx', size: 10 }, 'format'], [{ name: 'banner.pdf', size: 3 * GB }, 'tooLarge'], [{ name: 'leer.pdf', size: 0 }, 'empty']]) {
        const r = L.setFile([], file, options, { idFn });
        assert.equal(r.entry.status, 'rejected', file.name);
        assert.equal(r.entry.code, code);
        assert.equal(L.nextQueued(r.entries), null);
    }
});

test('Übernahme offener Daten: ZIP wartet auf den Upload', () => {
    const r = L.setFile([], { name: 'offene-daten.zip', size: 73400320 }, options, { dataOption: 'takeover', idFn });
    assert.equal(r.entry.status, 'queued');
    assert.equal(r.entry.meta.type, 'zip');
});

test('uploadIds nur für fertige Uploads; Prozent ganzzahlig, fertig = 100', () => {
    const r = L.setFile([], { name: 'a.pdf', size: 200 }, options, { idFn });
    assert.deepEqual(L.uploadIds(r.entries), []);
    const up = L.updateEntry(r.entries, r.entry.id, { status: 'uploading', loaded: 99 });
    assert.equal(L.percent(up[0]), 49);
    const done = L.updateEntry(up, r.entry.id, { status: 'done', upload: { id: 'u9' } });
    assert.deepEqual(L.uploadIds(done), ['u9']);
    assert.equal(L.percent(done[0]), 100);
    assert.deepEqual(L.removeEntry(done, r.entry.id), []);
});

test('nach Neuladen: Datei aus /cart/artwork mit Prüfergebnis und ihren Bestätigungen', () => {
    const upload = { ...loadFixture('upload/pdf-ohne-beschnitt-rgb'), id: 'u1' };
    const e = L.uploadedEntry(upload, [{ uploadId: 'u1', key: 'color.space' }, { uploadId: 'anders', key: 'x' }], { idFn });
    assert.equal(e.status, 'done');
    assert.equal(e.name, upload.fileName);
    assert.equal(e.loaded, upload.size);
    assert.deepEqual(e.acks, ['color.space']);
    assert.deepEqual(L.uploadIds([e]), ['u1']);
    assert.equal(L.percent(e), 100);
});

