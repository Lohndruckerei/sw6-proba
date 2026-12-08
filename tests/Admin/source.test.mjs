// Quelltext-Prüfungen des Arbeitsplatzes (ohne Browser): Akte 0.13, P1, Ü1 sind verdrahtet.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { importAdmin, readSource } from './helpers.mjs';

const file = readSource('module/ld-proba/component/lp-artwork-file/index.js');
const page = readSource('module/ld-proba/page/lp-workspace-page/index.js');
const actions = readSource('module/ld-proba/component/lp-artwork-actions/index.js');
const moduleIndex = readSource('module/ld-proba/index.js');
const api = readSource('module/ld-proba/api.js');

test('Akte: Grundnummer, beide Dateinamen, Zeitpunkte, Teile, Übergabe-Modus, Sprung-Baustein', () => {
    for (const needle of ['artwork.baseNumber', 'file.internalName', 'file.fileName', 'file.checkedAt', 'file.approvedAt',
        'file.handedOverAt', 'parts(file)', 'partUrl(file, part)', 'fileMode(handover)', '<lp-workplace-jump',
        ':order-id="artwork.order.id"', ':line-item-id="artwork.lineItem.id"', 'ruleHint(item.ruleKey)']) {
        assert.ok(file.includes(needle), needle);
    }
});

test('Download hängt download=1 auch an Adressen mit ?part= an', () => {
    assert.match(api, /includes\('\?'\) \? '&' : '\?'/);
});

test('P1: Aktionen melden die Aktion, die Seite springt danach weiter', () => {
    assert.match(actions, /\$emit\('done', artwork, action\)/);
    assert.match(file, /@done="\(next, action\) => \$emit\('update', next, action\)"/);
    assert.match(page, /AUTO_NEXT_ACTIONS\.includes\(action\)/);
    assert.match(page, /openNext\(artwork\.artworkId\)/);
    assert.match(page, /autoNext\.doneTitle/);
    assert.match(page, /@loaded="queueIds = \$event\.ids/);
});

test('Ü1: Route der Vorlage #/ld-proba/proba führt auf den Arbeitsplatz und bleibt für Arbeitsplatz-Benutzer offen', async () => {
    assert.match(moduleIndex, /path: '\/ld-proba\/proba',\s*coreRoute: true/);
    assert.match(moduleIndex, /routes: \[JUMP_ROUTE\]/);
    const C = await importAdmin('module/ld-proba/constants.js');
    assert.equal(C.JUMP_ROUTE, 'ld.proba.jump');
    const D = await importAdmin('ld-admin-design/constants.js');
    const proba = D.WORKPLACES.find((place) => place.key === 'proba');
    assert.equal(proba.target({ orderId: 'o' }).path, '/ld-proba/proba');
    assert.match(page, /repository\.searchIds/);
    assert.match(page, /Criteria\.equals\('orderLineItemId', lineItemId\)/);
});

test('neue Regel-Schlüssel für Textbausteine', async () => {
    const C = await importAdmin('module/ld-proba/constants.js');
    for (const key of ['files.merge', 'files.parts_pdf_only', 'files.size_mismatch', 'white.missing']) {
        assert.ok(C.RULE_KEYS.includes(key), key);
    }
});
