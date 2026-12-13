/**
 * Stationen Stufe 2 (Ordo-Vertrag 1.22, P3): Filter der Prüfstationen und Adress-Wert `profiles` (station-rules.js),
 * gleiche Regel wie StationRules::profileFilter am Server.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { importAdmin } from './helpers.mjs';

const { STATION_TYPES, profileFilter, profilesFilter, profilesQuery } = await importAdmin('module/ld-proba/station-rules.js');
const { listRequest } = await importAdmin('module/ld-proba/workplace.js');

const A = '0196000000007000800000000000C0A1';
const B = '0196000000007000800000000000c0b1';

test('Typen wie am Server, je Typ ein Bereich', () => {
    assert.deepEqual(Object.keys(STATION_TYPES), ['proba.inbox', 'proba.check', 'proba.customer', 'proba.release']);
    assert.equal(STATION_TYPES['proba.customer'].area, 'ausgang');
    assert.equal(STATION_TYPES['proba.release'].area, 'freigabe');
});

test('profileFilter: Profile klein, catchAll und ohne Filter = Auffangstation', () => {
    assert.deepEqual(profileFilter({ checkProfileIds: [A, A, 'kaputt'] }), [A.toLowerCase()]);
    assert.deepEqual(profileFilter({ checkProfileIds: [A], catchAll: true }), []);
    assert.deepEqual(profileFilter(null), []);
});

test('profilesQuery: eigene Profile bzw. Auffangstation = alle außer den anderen', () => {
    const folie = { id: 's1', config: { checkProfileIds: [A] } };
    const platte = { id: 's2', config: { checkProfileIds: [B] } };
    const rest = { id: 's3', config: { catchAll: true } };
    assert.equal(profilesQuery(folie, [folie, platte, rest]), A.toLowerCase());
    assert.equal(profilesQuery(rest, [folie, platte, rest]), `!${A.toLowerCase()},${B}`);
    assert.equal(profilesQuery(rest, [rest]), null);
});

test('profilesFilter und listRequest: nur in der Prüfung', () => {
    assert.deepEqual(profilesFilter(`!${B}`), { excludeCheckProfileIds: [B] });
    assert.deepEqual(profilesFilter(B), { checkProfileIds: [B] });
    assert.deepEqual(profilesFilter('!'), {});
    assert.deepEqual(profilesFilter('x,y'), {});
    assert.deepEqual(listRequest('pruefung', { profiles: B }).filter.checkProfileIds, [B]);
    assert.equal(listRequest('eingang', { profiles: B }).filter.checkProfileIds, undefined);
});
