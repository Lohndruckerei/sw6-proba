// Seite „Druckfreigabe“ aus dem Link der Druckfreigabe-Mail (K2, Vertrag 0.5, approval.schema.json).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadFixture, loadSnippets, readSource, SRC } from './helpers.mjs';

const A = await import(join(SRC, 'approval.js'));
const R = await import(join(SRC, 'render.js'));
const U = await import(join(SRC, 'uploader.js'));
const RS = await import(join(SRC, 'resume-store.js'));
const P = await import(join(SRC, 'preview.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const open = loadFixture('approval/offen');
const hint = loadFixture('approval/offen-mit-hinweis');
const deAll = loadSnippets('de-DE').ldProba;
const de = { ...flatten(deAll.approval, 'approval'), ...flatten(deAll.upload) };
const ctx = { t: R.translator(de), locale: 'de-DE', storefrontUrl: '' };
const fakeFile = (name, size = 1024) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a }) });
const TOKEN = 'a'.repeat(40);

test('Zustand der Seite aus state; ohne Stand ungültig', () => {
    assert.equal(A.pageState(open), 'open');
    for (const s of ['approved', 'rejected', 'expired', 'superseded']) assert.equal(A.pageState({ ...open, state: s }), s);
    assert.equal(A.pageState(null), 'invalid');
    assert.equal(A.pageState({ ...open, canDecide: false }), 'expired');
});

test('Beispielfälle: Hash ist sha256 über den Wortlaut (UTF-8)', () => {
    for (const f of [open, hint]) {
        assert.equal(f.approvalText.hash, createHash('sha256').update(f.approvalText.text, 'utf8').digest('hex'));
    }
});

test('Freigeben: erst alle Hinweise, dann Wortlaut bestätigen; Body wie im Vertrag', () => {
    const form = { ...A.emptyForm(), choice: A.APPROVE };
    assert.equal(A.decisionBlocker(hint, A.emptyForm()), 'choose');
    assert.equal(A.decisionBlocker(hint, form), 'acknowledgement');
    assert.equal(A.decisionBlocker(hint, { ...form, acks: ['image.resolution'] }), 'acknowledgement');
    assert.equal(A.decisionBlocker(hint, { ...form, acks: ['image.resolution', 'color.space'] }), 'confirm');
    const ready = { ...form, acks: ['image.resolution', 'color.space'], confirmed: true, name: '  Anna Beispiel ' };
    assert.equal(A.decisionBlocker(hint, ready), null);
    assert.deepEqual(A.decidePayload(hint, ready), {
        decision: 'approve', versionId: hint.proof.versionId, approvalTextHash: hint.approvalText.hash,
        acknowledgements: [{ key: 'image.resolution' }, { key: 'color.space' }], name: 'Anna Beispiel',
    });
    assert.equal(A.decisionBlocker(open, { ...form, confirmed: true }), null, 'ohne Hinweise reicht der Wortlaut');
});

test('Änderung gewünscht: Kommentar oder fertige Datei; Datei mit Hinweisen und Fragen wie attach', () => {
    const form = { ...A.emptyForm(), choice: A.REJECT };
    assert.equal(A.decisionBlocker(open, form), 'comment');
    assert.equal(A.decisionBlocker(open, { ...form, comment: '   ' }), 'comment');
    assert.equal(A.decisionBlocker(open, { ...form, comment: 'Logo größer' }), null);
    assert.equal(A.decisionBlocker(open, form, { uploadIds: ['u'], uploading: true }), 'uploading');
    assert.equal(A.decisionBlocker(open, form, { uploadIds: ['u'], openApprovals: 1 }), 'approval');
    assert.equal(A.decisionBlocker(open, form, { uploadIds: ['u'], questionOpen: true }), 'question');
    assert.equal(A.decisionBlocker(open, form, { uploadIds: ['u'] }), null, 'Datei ohne Kommentar genügt');
    assert.equal(A.decisionBlocker({ ...open, canUpload: false }, form, { uploadIds: ['u'] }), 'comment', 'ohne Upload zählt nur der Kommentar');
    assert.deepEqual(A.decidePayload(open, { ...form, comment: ' Logo größer ' }), { decision: 'reject', versionId: open.proof.versionId, name: null, comment: 'Logo größer' });
    const art = { uploadIds: ['u'], acknowledgements: [{ uploadId: 'u', key: 'color.space' }, { uploadId: 'x', key: 'y' }], distribution: [{ page: 1, quantity: 500 }], answers: [] };
    assert.deepEqual(A.decidePayload(open, form, art), {
        decision: 'reject', versionId: open.proof.versionId, name: null, comment: null,
        uploadId: 'u', acknowledgements: [{ key: 'color.space' }], distribution: [{ page: 1, quantity: 500 }],
    });
});

