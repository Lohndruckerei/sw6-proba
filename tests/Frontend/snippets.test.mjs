// Texte: de-DE und en-GB vollständig, jeder im JS benutzte Schlüssel übersetzt und im Twig-Template durchgereicht.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { flatten, loadSnippets, readSource } from './helpers.mjs';

const de = flatten(loadSnippets('de-DE'));
const en = flatten(loadSnippets('en-GB'));
const twig = readSource('src/Resources/views/storefront/component/ld-proba/upload.html.twig');
const twigKeys = [...twig.match(/lpTextKeys = \[([\s\S]*?)\]/)[1].matchAll(/'([^']+)'/g)].map((m) => m[1]);

function usedKeys() {
    const keys = new Set();
    for (const file of ['render.js', 'render-check.js', 'render-delivery.js', 'upload.plugin.js']) {
        const src = readSource(`src/Resources/app/storefront/src/ld-proba-upload/${file}`);
        for (const m of src.matchAll(/\bt\(\s*'([a-zA-Z.]+)'/g)) keys.add(m[1]);
    }
    return keys;
}

test('de-DE und en-GB haben dieselben Schlüssel, keiner ist leer', () => {
    assert.deepEqual(Object.keys(de).sort(), Object.keys(en).sort());
    for (const [k, v] of [...Object.entries(de), ...Object.entries(en)]) assert.ok(String(v).trim().length > 0, `leer: ${k}`);
});

test('jeder im JS benutzte Schlüssel ist übersetzt und wird vom Twig-Template übergeben', () => {
    const used = usedKeys();
    assert.ok(used.size > 10);
    for (const k of used) {
        assert.ok(`ldProba.upload.${k}` in de, `fehlt in Snippets: ${k}`);
        assert.ok(twigKeys.includes(k), `fehlt in lpTextKeys: ${k}`);
    }
});

test('Twig übergibt nur vorhandene Schlüssel', () => {
    for (const k of twigKeys) assert.ok(`ldProba.upload.${k}` in de, `unbekannt: ${k}`);
});
