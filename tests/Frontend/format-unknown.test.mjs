// N27: Konfiguration nicht verpassen, und ohne Sollformat nie „Alles in Ordnung“.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadSnippets, readSource, SRC } from './helpers.mjs';

const M = await import(join(SRC, 'configuration-memory.js'));
const Q = await import(join(SRC, 'quick-check.js'));
const RC = await import(join(SRC, 'render-check.js'));
const C = await import(join(SRC, 'compact.js'));
const R = await import(join(SRC, 'render.js'));
const t = R.translator(flatten(loadSnippets('de-DE').ldProba.upload));

test('Meldung von Mensura vor dem Start des Bausteins bleibt erhalten', () => {
    const doc = new EventTarget();
    M.rememberConfigurations(doc);
    const send = (detail) => doc.dispatchEvent(Object.assign(new Event('ldMensura:configurationChange'), { detail }));
    send({ productId: 'p1', configuration: { width: 400 } });
    send({ productId: 'p1', configuration: { width: 500 } });
    assert.equal(M.rememberedConfiguration(doc, 'p1').configuration.width, 500);
    assert.equal(M.rememberedConfiguration(doc, 'p2'), null);
    assert.match(readSource('src/Resources/app/storefront/src/main.js'), /rememberConfigurations\(document\)/);
});

test('ohne Sollformat steht „noch nicht geprüft“ statt „Alles in Ordnung“', () => {
    const upload = { id: 'u1', fileName: 'a.pdf', quickCheck: { status: 'ok', results: [{ key: 'file.type', status: 'ok', message: 'PDF erkannt.' }] } };
    const marked = Q.withUnknownFormat(upload, t('check.format.unknown'));
    const entry = { id: 'e1', status: 'done', upload: marked };
    assert.equal(marked.quickCheck.status, 'not_checked');
    assert.equal(RC.checkSummary(entry, { t }), 'Das Format Ihrer Datei ist noch nicht geprüft.');
    assert.equal(C.verdict(entry, { t }).text, 'Format noch nicht geprüft');
    // mit Format-Ergebnis oder ohne Prüfung bleibt alles, wie es ist
    const checked = { quickCheck: { status: 'error', results: [{ key: 'format.size', status: 'error' }] } };
    assert.equal(Q.withUnknownFormat(checked, 'x'), checked);
    const skipped = { quickCheck: { status: 'skipped', skipped: true, results: [{ key: 'file.type', status: 'ok' }] } };
    assert.equal(Q.withUnknownFormat(skipped, 'x'), skipped);
});
