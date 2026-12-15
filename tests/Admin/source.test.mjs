// Quelltext-Prüfungen des Arbeitsplatzes (ohne Browser): Akte 0.13, P1, Ü1 sind verdrahtet.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { importAdmin, readSource } from './helpers.mjs';

const file = readSource('module/ld-proba/component/lp-artwork-file/index.js');
const page = readSource('module/ld-proba/page/lp-workspace-page/index.js');
const actions = readSource('module/ld-proba/component/lp-artwork-actions/index.js');
const moduleIndex = readSource('module/ld-proba/index.js');
const api = readSource('module/ld-proba/api.js');
const queue = readSource('module/ld-proba/component/lp-queue/index.js');
const noteModal = readSource('module/ld-proba/component/lp-note-modal/index.js');
const handoverModal = readSource('module/ld-proba/component/lp-handover-modal/index.js');
const dataServiceModal = readSource('module/ld-proba/component/lp-data-service-modal/index.js');

test('Akte: Grundnummer, beide Dateinamen, Zeitpunkte, Teile, Übergabe-Modus, Sprung-Baustein', () => {
    for (const needle of ['artwork.baseNumber', 'file.internalName', 'file.fileName', 'file.checkedAt', 'file.approvedAt',
        'file.handedOverAt', 'parts(file)', 'partUrl(file, part)', 'fileMode(handover)', '<ldd-workplace-jump',
        ':order-id="artwork.order.id"', ':line-item-id="artwork.lineItem.id"', 'ruleHint(item.ruleKey)']) {
        assert.ok(file.includes(needle), needle);
    }
});

test('Download hängt download=1 auch an Adressen mit ?part= an', () => {
    assert.match(api, /includes\('\?'\) \? '&' : '\?'/);
});

test('P1: Aktionen melden die Aktion, die Seite springt danach weiter', () => {
    assert.match(actions, /\$emit\('done', artwork, action\)/);
    // Welle 5: die Aktionsleiste steht im Slot station-actions der Seite, nicht mehr in der Akte
    assert.match(page, /@done="\(next, action\) => onArtworkUpdate\(next, action\)"/);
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

test('Ü1: leerer Einsprung wird beim Aufruf einer Akte bzw. beim Bereichswechsel zurückgesetzt (Browser-Prüfung 2758817)', () => {
    const watchers = page.slice(page.indexOf('watch: {'), page.indexOf('created() {'));
    const fileWatcher = watchers.slice(watchers.indexOf('fileId: {'), watchers.indexOf('area() {'));
    assert.match(fileWatcher, /this\.jumpMissing = false;/, 'fileId-Watcher');
    const areaWatcher = watchers.slice(watchers.indexOf('area() {'), watchers.indexOf("'$route.query.order'"));
    assert.match(areaWatcher, /this\.jumpMissing = false;/, 'area-Watcher');
    assert.match(watchers, /else \{\s*this\.jumpMissing = false;/, 'order aus der Adresse entfernt');
});

test('Checkliste: Haken heißt wie der sichtbare Text (aria-labelledby statt eigener Übersetzung)', () => {
    assert.match(file, /:aria-labelledby="'lp-check-' \+ item\.id"/);
    assert.match(file, /<strong :id="'lp-check-' \+ item\.id">\{\{ item\.label \}\}<\/strong>/);
    assert.doesNotMatch(file, /checkAria/);
});

test('Welle 5: Helfer der Vorlage (apiClient, apiError, apiErrorText), keine eigenen Header oder Datumsformate', () => {
    assert.match(api, /from '\.\.\/\.\.\/ld-admin-design\/api'/);
    assert.match(api, /apiClient\(PREFIX\)/);
    assert.doesNotMatch(api, /Authorization: `Bearer/);
    assert.match(api, /export function isConflict/);
    for (const source of [file, page, queue, handoverModal]) {
        assert.doesNotMatch(source, /Shopware\.Utils\.format\.date|toLocale|'de-DE'/);
    }
    assert.match(file, /from '\.\.\/\.\.\/\.\.\/\.\.\/ld-admin-design\/format'/);
});

test('Welle 5: Dialoge mit Grund über ldd-reason-modal (Notiz, Übergabe, Datenservice)', () => {
    for (const source of [noteModal, handoverModal, dataServiceModal]) {
        assert.match(source, /<ldd-reason-modal/);
        assert.match(source, /@confirm="submit"/);
    }
    // „Erneut senden“ hat am Server keine Notiz und bleibt ohne Textfeld
    assert.match(handoverModal, /v-if="mode !== 'resend'"/);
});

test('Welle 5: Stationsleiste mit Filtern, Suche und Sonderfunktionen; Aktionsleisten; Zusatzinfos eingeklappt', () => {
    assert.match(page, /<template #station-bar>\s*<ldd-station-bar/);
    assert.match(page, /:active-filters="activeFilterGroups\.length"/);
    assert.match(page, /:filter-summary="filterSummary"/);
    assert.match(page, /<template #filters>/);
    assert.match(page, /<template #search>/);
    assert.match(page, /key: 'datacheck'/);
    assert.match(page, /can\('ld_proba\.admin'\)/);
    assert.doesNotMatch(queue, /lp-queue__filter-bar|filterGroups\(\)/);
    assert.match(page, /#station-actions>\s*<lp-artwork-actions/);
    assert.match(actions, /<ldd-station-actions v-if="stationActions\.length"/);
    assert.match(actions, /main: action === this\.primary/);
    assert.match(queue, /<ldd-station-actions\s+v-if="rowActions\(item\)\.length"\s+compact/);
    assert.match(file, /<ldd-sections/);
    assert.match(file, /<ldd-section v-if="hasOrderPanel" kind="order"/);
    assert.match(file, /<ldd-timeline :entries="logEntries"/);
    assert.match(page, /:station-id="stationId"\s+compact/);
});
