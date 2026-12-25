// Kompakte Zeile im Warenkorb (compact.js): Ergebnis in einem Wort, offene Punkte aufgeklappt, Zeile ohne Datei.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadFixture, SRC } from './helpers.mjs';

const { openSections, renderNoFile, verdict } = await import(join(SRC, 'compact.js'));
const t = (key, p = {}) => (p.count ? `${key}:${p.count}` : key);
const entry = (upload, patch = {}) => ({ id: 'e1', status: 'done', upload, acks: [], ...patch });

test('fehlerfreie Datei: geprüft, nichts offen', () => {
    const e = entry(loadFixture('upload/pdf-ok'));
    assert.deepEqual(openSections(e), []);
    assert.equal(verdict(e, { t }).text, 'row.verdict.ok');
});

test('zu bestätigender Hinweis klappt die Prüfung auf, nach dem Häkchen nicht mehr', () => {
    const upload = loadFixture('upload/pdf-ohne-beschnitt-rgb');
    const keys = upload.quickCheck.results.filter((r) => r.customerApproval).map((r) => r.key);
    assert.ok(keys.length > 0);
    assert.ok(openSections(entry(upload)).includes('check'));
    const done = entry(upload, { acks: keys });
    if (upload.quickCheck.status !== 'error') assert.ok(!openSections(done).includes('check'));
});

test('offene Schneidkontur und offene Seitenfrage werden genannt', () => {
    assert.ok(openSections(entry(loadFixture('upload/pdf-freiform-konturfarbe-unklar'))).includes('contour'));
    assert.ok(openSections(entry(loadFixture('upload/pdf-4-4-nur-vorderseite'), { answer: null, distRows: [] })).includes('pages'));
});

test('ohne Datei: fehlt, später, anderer Weg', () => {
    const missing = renderNoFile({ delivery: null, external: {} }, { t }, { confirm: true });
    assert.match(missing, /row\.missingConfirm/);
    assert.match(missing, /data-lp-send-later/);
    assert.match(missing, /data-lp-open-panel="external"/);
    assert.match(renderNoFile({ delivery: 'later', external: {} }, { t }), /data-lp-open-panel="upload"/);
    assert.equal(renderNoFile({ delivery: 'external', external: { channel: null } }, { t }), '');
});

test('Aufteilung bei zu kleiner Stückzahl bleibt eingeklappt', async () => {
    const { splitDecidable } = await import(join(SRC, 'distribution.js'));
    assert.equal(splitDecidable({ quantity: 1, total: 2 }), false);
    assert.equal(splitDecidable({ quantity: 2, total: 2 }), true);
    assert.equal(splitDecidable({ quantity: 1, total: 2, sides: 2 }), true);
});

test('Bestätigung gilt nach neuer Prüfung nur beim selben Hinweis weiter', async () => {
    const { applyQuickCheck } = await import(join(SRC, 'configurator.js'));
    const result = (message) => ({ key: 'format.size', status: 'warning', customerApproval: true, message });
    const upload = { id: 'u1', quickCheck: { results: [result('A')] } };
    const run = (message) => applyQuickCheck(upload, ['format.size'], { uploads: [{ uploadId: 'u1', status: 'warning', results: [result(message)] }] }).acks;
    assert.deepEqual(run('A'), ['format.size']);
    assert.deepEqual(run('B'), []);
});

test('„Format beibehalten“ geht an die Position, auch ohne Bestätigungspflicht', async () => {
    const { acknowledgements } = await import(join(SRC, 'quick-check.js'));
    const upload = { id: 'u1', quickCheck: { results: [{ key: 'format.size', status: 'error', customerApproval: false, message: 'A' }] } };
    assert.deepEqual(acknowledgements([{ status: 'done', upload, acks: ['format.size', 'anderes'] }]), [{ uploadId: 'u1', key: 'format.size' }]);
});