test('Fehler von decide: abgelaufen, schon entschieden, überholt (mit meta.approval), unbekannt, sonst Text', () => {
    assert.deepEqual(A.errorOutcome({ code: 'PROBA__APPROVAL_EXPIRED' }), { state: 'expired' });
    assert.equal(A.errorOutcome({ code: 'PROBA__APPROVAL_DECIDED' }).reload, true);
    const sup = A.errorOutcome({ errors: [{ code: 'PROBA__APPROVAL_SUPERSEDED', meta: { approval: hint } }] });
    assert.equal(sup.approval, hint);
    assert.equal(sup.notice, 'approval.changed');
    assert.equal(A.errorOutcome({ code: 'PROBA__APPROVAL_TEXT_CHANGED' }).reload, true);
    assert.deepEqual(A.errorOutcome({ status: 404 }), { state: 'invalid' });
    assert.deepEqual(A.errorOutcome({ errors: [{ code: 'X', detail: 'Bitte' }] }), { message: 'Bitte' });
});

test('Anzeige: Kopf, Begleittext mit Absender, Zustände mit Kontakt bzw. Ergebnis', () => {
    assert.match(A.renderHead(open, ctx), /Bestellung 10063 · Position 1 · Flyer DIN A5/);
    assert.match(A.renderMessage(open, ctx), /Nachricht von Jana vom 30\. November 2026/);
    assert.match(A.renderMessage(hint, ctx), /Unsere Nachricht vom 30\. November 2026/);
    assert.doesNotMatch(A.renderMessage({ ...open, message: { text: '<script>x</script>', createdAt: open.message.createdAt } }, ctx), /<script>/);
    assert.match(A.renderStatus('expired', loadFixture('approval/abgelaufen'), ctx, 'x@y.de'), /abgelaufen\. Er galt bis 29\. November 2026\..*daten@lohndruckerei\.eu/);
    assert.match(A.renderStatus('invalid', null, ctx, 'x@y.de'), /ungültig.*x@y\.de/);
    assert.match(A.renderStatus('superseded', open, ctx), /neuere Version/);
    const ok = A.renderStatus('approved', loadFixture('approval/freigegeben'), ctx);
    assert.match(ok, /alert-success/);
    assert.match(ok, /Freigegeben von Anna Beispiel/);
    const no = A.renderStatus('rejected', loadFixture('approval/abgelehnt-mit-neuen-daten'), ctx);
    assert.match(no, /Änderungswunsch erhalten.*prüfen Ihre neue Datei/s);
    assert.match(no, /Telefonnummer war falsch/);
});

