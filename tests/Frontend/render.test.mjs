// HTML des Bausteins: Formatliste, Fehlertexte, Escaping, Status mit Symbol + Text.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, GB, loadFixture, loadSnippets, SRC } from './helpers.mjs';

const R = await import(join(SRC, 'render.js'));
const V = await import(join(SRC, 'validate.js'));
const options = loadFixture('options');
const t = R.translator(flatten(loadSnippets('de-DE').ldProba.upload));
const ctx = (dataOption = null) => ({ formats: V.allowedFormats(options, { dataOption }), options, t, locale: 'de-DE' });

test('Formatliste für Kunden: PDF empfohlen, offene Daten mit allen Endungen', () => {
    assert.equal(R.formatList(ctx().formats, t), 'PDF (empfohlen), AI, EPS, JPG, TIFF, PNG, PSD, ZIP');
    assert.equal(R.formatList(ctx('takeover').formats, t, { takeover: true }), 'INDD, IDML, CDR, SVG, DOCX, PPTX');
});

test('Gerüst: Dateifeld mit accept für eine Datei, Live-Region, Hinweis offene Daten nur bei takeover, Testbetrieb sichtbar', () => {
    const html = R.renderShell({ ...ctx(), fake: true, inputId: 'x' });
    assert.match(html, /accept="\.pdf,\.ai,/);
    assert.doesNotMatch(html, /multiple/);
    assert.match(html, /aria-live="polite"/);
    assert.match(html, /bis 2 GB/);
    assert.match(html, /Eine Datei je Position\. Mehrere Seiten oder Motive bitte in einer mehrseitigen PDF/);
    assert.match(html, /data-lp-notice hidden/);
    assert.doesNotMatch(html, /offener Daten/);
    assert.match(html, /Testbetrieb/);
    const tk = R.renderShell({ ...ctx('takeover'), dataOption: 'takeover', inputId: 'x' });
    assert.match(tk, /\.indd/);
    assert.match(tk, /Übernahme offener Daten: Wir prüfen Ihre Datei nicht automatisch/);
    assert.match(tk, /Zusätzlich erlaubt: INDD, IDML/);
    assert.doesNotMatch(tk, /Testbetrieb/);
});

test('zu große Datei: Text mit Grenze, Mailadresse und Hinweis zur Bestellnummer', () => {
    const html = R.renderItem({ id: 'a', name: 'banner.pdf', size: 3 * GB, status: 'rejected', code: 'tooLarge' }, ctx());
    assert.match(html, /größer als 2 GB/);
    assert.match(html, /daten@lohndruckerei\.eu/);
    assert.match(html, /Bestellnummer/);
    assert.match(html, /✕/);
    assert.match(html, /Nicht möglich:/);
});

test('Zustände: Symbol und Text je Status, Fortschritt nur beim Hochladen, Knöpfe passend', () => {
    const base = { id: 'b', name: 'schild.pdf', size: 70 * 1024 * 1024, code: null, meta: {}, loaded: 0 };
    const queued = R.renderItem({ ...base, status: 'queued' }, ctx());
    assert.match(queued, /Wartet auf den Upload/);
    assert.match(queued, />Entfernen</);
    assert.doesNotMatch(queued, /data-lp-progress/);

    const up = R.renderItem({ ...base, status: 'uploading', loaded: 32 * 1024 * 1024 }, ctx());
    assert.match(up, /role="progressbar"[^>]*aria-valuenow="45"/);
    assert.match(up, /width: 45%/);
    assert.match(up, /45 % · 32 MB von 70 MB/);
    assert.match(up, />Abbrechen</);
    assert.match(up, /aria-label="Upload von schild\.pdf abbrechen"/);

    const done = R.renderItem({ ...base, status: 'done', upload: { id: 'x' } }, ctx());
    assert.match(done, /✓/);
    assert.match(done, /Hochgeladen/);

    const failed = R.renderItem({ ...base, status: 'failed', code: 'network' }, ctx());
    assert.match(failed, /Upload fehlgeschlagen:/);
    assert.match(failed, /Verbindung wurde unterbrochen/);
    assert.match(failed, /data-lp-retry="b"/);
    assert.match(R.renderItem({ ...base, status: 'failed', code: 'server', meta: { detail: 'Speicher voll' } }, ctx()), /Speicher voll/);
});

test('Dateinamen werden escaped', () => {
    const html = R.renderItem({ id: 'b', name: '<img src=x>.pdf', size: 1024, status: 'queued', code: null, loaded: 0 }, ctx());
    assert.match(html, /aria-label="&lt;img src=x&gt;\.pdf entfernen"/);
    assert.doesNotMatch(html, /<img/);
});

test('jeder Ablehnungsgrund hat einen eigenen Text', () => {
    for (const code of ['format', 'empty', 'tooLarge', 'network', 'server']) {
        const msg = R.rejectMessage({ code }, ctx());
        assert.ok(msg && !msg.startsWith('error.'), code);
        assert.notEqual(msg, t('error.generic'));
    }
});

test('Ablage: Strich-Icon statt Zeichen, Ladefläche in voller Höhe (Theme 04.12.)', () => {
    assert.match(R.UPLOAD_ICON, /^<svg[^>]*stroke="currentColor"[^>]*aria-hidden="true"/);
    const load = R.renderLoading((k) => k);
    assert.match(load, /class="lp-upload__drop lp-upload__drop--loading" aria-busy="true"/);
    assert.match(load, /lp-upload__loading">loading</);
});
