// Arbeitsplatz (Administration) zu Admin-API 0.13: Listenanfrage, P1 „Automatisch weiter“, Ü1 Einsprung, Teile, Übergaben.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { importAdmin } from './helpers.mjs';

const W = await importAdmin('module/ld-proba/workplace.js');
const ID = (n) => String(n).padStart(32, '0');

test('listRequest: Filter nur mit gültigen Werten, Status nur im eigenen Bereich, Vorgaben', () => {
    assert.deepEqual(W.listRequest('pruefung', {}), { page: 1, limit: 25, term: undefined, sort: 'urgency', filter: {} });
    assert.deepEqual(
        W.listRequest('pruefung', { status: 'manual_review', option: 'check', urgency: 'overdue', term: '270001-1', sort: 'orderDate', page: '3' }),
        { page: 3, limit: 25, term: '270001-1', sort: 'orderDate', filter: { status: ['manual_review'], checkOption: ['check'], urgency: ['overdue'] } },
    );
    assert.deepEqual(W.listRequest('pruefung', { status: 'approved', sort: 'x', page: 'abc' }).filter, {});
    assert.equal(W.listRequest('pruefung', { sort: 'x', page: '-2' }).sort, 'urgency');
    assert.equal(W.listRequest('pruefung', { page: '-2' }).page, 1);
    // Zahlung nur im Eingang und Archiv
    assert.deepEqual(W.listRequest('eingang', { paymentHold: 'yes' }).filter, { paymentHold: true });
    assert.deepEqual(W.listRequest('archiv', { paymentHold: 'no' }).filter, { paymentHold: false });
    assert.deepEqual(W.listRequest('pruefung', { paymentHold: 'yes' }).filter, {});
});

test('Korrektur P1: Liste öffnet ohne versteckten Dringlichkeitsfilter, „Heute fällig“ nur auf Wunsch', () => {
    const due = ['customer_service', 'overdue', 'today'];
    // Zähler = Liste: ohne Angabe in der Adresse kein Filter
    assert.deepEqual(W.listRequest('pruefung', {}).filter, {});
    assert.equal(W.effectiveUrgency('pruefung', {}), null);
    assert.deepEqual(W.listRequest('pruefung', { urgency: 'due' }).filter, { urgency: due });
    assert.deepEqual(W.listRequest('pruefung', { urgency: 'overdue' }).filter, { urgency: ['overdue'] });
    assert.deepEqual(W.listRequest('archiv', {}).filter, {});
});

test('P1: nächste Akte ist die, die in der alten Liste dahinter stand und noch offen ist', () => {
    const items = [{ artworkId: 'a' }, { artworkId: 'c' }, { artworkId: 'd' }];
    // b wurde freigegeben und ist aus der Liste verschwunden → c
    assert.equal(W.nextArtworkId(items, 'b', ['a', 'b', 'c', 'd']), 'c');
    // c ist inzwischen von jemand anderem bearbeitet → d
    assert.equal(W.nextArtworkId([{ artworkId: 'a' }, { artworkId: 'd' }], 'b', ['a', 'b', 'c', 'd']), 'd');
    // die letzte bearbeitet → wieder oben anfangen
    assert.equal(W.nextArtworkId([{ artworkId: 'a' }], 'd', ['a', 'b', 'c', 'd']), 'a');
    // direkt geöffnet (keine alte Liste) → oberste
    assert.equal(W.nextArtworkId(items, 'x', []), 'a');
    // bearbeitete Akte noch in der Liste (z. B. anderer Bereich gleich) → nie dieselbe
    assert.equal(W.nextArtworkId([{ artworkId: 'b' }, { artworkId: 'c' }], 'b', ['b', 'c']), 'c');
    // nichts mehr offen → null (Alles erledigt)
    assert.equal(W.nextArtworkId([{ artworkId: 'b' }], 'b', ['b']), null);
    assert.equal(W.nextArtworkId([], 'b', ['b']), null);
    assert.equal(W.nextArtworkId(undefined, 'b'), null);
});