test('Korrekturabzug: je Seite eine Vorschau (Vorder-/Rückseite), PDF über pdf.js, Link zum Öffnen', () => {
    const html = A.renderProof(open, TOKEN, ctx);
    assert.match(html, /Ihr Korrekturabzug \(Version 2\)/);
    assert.match(html, /flyer-a5-korrekturabzug-v2\.pdf · 2 Seiten/);
    assert.match(html, /Seite 1 \(Vorderseite\)/);
    assert.match(html, /Seite 2 \(Rückseite\)/);
    assert.equal((html.match(/data-lp-preview-pdf=/g) || []).length, 2, 'beide Seiten über pdf.js');
    assert.match(html, /href="\/ld-proba\/approval\/a1b2[0-9a-f]+\/file"/);
    // JPG: direkt als Bild, keine Seitenbeschriftung bei einer Seite
    const jpg = A.renderProof(hint, TOKEN, ctx);
    assert.match(jpg, /<image href="\/ld-proba\/approval\/b2c3[0-9a-f]+\/file"/);
    assert.doesNotMatch(jpg, /lp-approval__page/);
    // Server-Bilder kommen von der Freigabe-Route
    const srv = { ...open, proof: { ...open.proof, preview: { server: true, browser: true, fileUrl: open.proof.preview.fileUrl } } };
    assert.match(A.renderProof(srv, TOKEN, ctx), new RegExp(`/ld-proba/approval/${TOKEN}/preview/2`));
    assert.match(P.imageUrl({ id: 'u', preview: { server: true } }), /\/ld-proba\/upload\/u\/preview\/1/, 'Upload unverändert');
    assert.equal(A.proofType('Bild.JPEG'), 'jpg');
});

test('Was gedruckt wird: Maße, Seiten, Checkliste mit Text statt nur Farbe', () => {
    const html = A.renderSummary(open, ctx);
    assert.match(html, /<dt>Endformat<\/dt><dd>148 × 210 mm<\/dd>/);
    assert.match(html, /<dt>Stückzahl<\/dt><dd>500<\/dd>/);
    assert.match(html, /<dt>Seiten<\/dt><dd>beidseitig<\/dd>/);
    assert.doesNotMatch(html, /Aufteilung/, 'eine Zeile Aufteilung wird nicht gezeigt');
    assert.match(html, /<span class="lp-sr">Bitte beachten: <\/span>Texte/);
    assert.match(A.renderSummary(hint, ctx), /<span class="lp-sr">Hinweis: <\/span>Auflösung/);
});

test('Formular: Wahl als Radiogruppe, Hinweise und Wortlaut als Häkchen, Knopf gesperrt mit Grund', () => {
    const choice = A.renderChoice(ctx);
    assert.match(choice, /<fieldset[\s\S]*<legend/);
    assert.equal((choice.match(/type="radio"/g) || []).length, 2);
    const panel = A.renderApprovePanel(hint, ctx);
    assert.equal((panel.match(/data-lp-approval-ack/g) || []).length, 2);
    assert.match(panel, /Ich habe den Korrekturabzug \(Version 1\) geprüft/);
    assert.match(panel, /<label class="form-label" for="lp-approval-name">Ihr Name \(freiwillig\)/);
    assert.match(A.renderComment({ ...open, canUpload: false }, ctx), /„Bitte das Logo etwas größer“\.<\/p>/);
    const blocked = A.renderSubmit(hint, { ...A.emptyForm(), choice: A.APPROVE }, {}, ctx);
    assert.match(blocked, /disabled aria-describedby="lp-approval-reason"/);
    assert.match(blocked, /Bitte bestätigen Sie zuerst die Hinweise\./);
    assert.match(blocked, /Jetzt zum Druck freigeben/);
    assert.match(blocked, /gilt bis 14\. Dezember 2026/);
    const reject = A.renderSubmit(open, { ...A.emptyForm(), choice: A.REJECT, comment: 'x' }, {}, ctx);
    assert.doesNotMatch(reject, /disabled/);
    assert.match(reject, /Änderungswunsch senden/);
});

