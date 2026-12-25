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
