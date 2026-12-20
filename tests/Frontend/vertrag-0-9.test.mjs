// Store-API 0.9 im Frontend: attach mit uploadIds[], Kundenkonto (Grundnummer, Teile, Versionen, kein interner Name),
// Druckangaben print im Konfigurator, Testbetrieb mit mehreren Dateien.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadFixture, loadSnippets, readSource, SRC } from './helpers.mjs';

const A = await import(join(SRC, 'account.js'));
const K = await import(join(SRC, 'link.js'));
const AP = await import(join(SRC, 'approval.js'));
const C = await import(join(SRC, 'configurator.js'));
const R = await import(join(SRC, 'render.js'));
const U = await import(join(SRC, 'uploader.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const versions = loadFixture('account/versionen-mehrere-dateien');
const item = versions.items[0];
const de = loadSnippets('de-DE').ldProba;
const ctx = { t: R.translator({ ...flatten(de.account, 'account') }), locale: 'de-DE', storefrontUrl: '/shop' };
const fakeFile = (name, size = 1024) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a }) });

const multi = {
    uploadIds: ['u1', 'u2'],
    acknowledgements: [{ uploadId: 'u2', key: 'color.rgb' }, { uploadId: 'x', key: 'alt' }],
    distribution: [{ page: 1, quantity: 5 }],
    distributionRows: [{ uploadId: 'u1', page: 1, quantity: 5 }, { uploadId: 'u2', page: 1, quantity: 5 }],
    answers: [{ key: 'pages.sides', answer: 'back_blank' }],
    answerRows: [{ uploadId: 'u2', key: 'pages.sides', answer: 'back_blank' }],
};

test('attach mit einer Datei wie bis 0.8 (uploadId, Zeilen ohne uploadId)', () => {
    const body = K.attachPayload({ uploadIds: ['u1'], acknowledgements: [{ uploadId: 'u1', key: 'k' }], distribution: [{ page: 1, quantity: 3 }] });
    assert.deepEqual(body, { uploadId: 'u1', acknowledgements: [{ key: 'k' }], distribution: [{ page: 1, quantity: 3 }] });
});

test('attach mit mehreren Dateien: uploadIds[] in Reihenfolge, Zeilen je Teil (Link, Konto, Freigabe „Ändern“)', () => {
    const want = {
        uploadIds: ['u1', 'u2'],
        acknowledgements: [{ uploadId: 'u2', key: 'color.rgb' }],
        distribution: [{ uploadId: 'u1', page: 1, quantity: 5 }, { uploadId: 'u2', page: 1, quantity: 5 }],
        answers: [{ uploadId: 'u2', key: 'pages.sides', answer: 'back_blank' }],
    };
    assert.deepEqual(K.attachPayload(multi), want);
    const account = A.attachPayload(item, multi);
    assert.equal(account.uploadId, undefined);
    assert.deepEqual(account, { ...want, currentVersionId: item.currentFile.versionId });
    const approval = { canUpload: true, proof: { versionId: 'v1' } };
    const decide = AP.decidePayload(approval, { choice: 'reject', name: '', comment: '' }, multi);
    assert.deepEqual(decide.uploadIds, ['u1', 'u2']);
    assert.equal(decide.uploadId, undefined);
    assert.deepEqual(decide.distribution, want.distribution);
    assert.equal(AP.decidePayload({ ...approval, canUpload: false }, { choice: 'reject', comment: 'x' }, multi).uploadIds, undefined);
});

test('Kundenkonto: Grundnummer, Teile der aktuellen Datei, Versionen neueste zuerst – nie der interne Name', () => {
    const html = A.renderLine(item, ctx);
    assert.match(html, /270001 - 1<\/strong>/);
    assert.match(html, /Datei A: vorderseite\.pdf \(1 Seite\)/);
    assert.match(html, /Datei B: rueckseite\.pdf/);
    assert.match(html, /Versionen \(2\)/);
    assert.ok(html.indexOf('Version 2') < html.indexOf('Version 1'), 'neueste zuerst');
    assert.match(html, /vorderseite\.pdf \+ rueckseite\.pdf/);
    assert.match(html, /alu-schild\.pdf/);
    assert.match(html, /freigegeben am 6\. Dezember 2026 von Ihnen/);
    assert.match(html, /nicht freigegeben/);
    assert.match(html, /abgelöst/);
    assert.match(html, /href="\/shop\/store-api\/ld-proba\/account\/line-item\/[0-9a-f]+\/approval\/file"/);
    assert.doesNotMatch(html, /270001 - 1-2|270001 - 1_|_a\b|internalName/, 'p24-1 b: kein interner Name im Shop');
});