test('Abgelaufener Link: neuer Link per Mail, Adresse anklickbar mit Bestellnummer im Betreff', () => {
    const expired = loadFixture('approval/abgelaufen');
    const html = A.renderStatus('expired', expired, ctx, 'x@y.de');
    assert.match(html, /Bitte schreiben Sie uns an <a href="mailto:daten@lohndruckerei\.eu\?subject=Neuer%20Freigabe-Link%20f%C3%BCr%20Bestellung%2010063">daten@lohndruckerei\.eu<\/a> mit Ihrer Bestellnummer 10063 – wir senden Ihnen dann einen neuen Link zur Freigabe\./);
    assert.doesNotMatch(html, /Bei Fragen/, 'kein allgemeiner Kontakt mehr bei abgelaufenem Link');
    assert.match(A.renderStatus('expired', { ...expired, contactEmail: undefined }, ctx, 'x@y.de'), /mailto:x@y\.de\?/);
    const evil = A.renderStatus('expired', { ...expired, contactEmail: '"><script>x</script>', orderNumber: '<b>1</b>' }, ctx);
    assert.doesNotMatch(evil, /<script>|<b>1<\/b>/);
    assert.match(A.renderStatus('invalid', null, ctx, 'x@y.de'), /Bei Fragen schreiben Sie uns an x@y\.de/, 'ungültiger Link: allgemeiner Kontakt');
});

test('Kundenkonto: eigene ID-Vorsilbe je Position, damit zwei Freigaben auf einer Seite gehen', () => {
    const c = { ...ctx, uid: 'lp-approval-abc' };
    const html = A.renderApprovePanel(hint, c) + A.renderComment(open, c) + A.renderChoice(c)
        + A.renderSubmit(hint, { ...A.emptyForm(), choice: A.APPROVE }, {}, c) + A.renderProof(open, '', c) + A.renderSummary(open, c);
    const ids = [...html.matchAll(/\b(?:id|for|aria-describedby|aria-labelledby|name)="([^"]+)"/g)].map((m) => m[1]).filter((v) => v.startsWith('lp-'));
    assert.ok(ids.length > 10);
    for (const v of ids) assert.match(v, /^lp-approval-abc-/, v);
    assert.match(A.renderChoice(ctx), /name="lp-approval-choice"/, 'Seite ohne uid wie bisher');
    assert.equal(A.proofAsUpload(open, '').preview.server, false, 'im Konto keine Server-Bilder');
});

test('Vertrag 0.5.2: Name mit customerName vorbelegt, änderbar und leerbar; ohne Namen leer', () => {
    assert.equal(A.emptyForm(open).name, 'Anna Beispiel');
    assert.equal(A.emptyForm({ ...open, customerName: null }).name, '');
    assert.equal(A.emptyForm().name, '');
    const panel = A.renderApprovePanel(open, ctx);
    assert.match(panel, /id="lp-approval-name" maxlength="255" autocomplete="name" value="Anna Beispiel"/);
    assert.match(panel, /Aus Ihrer Bestellung übernommen/);
    const empty = A.renderApprovePanel({ ...open, customerName: null }, ctx);
    assert.match(empty, /value=""/);
    assert.match(empty, /Zum Beispiel „Anna Beispiel“/);
    assert.doesNotMatch(A.renderApprovePanel({ ...open, customerName: '"><script>x</script>' }, ctx), /<script>/);
    // Der Kunde ändert den Namen oder löscht ihn: gesendet wird, was im Feld steht
    const form = { ...A.emptyForm(open), choice: A.APPROVE, confirmed: true };
    assert.equal(A.decidePayload(open, form).name, 'Anna Beispiel');
    assert.equal(A.decidePayload(open, { ...form, name: 'Ben Muster' }).name, 'Ben Muster');
    assert.equal(A.decidePayload(open, { ...form, name: '  ' }).name, null);
});