test('P1: weiter nur nach Freigeben und Fehlermeldung', () => {
    assert.deepEqual(W.AUTO_NEXT_ACTIONS, ['approve', 'reject']);
});

test('P1: Schalter je Benutzer, Vorgabe an, Speicherfehler brechen nichts', () => {
    const store = new Map();
    const storage = { getItem: (k) => (store.has(k) ? store.get(k) : null), setItem: (k, v) => store.set(k, v) };
    assert.equal(W.readAutoNext(storage, 'u1'), true);
    assert.equal(W.writeAutoNext(storage, 'u1', false), true);
    assert.equal(W.readAutoNext(storage, 'u1'), false);
    assert.equal(W.readAutoNext(storage, 'u2'), true, 'anderer Benutzer behält die Vorgabe');
    W.writeAutoNext(storage, 'u1', true);
    assert.equal(W.readAutoNext(storage, 'u1'), true);
    const broken = { getItem: () => { throw new Error('SecurityError'); }, setItem: () => { throw new Error('QuotaExceeded'); } };
    assert.equal(W.readAutoNext(broken, 'u1'), true);
    assert.equal(W.writeAutoNext(broken, 'u1', false), false);
    assert.equal(W.readAutoNext(null, 'u1'), true);
    assert.equal(W.writeAutoNext(null, 'u1', false), false);
});

test('Ü1: Einsprung nur mit gültigen IDs; lineItem nur zusammen mit order', () => {
    assert.deepEqual(W.jumpQuery({ order: ID(1), lineItem: ID(2) }), { orderId: ID(1), lineItemId: ID(2) });
    assert.deepEqual(W.jumpQuery({ order: ID(1) }), { orderId: ID(1), lineItemId: null });
    assert.deepEqual(W.jumpQuery({ order: 'x', lineItem: ID(2) }), { orderId: null, lineItemId: null });
    assert.deepEqual(W.jumpQuery({ order: ID(1), lineItem: 'nope' }), { orderId: ID(1), lineItemId: null });
    assert.deepEqual(W.jumpQuery({ order: ['a'] }), { orderId: null, lineItemId: null });
    assert.deepEqual(W.jumpQuery(), { orderId: null, lineItemId: null });
});

test('Ü1: ein Treffer → Akte, mehrere → Liste, Position ohne Akte → Liste der Bestellung, nichts → leer', () => {
    assert.deepEqual(W.jumpPlan(['a']), { kind: 'file', artworkId: 'a' });
    assert.deepEqual(W.jumpPlan(['a', 'b']), { kind: 'list', artworkId: 'a' });
    assert.deepEqual(W.jumpPlan([], ['c']), { kind: 'list', artworkId: 'c' });
    assert.deepEqual(W.jumpPlan([], []), { kind: 'none' });
});

test('Teile: sortiert, Download je Teil mit ?part=, Seiten im zusammengeführten PDF', () => {
    const file = {
        fileUrl: '/api/_action/ld-proba/artwork-file/f1/file',
        parts: [
            { key: 'b', fileName: 'Rueckseite.pdf', internalName: '270001 - 1-2_b', pageCount: 1, pageOffset: 2, fileUrl: null },
            { key: 'a', fileName: 'Vorderseite.pdf', internalName: '270001 - 1-2_a', pageCount: 2, pageOffset: 0, fileUrl: '/api/_action/ld-proba/artwork-file/f1/file?part=a' },
        ],
    };
    assert.deepEqual(W.partsOf(file).map((p) => p.key), ['a', 'b']);
    assert.deepEqual(W.partsOf({ parts: null }), []);
    assert.deepEqual(W.partsOf(null), []);
    assert.equal(W.partFileUrl(file, file.parts[1]), '/api/_action/ld-proba/artwork-file/f1/file?part=a');
    assert.equal(W.partFileUrl(file, file.parts[0]), '/api/_action/ld-proba/artwork-file/f1/file?part=b');
    assert.equal(W.withParam('/x?part=a', 'download', 1), '/x?part=a&download=1');
    assert.equal(W.partPages(file.parts[1]), '1–2');
    assert.equal(W.partPages(file.parts[0]), '3');
    assert.equal(W.partPages({ pageCount: null, pageOffset: 0 }), null);
});

