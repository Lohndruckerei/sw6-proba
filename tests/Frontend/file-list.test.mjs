// Dateiliste einer Position: Hinzufügen mit Vorprüfung, Ablehnungen mit Grund, Entfernen.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { GB, loadFixture, SRC } from './helpers.mjs';

const L = await import(join(SRC, 'file-list.js'));
const options = loadFixture('options');
let n = 0;
const idFn = () => `id${n++}`;

test('gemischte Auswahl: gültige bereit, ungültige mit Grund, Reihenfolge bleibt', () => {
    const files = [{ name: 'motiv-1.pdf', size: 1000 }, { name: 'brief.docx', size: 10 }, { name: 'banner.pdf', size: 3 * GB }, { name: 'motiv-2.PDF', size: 2000 }];
    const r = L.addFiles([], files, options, { idFn });
    assert.deepEqual(r.entries.map((e) => [e.name, e.status, e.code]), [
        ['motiv-1.pdf', 'ready', null], ['brief.docx', 'rejected', 'format'], ['banner.pdf', 'rejected', 'tooLarge'], ['motiv-2.PDF', 'ready', null],
    ]);
    assert.equal(r.added.length, 2);
    assert.equal(r.rejected.length, 2);
    assert.deepEqual(L.readyEntries(r.entries).map((e) => e.name), ['motiv-1.pdf', 'motiv-2.PDF']);
    assert.equal(r.entries[0].meta.type, 'pdf');
    assert.equal(r.entries[0].file, files[0]);
});

test('Duplikat innerhalb derselben Auswahl und gegen vorhandene Liste; abgelehnte zählen nicht', () => {
    const a = { name: 'a.pdf', size: 5 };
    const first = L.addFiles([], [a, a], options, { idFn });
    assert.deepEqual(first.entries.map((e) => e.code), [null, 'duplicate']);
    const second = L.addFiles(first.entries, [{ name: 'a.pdf', size: 5 }], options, { idFn });
    assert.equal(second.rejected[0].code, 'duplicate');
    const big = L.addFiles([], [{ name: 'x.pdf', size: 3 * GB }], options, { idFn });
    assert.equal(L.addFiles(big.entries, [{ name: 'x.pdf', size: 3 * GB }], options, { idFn }).rejected[0].code, 'tooLarge');
});

test('Entfernen lässt die alte Liste unverändert', () => {
    const r = L.addFiles([], [{ name: 'a.pdf', size: 1 }, { name: 'b.pdf', size: 1 }], options, { idFn });
    const after = L.removeEntry(r.entries, r.entries[0].id);
    assert.deepEqual(after.map((e) => e.name), ['b.pdf']);
    assert.equal(r.entries.length, 2);
});

test('Übernahme offener Daten: ZIP bereit', () => {
    const r = L.addFiles([], [{ name: 'offene-daten.zip', size: 73400320 }], options, { dataOption: 'takeover', idFn });
    assert.equal(r.entries[0].status, 'ready');
    assert.equal(r.entries[0].meta.type, 'zip');
});