test('Testbetrieb: freigeben (Hash, Hinweise), danach entschieden; Token wählt Beispielfall', async () => {
    const client = new FakeClient({ fixtures: fx });
    const a = await client.approval('hinweis');
    assert.equal(a.state, 'open');
    const body = { decision: 'approve', versionId: a.proof.versionId, approvalTextHash: a.approvalText.hash, acknowledgements: [] };
    await assert.rejects(client.decideApproval('hinweis', body), (e) => e.code === 'PROBA__APPROVAL_MISSING');
    await assert.rejects(client.decideApproval('hinweis', { ...body, approvalTextHash: '0'.repeat(64) }), (e) => e.status === 409 && e.code === 'PROBA__APPROVAL_TEXT_CHANGED');
    await assert.rejects(client.decideApproval('hinweis', { ...body, versionId: 'f'.repeat(32) }), (e) => e.code === 'PROBA__APPROVAL_SUPERSEDED' && e.errors[0].meta.approval?.state === 'open');
    const done = await client.decideApproval('hinweis', { ...body, acknowledgements: [{ key: 'image.resolution' }, { key: 'color.space' }], name: 'Anna' });
    assert.equal(done.state, 'approved');
    assert.equal(done.decision.name, 'Anna');
    assert.equal((await client.approval('hinweis')).state, 'approved');
    await assert.rejects(client.decideApproval('hinweis', body), (e) => e.status === 410 && e.code === 'PROBA__APPROVAL_DECIDED');
    await assert.rejects(client.approval('unbekannt'), (e) => e.status === 404);
    await assert.rejects(client.decideApproval('abgelaufen', body), (e) => e.code === 'PROBA__APPROVAL_EXPIRED');
    assert.equal((await client.approval('ueberholt')).state, 'superseded');
});

test('Testbetrieb: ändern ohne Kommentar 422, mit neuer Datei (Ziel approvalToken) und Hinweisen abgelehnt', async () => {
    const client = new FakeClient({ fixtures: fx });
    const a = await client.approval(TOKEN);
    const base = { decision: 'reject', versionId: a.proof.versionId };
    await assert.rejects(client.decideApproval(TOKEN, base), (e) => e.code === 'PROBA__COMMENT_REQUIRED');
    const { uploadId } = await U.uploadFile(client, fakeFile('flyer-rgb.pdf'), { target: { approvalToken: TOKEN } });
    await assert.rejects(client.decideApproval(TOKEN, { ...base, uploadId }), (e) => e.code === 'PROBA__APPROVAL_MISSING');
    const done = await client.decideApproval(TOKEN, { ...base, uploadId, acknowledgements: [{ key: 'color.space' }] });
    assert.equal(done.state, 'rejected');
    assert.equal(done.decision.newVersion, true);
    assert.equal(RS.targetKey({ approvalToken: 'abc' }), 'approval:abc');
});

test('Texte: Twig reicht genau vorhandene Schlüssel durch, de-DE und en-GB vollständig; Upload mit approvalToken', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-proba/approval.html.twig');
    const page = readSource('src/Resources/views/storefront/page/ld-proba/approval.html.twig');
    assert.match(page, /component\/ld-proba\/approval\.html\.twig' with \{\s*lpToken: token,\s*lpApproval: approval,\s*lpTitle: true/);
    const keys = [...twig.match(/lpApprovalKeys = \[([\s\S]*?)\]/)[1].matchAll(/'([^']+)'/g)].map((m) => `approval.${m[1]}`);
    const en = flatten(loadSnippets('en-GB').ldProba.approval, 'approval');
    for (const k of keys) { assert.ok(de[k], `de ${k}`); assert.ok(en[k], `en ${k}`); }
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/approval.js') + readSource('src/Resources/app/storefront/src/ld-proba-upload/approval.plugin.js');
    for (const m of src.matchAll(/'(approval\.[a-zA-Z.]+)'/g)) assert.ok(keys.includes(m[1]), m[1]);
    for (const b of ['choose', 'acknowledgement', 'confirm', 'uploading', 'approval', 'question', 'comment']) assert.ok(keys.includes(`approval.blocked.${b}`), b);
    for (const s of ['ok', 'warning', 'info']) assert.ok(keys.includes(`approval.checkStatus.${s}`), s);
    for (const k of ['preview.alt', 'preview.trim', 'preview.pdfError']) assert.match(twig, new RegExp(`'${k.replace('.', '\\.')}'`));
    assert.match(twig, /lpTarget: lpOrderLineItemId \? \{ orderLineItemId: lpOrderLineItemId \} : \{ approvalToken: lpToken \}/);
    assert.match(twig, /data-ld-proba-approval /);
    assert.match(readSource('src/Resources/app/storefront/src/main.js'), /'LdProbaApproval'[\s\S]*'\[data-ld-proba-approval\]'/);
});
