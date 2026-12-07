// Tempo: Testbetrieb-Code (FakeClient, Beispielfälle) darf nicht statisch in den Shop-Bausteinen stecken,
// sondern nur per dynamischem Import nachgeladen werden (eigener Chunk, nur bei fake: true).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync } from 'node:fs';
import { readSource } from './helpers.mjs';

const DIR = 'src/Resources/app/storefront/src/ld-proba-upload';
const files = readdirSync(new URL('../../' + DIR, import.meta.url)).filter((f) => f.endsWith('.js') && !f.startsWith('fake-'));

test('kein statischer Import von fake-client.js oder fake-fixtures.js im Shop-Code', () => {
    for (const f of files) {
        const src = readSource(`${DIR}/${f}`);
        assert.doesNotMatch(src, /^import[^;]*['"]\.\/fake-(client|fixtures)\.js['"]/m, f);
    }
});

test('api-client.js enthält keinen Testbetrieb-Code', () => {
    const src = readSource(`${DIR}/api-client.js`);
    assert.doesNotMatch(src, /class FakeClient|FAKE_CASES|fakeFixtureFor/);
});
