// Druckdaten im Kundenkonto (U8, U9, Vertrag 0.7, account-artwork.schema.json).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadFixture, loadSnippets, readSource, SRC } from './helpers.mjs';

const A = await import(join(SRC, 'account.js'));
const K = await import(join(SRC, 'link.js'));
const R = await import(join(SRC, 'render.js'));
const U = await import(join(SRC, 'uploader.js'));
const RS = await import(join(SRC, 'resume-store.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const order = loadFixture('account/bestellung-gemischt');
const byPos = (n) => order.items.find((i) => i.position === n);
const deAll = loadSnippets('de-DE').ldProba;
const de = { ...flatten(deAll.account, 'account'), ...flatten(deAll.upload) };
const ctx = { t: R.translator(de), locale: 'de-DE', storefrontUrl: '' };
const fakeFile = (name, size = 1024) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a }) });

test('Status je Position mit Symbol und Text, nie nur Farbe', () => {
    assert.match(A.renderStatus(byPos(1), ctx), /is-warning.*<span class="lp-sr">Stand: <\/span>Druckdaten fehlen noch/);
    assert.match(A.renderStatus(byPos(4), ctx), /In Prüfung/);
    assert.match(A.renderStatus(byPos(5), ctx), /is-ok.*In der Produktion/);
    for (const s of ['missing', 'external_pending', 'in_work', 'checking', 'manual_review', 'customer_action', 'question', 'awaiting_approval', 'approved', 'released', 'exchange_requested']) {
        assert.ok(de[`account.status.${s}`], s);
    }
});