test('Kundenkonto: ohne Teile und ohne Versionen wie bisher', () => {
    const order = loadFixture('account/bestellung-gemischt');
    const html = A.renderLine(order.items[0], ctx);
    assert.doesNotMatch(html, /lp-account__parts|lp-account__versions|lp-account__base/);
    assert.equal(A.renderParts([{ key: 'a', fileName: 'x.pdf', pageCount: 1 }], ctx), '', 'ein Teil = keine Liste');
    assert.deepEqual(A.sortedVersions([{ versionNumber: 1 }, { versionNumber: 3 }, { versionNumber: 2 }]).map((v) => v.versionNumber), [3, 2, 1]);
});

test('alle Texte der Versionsliste gibt es in beiden Sprachen und in der Twig-Liste', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-proba/account-line.html.twig');
    for (const loc of ['de-DE', 'en-GB']) {
        const acc = flatten(loadSnippets(loc).ldProba.account);
        for (const s of ['customer', 'staff', 'link', 'portal', 'reorder']) assert.ok(acc[`versions.source.${s}`], `${loc} source ${s}`);
        for (const s of ['current', 'replaced', 'requested', 'declined']) assert.ok(acc[`versions.state.${s}`], `${loc} state ${s}`);
        for (const s of ['customer', 'staff', 'automatic']) assert.ok(acc[`versions.approvedBy.${s}`], `${loc} by ${s}`);
    }
    for (const k of ['baseNumber', 'baseNumberHint', 'part', 'partsMerged', 'versions.title', 'versions.source.portal', 'versions.state.declined', 'versions.proof']) {
        assert.ok(twig.includes(`'${k}'`), `Twig-Schlüssel ${k}`);
    }
});

test('Druckangaben print: gehen mit, zählen als Änderung; Seiten aus print vor der Farbigkeit', () => {
    const cfg = { format: { width: 1000, height: 700 } };
    const print = { sides: 2, white: 'partial', whiteOrder: 'under' };
    assert.deepEqual(C.configuratorTarget('p1', cfg, null, print), { productId: 'p1', configuration: cfg, print });
    assert.deepEqual(C.configuratorTarget('p1', cfg), { productId: 'p1', configuration: cfg }, 'ältere Mensura ohne Feld');
    assert.equal(C.sameConfiguration(cfg, cfg, null, null, print, null), false);
    assert.equal(C.sameConfiguration(cfg, cfg, null, null, undefined, null), true);
    assert.equal(C.sidesOf({ sides: 1 }, '4-4'), 1, 'print vor Farbigkeit');
    assert.equal(C.sidesOf({ sides: '2' }, '4-0'), 2);
    assert.equal(C.sidesOf({ sides: null }, '4-4'), 2, 'Rückfall');
    assert.equal(C.sidesOf(null, '5-5-weiss'), 2);
    assert.equal(C.sidesOf(null, '4-0'), 1);
    assert.equal(C.sidesOf({ sides: 3 }, ''), 1);
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/upload.plugin.js');
    assert.match(src, /this\.print = d\.print \|\| null/);
});

test('Testbetrieb: maxFiles, zu viele Dateien, Teile nur als PDF, parts und size_mismatch im Warenkorb', async () => {
    const client = new FakeClient({ fixtures: fx, maxFiles: 2 });
    assert.equal((await client.options()).maxFiles, 2);
    const a = (await U.uploadFile(client, fakeFile('vorne.pdf'), {})).uploadId;
    const b = (await U.uploadFile(client, fakeFile('hinten-a5.pdf'), {})).uploadId;
    const c = (await U.uploadFile(client, fakeFile('dritte.pdf'), {})).uploadId;
    const jpg = (await U.uploadFile(client, fakeFile('foto.jpg'), {})).uploadId;
    await assert.rejects(client.updateLineItemArtwork('li', { uploadIds: [a, b, c] }), { code: 'PROBA__TOO_MANY_FILES' });
    await assert.rejects(client.updateLineItemArtwork('li', { uploadIds: [a, jpg] }), { code: 'PROBA__PARTS_PDF_ONLY' });
    const one = new FakeClient({ fixtures: fx, maxFiles: 1 });
    const x = (await U.uploadFile(one, fakeFile('x.pdf'), {})).uploadId;
    const y = (await U.uploadFile(one, fakeFile('y.pdf'), {})).uploadId;
    await assert.rejects(one.updateLineItemArtwork('li', { uploadIds: [x, y] }), { code: 'PROBA__ONE_FILE_ONLY' });

    const res = await client.updateLineItemArtwork('li', { delivery: 'upload', uploadIds: [a, b] });
    assert.deepEqual(res.parts.map((p) => [p.key, p.uploadId, p.pageOffset]), [['a', a, 0], ['b', b, 1]]);
    const mismatch = res.uploads[1].quickCheck.results.find((r) => r.key === 'files.size_mismatch');
    assert.equal(mismatch.status, 'error');
    assert.equal(res.uploads[1].quickCheck.status, 'error');
    assert.equal(res.uploads[0].quickCheck.results.some((r) => r.key === 'files.size_mismatch'), false);
    const single = await client.updateLineItemArtwork('li2', { delivery: 'upload', uploadIds: [a] });
    assert.equal(single.parts, null);
});