test('Übergaben: fileMode aus dem Vertrag, sonst aus files[].part; Auftragsblatt nicht als Druckdatei', () => {
    assert.equal(W.handoverFileMode({ fileMode: 'merged', files: [] }), 'merged');
    assert.equal(W.handoverFileMode({ fileMode: null, files: [{ name: 'x_a.pdf', part: 'a' }] }), 'parts');
    assert.equal(W.handoverFileMode({ files: [{ name: 'x.pdf' }] }), null);
    assert.equal(W.handoverFileMode(null), null);
    const files = W.handoverArtworkFiles({ files: [
        { name: '270001 - 1_b.pdf', part: 'b', kind: 'artwork' },
        { name: '270001 - 1_Auftragsblatt.pdf', kind: 'job_sheet', part: null },
        { name: '270001 - 1_a.pdf', part: 'a', kind: 'artwork' },
    ] });
    assert.deepEqual(files.map((f) => f.name), ['270001 - 1_a.pdf', '270001 - 1_b.pdf']);
});

test('Beispiel-Akte ohne 0.13-Felder (ältere Übergaben) bleibt lesbar', async () => {
    const { loadFixture } = await import('./helpers.mjs');
    const artwork = loadFixture('admin/artwork-released');
    for (const file of artwork.files) {
        assert.deepEqual(W.partsOf(file), []);
    }
    for (const handover of artwork.handovers) {
        assert.equal(W.handoverFileMode(handover), null);
        assert.ok(W.handoverArtworkFiles(handover).length >= 1);
    }
});

test('Welle 5: Filtergruppen der Stationsleiste, gesetzte Filter und Zurücksetzen', () => {
    const names = (groups) => groups.map((group) => group.name);
    assert.deepEqual(names(W.filterGroups('pruefung', {})), ['sort', 'status', 'option', 'urgency']);
    assert.deepEqual(W.activeFilters(W.filterGroups('pruefung', {})), []);
    const set = W.filterGroups('pruefung', { sort: 'orderDate', option: 'check', urgency: 'overdue', status: 'nonsense' });
    assert.deepEqual(W.activeFilters(set).map((group) => [group.name, group.value]), [['sort', 'orderDate'], ['option', 'check'], ['urgency', 'overdue']]);
    // Zahlung nur im Eingang (wenn etwas wartet bzw. gesetzt) und im Archiv
    assert.ok(!names(W.filterGroups('eingang', {}, { paymentHoldCount: 0 })).includes('paymentHold'));
    const inbox = W.filterGroups('eingang', {}, { paymentHoldCount: 3 }).find((group) => group.name === 'paymentHold');
    assert.deepEqual(inbox.counts, { yes: 3 });
    assert.ok(names(W.filterGroups('archiv', {})).includes('paymentHold'));
    assert.ok(!names(W.filterGroups('pruefung', { paymentHold: 'yes' })).includes('paymentHold'));
    // Kundenservice nur, wenn angeboten oder gesetzt
    const urgency = (options, query = {}) => W.filterGroups('eingang', query, options).find((group) => group.name === 'urgency').values;
    assert.ok(!urgency({ customerService: false }).includes('customer_service'));
    assert.ok(urgency({ customerService: false }, { urgency: 'customer_service' }).includes('customer_service'));
    assert.deepEqual(W.FILTER_RESET, { sort: null, status: null, option: null, urgency: null, paymentHold: null });
});
