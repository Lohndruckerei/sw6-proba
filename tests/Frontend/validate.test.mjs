// Vorprüfung vor dem Hochladen (F1, U2/U5/U7) gegen die Einstellungen aus docs/contract/fixtures/options.json.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { GB, loadFixture, SRC } from './helpers.mjs';

const V = await import(join(SRC, 'validate.js'));
const options = loadFixture('options');

test('Endung: Kleinbuchstaben, letzte Endung zählt, ohne Endung leer', () => {
    assert.equal(V.extensionOf('Schild.PDF'), 'pdf');
    assert.equal(V.extensionOf('logo.final.v2.Ai'), 'ai');
    assert.equal(V.extensionOf('ohne-endung'), '');
    assert.equal(V.extensionOf('.pdf'), '');
    assert.equal(V.extensionOf('punkt.'), '');
});

test('Formate: Standard ohne offene Daten, bei takeover zusätzlich ZIP/INDD …', () => {
    const std = V.allowedFormats(options).map((f) => f.type);
    assert.deepEqual(std, ['pdf', 'ai', 'eps', 'jpg', 'tiff', 'png', 'psd']);
    const tk = V.allowedFormats(options, { dataOption: V.DATA_OPTION_TAKEOVER });
    assert.deepEqual(tk.filter((f) => f.takeover).map((f) => f.type), ['zip', 'indd', 'other']);
    assert.equal(V.allowedFormats(options, { dataOption: 'check' }).length, std.length);
    assert.equal(V.acceptAttribute(V.allowedFormats(options)), '.pdf,.ai,.eps,.jpg,.jpeg,.tif,.tiff,.png,.psd');
});

test('alle Standardformate werden angenommen, auch Großschreibung und .jpeg/.tif', () => {
    for (const name of ['a.pdf', 'b.AI', 'c.eps', 'd.jpeg', 'e.JPG', 'f.tif', 'g.tiff', 'h.png', 'i.psd']) {
        const r = V.validateFile({ name, size: 1000 }, options);
        assert.equal(r.ok, true, name);
    }
});

test('falsches Format: abgelehnt mit Endung; ZIP nur bei Übernahme offener Daten', () => {
    assert.deepEqual(V.validateFile({ name: 'brief.docx', size: 10 }, options), { ok: false, code: 'format', meta: { extension: 'docx' } });
    assert.equal(V.validateFile({ name: 'ohne', size: 10 }, options).code, 'format');
    assert.equal(V.validateFile({ name: 'daten.zip', size: 10 }, options).code, 'format');
    const r = V.validateFile({ name: 'daten.zip', size: 10 }, options, { dataOption: 'takeover' });
    assert.equal(r.ok, true);
    assert.equal(r.format.takeover, true);
    assert.equal(V.validateFile({ name: 'layout.idml', size: 10 }, options, { dataOption: 'takeover' }).ok, true);
});

test('Größe: genau 2 GB geht, 1 Byte mehr nicht (→ anderer Lieferweg), leere Datei nicht', () => {
    assert.equal(options.maxSize, 2 * GB);
    assert.equal(V.validateFile({ name: 'gross.pdf', size: 2 * GB }, options).ok, true);
    assert.deepEqual(V.validateFile({ name: 'gross.pdf', size: 2 * GB + 1 }, options), { ok: false, code: 'tooLarge', meta: { maxSize: 2 * GB, size: 2 * GB + 1 } });
    assert.equal(V.validateFile({ name: 'leer.pdf', size: 0 }, options).code, 'empty');
});

test('doppelte Datei (gleicher Name und Größe) wird erkannt', () => {
    const existing = [{ name: 'a.pdf', size: 100 }];
    assert.equal(V.validateFile({ name: 'a.pdf', size: 100 }, options, { existing }).code, 'duplicate');
    assert.equal(V.validateFile({ name: 'a.pdf', size: 101 }, options, { existing }).ok, true);
});

test('Größe lesbar für Kunden', () => {
    assert.equal(V.formatBytes(2 * GB), '2 GB');
    assert.equal(V.formatBytes(5242880), '5 MB');
    assert.equal(V.formatBytes(73400320), '70 MB');
    assert.equal(V.formatBytes(1536, 'de-DE'), '1,5 KB');
    assert.equal(V.formatBytes(1536, 'en-GB'), '1.5 KB');
    assert.equal(V.formatBytes(500), '500 B');
});