test('Testbetrieb: Neuprüfung über alle Teile liefert Gesamtseiten, print.sides vor dem Beispielfall', async () => {
    const client = new FakeClient({ fixtures: fx });
    const a = (await U.uploadFile(client, fakeFile('vorne.pdf'), {})).uploadId;
    const b = (await U.uploadFile(client, fakeFile('hinten.pdf'), {})).uploadId;
    const res = await client.quickCheck({ uploadIds: [a, b], target: { productId: 'p', configuration: {}, print: { sides: 2 } } });
    assert.equal(res.pages.total, 2);
    assert.equal(res.pages.sides, 2);
    assert.equal(res.pages.mode, 'match');
    assert.ok(res.uploads.every((u) => u.results.every((r) => !r.key.startsWith('pages.'))));
    const one = await client.quickCheck({ uploadIds: [a], target: {} });
    assert.equal(one.pages, undefined, 'eine Datei: wie bisher');
});

test('Testbetrieb: attach-Wege nehmen uploadIds[], Konto legt Version mit Teilen an', async () => {
    const client = new FakeClient({ fixtures: fx });
    const a = (await U.uploadFile(client, fakeFile('vorne.pdf'), {})).uploadId;
    const b = (await U.uploadFile(client, fakeFile('hinten.pdf'), {})).uploadId;
    const link = await client.attachArtworkLink('t1', { uploadIds: [a, b] });
    assert.equal(link.uploads.length, 2);
    const order = await client.accountOrder('o1');
    const pos = order.items.find((i) => i.orderLineItemId === item.orderLineItemId);
    assert.ok(pos, 'Position mit Versionen ist im Testbetrieb dabei');
    // released + exchange: neue Daten = Anfrage zum Datentausch, Version „requested“ oben
    const next = await client.attachAccount(pos.orderLineItemId, { uploadIds: [a, b], currentVersionId: pos.currentFile.versionId });
    assert.equal(next.status, 'exchange_requested');
    assert.equal(next.versions[0].state, 'requested');
    assert.deepEqual(next.versions[0].parts.map((p) => p.fileName), ['vorne.pdf', 'hinten.pdf']);
});

// Entscheidung Hauptsitzung 2026-12-07: Seitenfrage bei mehreren Teilen über die Gesamtseiten, Antwort an Teil a
const P = await import(join(SRC, 'parts.js'));
const RP = await import(join(SRC, 'render-pages.js'));
const OG = await import(join(SRC, 'order-guard.js'));

test('Gesamtfrage: Antwort an Teil a in der bisherigen Form { uploadId, key, answer }', () => {
    const pages = { question: { key: 'pages.sides', text: 'Rückseite?', answers: [{ key: 'back_blank', label: 'leer' }] } };
    assert.deepEqual(P.partsAnswersPayload('u1', pages, 'back_blank'), [{ uploadId: 'u1', key: 'pages.sides', answer: 'back_blank' }]);
    assert.deepEqual(P.partsAnswersPayload('u1', pages, null), []);
    assert.deepEqual(P.partsAnswersPayload('u1', { question: null }, 'back_blank'), []);
    const saved = [{ uploadId: 'u2', key: 'pages.sides', answer: 'back_same' }, { uploadId: 'u1', key: 'pages.sides', answer: 'back_blank' }];
    assert.equal(P.savedPartsAnswer('u1', pages, saved), 'back_blank');
    assert.equal(P.savedPartsAnswer('u2', { question: null }, saved), null);
});

test('Anzeige: bei mehreren Teilen keine Frage je Datei, sondern eine für die Position', () => {
    const t = R.translator({});
    const q = { key: 'pages.sides', text: 'Rückseite fehlt?', answers: [{ key: 'back_blank', label: 'leer' }] };
    const entry = { id: 'x', status: 'done', upload: { pages: { mode: 'ask', question: q } } };
    assert.match(RP.renderPages(entry, { t }), /Rückseite fehlt\?/);
    assert.equal(RP.renderPages(entry, { t, multiPart: true }), '');
    const html = RP.renderPartsDistribution({ id: 'lp-parts', pages: { mode: 'ask', question: q }, distRows: [], answer: 'back_blank' }, { t });
    assert.match(html, /data-lp-answer="lp-parts"[^>]*checked/);
    assert.equal(RP.renderPartsDistribution({ id: 'lp-parts', pages: { mode: 'match', question: null }, distRows: [] }, { t }), '');
});