test('Fehlermeldung und Rückfrage: Text, Absender, Antwort per Mail mit Betreff (Q38)', () => {
    const rej = A.renderMessage(byPos(2), ctx);
    assert.match(rej, /Das müssen wir an Ihrer Datei ändern/);
    assert.match(rej, /Nachricht von Jana vom 1\. Dezember 2026/);
    assert.doesNotMatch(rej, /mailto:/);
    const q = A.renderMessage(byPos(6), ctx);
    assert.match(q, /Unsere Rückfrage/);
    assert.match(q, /Unsere Nachricht vom 1\. Dezember 2026/);
    // V-5: Antwortfeld im Konto, E-Mail bleibt als Ausweg (Q38, seit 0.9.9)
    assert.match(q, /<textarea[^>]*data-lp-reply-text/);
    assert.match(q, /<button[^>]*data-lp-account-reply>Antwort senden<\/button>/);
    assert.match(q, /Oder schreiben Sie uns an <a href="mailto:daten@lohndruckerei\.eu\?subject=R%C3%BCckfrage%20zu%20Position%206/);
    assert.doesNotMatch(rej, /data-lp-account-reply/);
    assert.deepEqual(A.replyPayload(byPos(6), '  Ja, bitte so drucken.  '), { text: 'Ja, bitte so drucken.', currentVersionId: byPos(6).currentFile?.versionId ?? null });
    assert.deepEqual(A.errorOutcome({ errors: [{ code: 'PROBA__NO_QUESTION_OPEN', meta: { item: { x: 1 } } }] }), { item: { x: 1 }, notice: 'account.error.noQuestion' });
    assert.equal(A.renderMessage(byPos(1), ctx), '');
    assert.doesNotMatch(A.renderMessage({ ...byPos(6), message: { ...byPos(6).message, text: '<script>x</script>' } }, ctx), /<script>/);
});

test('Datei: Version, Datum, Herunterladen; ohne Datei Hinweis; von uns bearbeitet (Q40)', () => {
    assert.match(A.renderFile(byPos(1), ctx), /Noch keine Druckdaten\./);
    const f = A.renderFile(byPos(3), ctx);
    assert.match(f, /Aktuelle Datei \(Version 2\): <a href="\/ld-proba\/account\/line-item\/0190d4e5f60718293a4b5c6d7e8fa003\/file"/);
    assert.match(f, /vom 1\. Dezember 2026 · von uns bearbeitet/);
    assert.match(A.renderFile(byPos(2), { ...ctx, storefrontUrl: '/de/' }), /href="\/de\/ld-proba\/account/);
});

test('Datentausch: Stand mit Begründung; Hinweise zu Liefertermin, Sperre und verfallender Freigabe', () => {
    const x = A.renderExchange(byPos(5), ctx);
    assert.match(x, /is-declined.*aufkleber-rund-neu\.pdf.*30\. November 2026 leider nicht mehr möglich/s);
    assert.match(x, /schon gedruckt/);
    assert.equal(A.renderExchange(byPos(1), ctx), '');
    assert.match(A.renderNotes(byPos(1), ctx), /Liefertermin gilt ab Eingang/);
    assert.match(A.renderNotes(byPos(3), ctx), /wartet ein Korrekturabzug auf Ihre Freigabe/);
    assert.match(A.renderNotes({ ...byPos(4), status: 'approved' }, ctx), /verfällt die Freigabe/);
    assert.match(A.renderNotes({ ...byPos(4), canUpload: false, uploadBlockedReason: 'order_closed' }, ctx), /abgeschlossen oder storniert/);
});

test('Knöpfe nach nächster Aktion: Freigabe, erster Upload, neue Daten, Datentausch; keiner bei Sperre', () => {
    assert.match(A.renderActions(byPos(1), ctx), /btn-primary[^>]*data-lp-account-toggle[^>]*>Druckdaten hochladen/);
    assert.match(A.renderActions(byPos(2), ctx), /btn-primary[^>]*>Neue Daten senden/);
    assert.match(A.renderActions(byPos(4), ctx), /btn-outline-primary[^>]*>Neue Daten senden/);
    assert.match(A.renderActions(byPos(5), ctx), />Datentausch anfragen</);
    const appr = A.renderActions(byPos(3), ctx);
    assert.match(appr, /data-lp-account-approve>Korrekturabzug ansehen und freigeben/);
    assert.doesNotMatch(appr, /data-lp-account-toggle/, 'bei offener Freigabe kein Upload');
    assert.match(A.renderActions(byPos(2), ctx, true), /aria-expanded="true"/);
});

test('Senden: Sperrgründe, Body mit currentVersionId (null ohne Datei) und Hinweisen der neuen Datei', () => {
    assert.equal(A.attachBlocker(byPos(3), { uploadIds: ['u'] }), 'blocked');
    assert.equal(A.attachBlocker(byPos(2), { uploadIds: [] }), 'noFile');
    assert.equal(A.attachBlocker(byPos(2), { uploadIds: ['u'], openApprovals: 1 }), 'approval');
    assert.equal(A.attachBlocker(byPos(2), { uploadIds: ['u'] }), null);
    assert.deepEqual(A.attachPayload(byPos(1), { uploadIds: ['u'], acknowledgements: [] }), { uploadId: 'u', currentVersionId: null, acknowledgements: [] });
    assert.deepEqual(A.attachPayload(byPos(2), { uploadIds: ['u'], acknowledgements: [{ uploadId: 'u', key: 'color.space' }, { uploadId: 'x', key: 'y' }], answers: [{ key: 'pages.sides', answer: 'back_same' }] }),
        { uploadId: 'u', currentVersionId: '0190d4e5f60718293a4b5c6d7e8fb002', acknowledgements: [{ key: 'color.space' }], answers: [{ key: 'pages.sides', answer: 'back_same' }] });
    const send = A.renderSend(byPos(5), { uploadIds: [] }, ctx);
    assert.match(send, /disabled aria-describedby="lp-account-reason-/);
    assert.match(send, />Tausch anfragen</);
    assert.match(send, /Bis wir entschieden haben, gilt die bisherige Datei/);
    assert.match(A.renderSend(byPos(2), { uploadIds: ['u'] }, ctx), />Neue Daten senden<\/button>/);
    assert.match(A.renderSent({ status: 'exchange_requested' }, ctx), /Anfrage zum Datentausch ist angekommen/);
    assert.match(A.renderSent({ status: 'manual_review' }, ctx), /neuen Druckdaten sind angekommen/);
});

test('Fehler von attach: veraltet bzw. gesperrt mit meta.item, fremd → ausblenden, sonst Text', () => {
    const item = byPos(2);
    assert.deepEqual(A.errorOutcome({ errors: [{ code: 'PROBA__VERSION_OUTDATED', meta: { item } }] }), { item, notice: 'account.error.outdated' });
    assert.equal(A.errorOutcome({ code: 'PROBA__UPLOAD_NOT_ALLOWED' }).reload, true);
    assert.deepEqual(A.errorOutcome({ code: 'PROBA__ORDER_NOT_FOUND' }), { gone: true });
    assert.deepEqual(A.errorOutcome({ errors: [{ code: 'X', detail: 'Bitte' }] }), { message: 'Bitte' });
});

test('Bestellübersicht: Hinweis nach dringendster Aktion, sonst der Stand (0.7.1, F5/Q45)', () => {
    const [a, b, c, d] = loadFixture('account/uebersicht').orders;
    assert.match(A.renderBadge(a, ctx), /Freigabe offen \(\+3 weitere\)/);
    assert.match(A.renderBadge(b, ctx), /Druckdaten fehlen<\/span>$/);
    assert.match(A.renderBadge(c, ctx), /lp-account-badge--info.*In Prüfung<\/span>$/);
    assert.match(A.renderBadge(d, ctx), /lp-account-badge--ok.*In der Produktion<\/span>$/);
    assert.doesNotMatch(A.renderBadge(c, ctx), />!</, 'ohne Handlungsbedarf kein Ausrufezeichen');
    assert.equal(A.renderBadge({ ...c, status: undefined }, ctx), '', 'Server vor 0.7.1');
    assert.equal(A.renderBadge({ ...c, status: 'awaiting_approval' }, ctx), '', 'Aktionsstände nur über nextAction');
    assert.equal(A.renderBadge(undefined, ctx), '');
});

test('Testbetrieb: Bestellung, Upload mit Ziel orderLineItemId, attach (neue Version bzw. Datentausch), Sperren', async () => {
    const client = new FakeClient({ fixtures: fx });
    const o = await client.accountOrder('irgendeine');
    assert.equal(o.orderId, 'irgendeine');
    // 6 Positionen aus „gemischt“ + 1 aus „versionen-mehrere-dateien“ (Store-API 0.9)
    assert.equal(o.items.length, 7);
    const it2 = o.items[1];
    // „flyer“ im Namen wählt im Testbetrieb den Fall mit Rückseiten-Frage, deshalb ein neutraler Name
    const { uploadId } = await U.uploadFile(client, fakeFile('motiv-neu.pdf'), { target: { orderLineItemId: it2.orderLineItemId } });
    await assert.rejects(client.attachAccount(it2.orderLineItemId, { uploadId, currentVersionId: 'f'.repeat(32) }), (e) => e.status === 409 && e.code === 'PROBA__VERSION_OUTDATED' && e.errors[0].meta.item.status === 'customer_action');
    const done = await client.attachAccount(it2.orderLineItemId, { uploadId, currentVersionId: it2.currentFile.versionId });
    assert.equal(done.status, 'manual_review');
    assert.equal(done.currentFile.versionNumber, 2);
    assert.equal(done.message, null);
    assert.equal((await client.accountOrder('irgendeine')).items[1].currentFile.fileName, 'motiv-neu.pdf');
    const it5 = o.items[4];
    const ex = await client.attachAccount(it5.orderLineItemId, { uploadId, currentVersionId: it5.currentFile.versionId });
    assert.equal(ex.status, 'exchange_requested');
    assert.equal(ex.exchangeRequest.status, 'open');
    assert.equal(ex.currentFile.versionNumber, 1, 'aktuelle Version bleibt');
    await assert.rejects(client.attachAccount(o.items[2].orderLineItemId, { uploadId, currentVersionId: o.items[2].currentFile.versionId }), (e) => e.code === 'PROBA__UPLOAD_NOT_ALLOWED');
    await assert.rejects(client.accountOrder('unbekannt'), (e) => e.status === 404);
    assert.equal(RS.targetKey({ orderLineItemId: 'abc' }), 'order-line:abc');
    assert.deepEqual((await client.accountSummary(['0190d4e5f60718293a4b5c6d7e8f9001', 'x'])).orders.map((x) => x.open), [4]);
});

test('Testbetrieb: Freigabe im Konto über die Position, danach freigegeben; ohne offene Freigabe 404', async () => {
    const client = new FakeClient({ fixtures: fx });
    const id = byPos(3).orderLineItemId;
    const a = await client.accountApproval(id);
    assert.equal(a.state, 'open');
    assert.match(a.proof.preview.fileUrl, new RegExp(`/ld-proba/account/line-item/${id}/approval/file`));
    const res = await client.decideAccountApproval(id, { decision: 'approve', versionId: a.proof.versionId, approvalTextHash: a.approvalText.hash, acknowledgements: [] });
    assert.equal(res.state, 'approved');
    assert.equal((await client.accountOrder('o')).items[2].status, 'approved');
    await assert.rejects(client.accountApproval(byPos(1).orderLineItemId), (e) => e.code === 'PROBA__APPROVAL_NOT_OPEN');
});

test('Ereignis des Upload-Bausteins: Ziel unterscheidet Bausteine (sameTarget)', () => {
    assert.equal(K.sameTarget({ orderLineItemId: 'a' }, { orderLineItemId: 'a' }), true);
    assert.equal(K.sameTarget({ orderLineItemId: 'b' }, { orderLineItemId: 'a' }), false);
    assert.equal(K.sameTarget(undefined, { orderLineItemId: 'a' }), true, 'ältere Ereignisse ohne Ziel');
    assert.equal(K.sameTarget({ approvalToken: 't' }, { approvalToken: 't' }), true);
    assert.match(readSource('src/Resources/app/storefront/src/ld-proba-upload/upload.plugin.js'), /target: this\.options\.target,\s*\/\/[^\n]*\n\s*sourceEl: this\.el/);
});

test('Twig: Konto nur auf den Konto-Routen, Texte vollständig, Upload und Freigabe mit orderLineItemId', () => {
    const line = readSource('src/Resources/views/storefront/component/ld-proba/account-line.html.twig');
    const keys = [...line.match(/lpAccountKeys = \[([\s\S]*?)\]/)[1].matchAll(/'([^']+)'/g)].map((m) => `account.${m[1]}`);
    const en = flatten(loadSnippets('en-GB').ldProba.account, 'account');
    for (const k of keys) { assert.ok(de[k], `de ${k}`); assert.ok(en[k], `en ${k}`); }
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/account.js') + readSource('src/Resources/app/storefront/src/ld-proba-upload/account.plugin.js');
    for (const m of src.matchAll(/'(account\.[a-zA-Z_.]+)'/g)) assert.ok(keys.includes(m[1]) || m[1].startsWith('account.error.') || m[1].startsWith('account.badge'), m[1]);
    for (const k of ['error.outdated', 'error.notAllowed', 'blocked.in_work', 'blocked.awaiting_approval', 'blocked.order_closed', 'exchange.open', 'exchange.accepted', 'exchange.declined']) assert.ok(keys.includes(`account.${k}`), k);
    assert.match(line, /lpTarget: \{ orderLineItemId: lpOrderLineItemId \}/);
    assert.match(line, /<template data-lp-account-approval-template>[\s\S]*approval\.html\.twig[\s\S]*lpOrderLineItemId: lpOrderLineItemId/);
    const product = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
    assert.match(product, /displayMode == 'order'[\s\S]*'widgets\.account\.order\.detail'/);
    assert.doesNotMatch(product, /checkout\.finish/, 'nicht auf der Abschlussseite');
    const badge = readSource('src/Resources/views/storefront/page/account/order-history/order-item.html.twig');
    for (const m of badge.matchAll(/'(badge\.[a-z]+|badgeMore)'/g)) { assert.ok(de[`account.${m[1]}`], m[1]); assert.ok(en[`account.${m[1]}`], m[1]); }
    const main = readSource('src/Resources/app/storefront/src/main.js');
    assert.match(main, /'LdProbaAccountLine'[\s\S]*'\[data-ld-proba-account-line\]'/);
    assert.match(main, /'LdProbaAccountBadge'[\s\S]*'\[data-ld-proba-account-badge\]'/);
});

test('Nachbestellung (0.7.2, Q49): Hinweis mit Quelle und Dateiname, Quelle der Datei', () => {
    const base = byPos(5);
    const item = { ...base, reuse: { sourceOrderNumber: '10288', fileName: 'plakat-alt.pdf', sameTarget: true },
        currentFile: { ...(base.currentFile || {}), versionNumber: 1, fileName: 'plakat-alt.pdf', source: 'reorder', fileUrl: null, uploadedAt: '2026-12-03T20:00:00+00:00' } };
    const html = A.renderLine(item, ctx);
    assert.match(html, /lp-account__reuse.*Nachbestellung:.*Druckdaten aus Bestellung 10288 übernommen \(plakat-alt\.pdf\)\./s);
    assert.doesNotMatch(html, /noch einmal durch/);
    assert.match(A.renderFile(item, ctx), /aus Ihrer früheren Bestellung übernommen/);
    assert.match(A.renderReuse({ ...item, reuse: { ...item.reuse, sameTarget: false } }, ctx), /noch einmal durch/);
    assert.equal(A.renderReuse(byPos(1), ctx), '', 'ohne Nachbestellung nichts');
});

test('W-6: mit Ordos Auftragsstand kein eigener Stand nach der Übergabe', () => {
    const ctx = { t: (key) => key };
    assert.equal(A.renderBadge({ status: 'released' }, { ...ctx, ordo: true }), '');
    assert.match(A.renderBadge({ status: 'released' }, ctx), /status\.released/);
    assert.match(A.renderBadge({ status: 'in_work' }, { ...ctx, ordo: true }), /status\.in_work/);
    assert.equal(A.hidesStatus('released', { ordo: true }), true);
    assert.equal(A.hidesStatus('question', { ordo: true }), false);
});
