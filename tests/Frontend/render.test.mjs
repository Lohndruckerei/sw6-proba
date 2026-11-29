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
    assert.equal(R.formatList(ctx().formats, t), 'PDF (empfohlen), AI, EPS, JPG, TIFF, PNG, PSD');
    assert.equal(R.formatList(ctx('takeover').formats, t, { takeover: true }), 'ZIP, INDD, IDML, CDR, SVG, DOCX, PPTX');
});

test('Gerüst: Dateifeld mit accept und multiple, Live-Region, Hinweis offene Daten nur bei takeover, Testbetrieb sichtbar', () => {
    const html = R.renderShell({ ...ctx(), fake: true, inputId: 'x' });
    assert.match(html, /accept="\.pdf,\.ai,/);
    assert.match(html, /multiple/);
    assert.match(html, /aria-live="polite"/);
    assert.match(html, /bis 2 GB je Datei/);
    assert.doesNotMatch(html, /offener Daten/);
    assert.match(html, /Testbetrieb/);
    const tk = R.renderShell({ ...ctx('takeover'), inputId: 'x' });
    assert.match(tk, /\.zip/);
    assert.match(tk, /Für die Übernahme offener Daten zusätzlich: ZIP/);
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

test('bereite Datei: Symbol und Text, Entfernen mit Dateiname; Namen werden escaped', () => {
    const html = R.renderItem({ id: 'b', name: '<img src=x>.pdf', size: 1024, status: 'ready', code: null }, ctx());
    assert.match(html, /✓/);
    assert.match(html, /Bereit zum Hochladen/);
    assert.match(html, /aria-label="&lt;img src=x&gt;\.pdf entfernen"/);
    assert.doesNotMatch(html, /<img/);
});

test('jeder Ablehnungsgrund hat einen eigenen Text', () => {
    for (const code of ['format', 'empty', 'duplicate', 'tooLarge']) {
        const msg = R.rejectMessage({ code }, ctx());
        assert.ok(msg && !msg.startsWith('error.'), code);
        assert.notEqual(msg, t('error.generic'));
    }
});