test('Bestellsperre: bei mehreren Teilen zählt nur die Gesamtfrage an Teil a (parts[0])', () => {
    const q = { key: 'pages.sides', text: 'Rückseite?' };
    const parts = [{ uploadId: 'u1', key: 'a' }, { uploadId: 'u2', key: 'b' }];
    const item = (uploads, answers = []) => ({ requiresArtwork: true, state: 'upload_warning', uploads, parts, artwork: { answers } });
    // Frage nur an Teil b (alter Stand je Upload): zählt nicht
    assert.equal(OG.blockReason(item([{ id: 'u1', pages: {} }, { id: 'u2', pages: { question: q } }])), null);
    // Gesamtfrage an Teil a, offen bzw. beantwortet an Teil a; Antwort an Teil b gilt nicht
    const withQ = [{ id: 'u1', pages: { question: q } }, { id: 'u2', pages: { question: null } }];
    assert.equal(OG.blockReason(item(withQ)), 'question');
    assert.equal(OG.blockReason(item(withQ, [{ uploadId: 'u1', key: 'pages.sides', answer: 'back_blank' }])), null);
    assert.equal(OG.blockReason(item(withQ, [{ uploadId: 'u2', key: 'pages.sides', answer: 'back_blank' }])), 'question');
    assert.equal(OG.blockReason({ requiresArtwork: true, state: 'upload_warning', uploads: [withQ[0]], parts: null, artwork: {} }), 'question', 'eine Datei wie bisher');
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/upload.plugin.js');
    assert.equal((src.match(/this\.dropAnswerIfFirstChanged\(\);/g) || []).length, 2, 'Umsortieren und Entfernen verwerfen die Antwort, wenn Teil a wechselt');
    assert.doesNotMatch(readSource('src/Resources/app/storefront/src/ld-proba-upload/order-guard.js'), /blocking/);
});

test('Testbetrieb: 4/4 mit Vorder- und Rückseite als zwei Teile geht ohne Frage durch, eine Datei fragt', async () => {
    const client = new FakeClient({ fixtures: fx });
    const a = (await U.uploadFile(client, fakeFile('vorderseite-4-4.pdf'), {})).uploadId;
    const b = (await U.uploadFile(client, fakeFile('rueckseite.pdf'), {})).uploadId;
    const both = await client.updateLineItemArtwork('li', { delivery: 'upload', uploadIds: [a, b] });
    assert.equal(both.blocking, undefined, 'blocking liefert die Store-API nicht');
    assert.equal(both.reminder, null);
    assert.equal(OG.blockReason(both), null);
    assert.equal(both.uploads[1].pages.question, null);
    const one = await client.updateLineItemArtwork('li1', { delivery: 'upload', uploadIds: [a] });
    assert.equal(OG.blockReason(one), 'question');
    const c3 = (await U.uploadFile(client, fakeFile('flyer-3.pdf'), {})).uploadId;
    const three = await client.updateLineItemArtwork('li3', { delivery: 'upload', uploadIds: [a, b, c3] });
    assert.equal(OG.blockReason(three), 'question', 'Gesamtfrage an Teil a');
    assert.equal(three.uploads[2].pages.question, null);
    const answered = await client.updateLineItemArtwork('li3', { answers: [{ uploadId: a, key: 'pages.sides', answer: 'back_blank' }] });
    assert.equal(OG.blockReason(answered), null);
    assert.equal((await client.cartArtwork()).items.find((i) => i.lineItemId === 'li3').reminder, null);
    const check = await client.quickCheck({ uploadIds: [a, b], target: {} });
    assert.equal(check.pages.mode, 'match');
    assert.equal(check.pages.question, null);
    // drei Teile mit ungerader Seitenzahl: Gesamtfrage, Antwort an Teil a
    const c = (await U.uploadFile(client, fakeFile('flyer.pdf'), {})).uploadId;
    await assert.rejects(client.attachArtworkLink('t2', { uploadIds: [a, b, c] }), { code: 'PROBA__ANSWER_MISSING' });
    await assert.rejects(client.attachArtworkLink('t3', { uploadIds: [a, b, c], answers: [{ uploadId: b, key: 'pages.sides', answer: 'back_blank' }] }), { code: 'PROBA__ANSWER_MISSING' });
    const ok = await client.attachArtworkLink('t4', { uploadIds: [a, b, c], answers: [{ uploadId: a, key: 'pages.sides', answer: 'back_blank' }] });
    assert.equal(ok.state, 'used');
});
