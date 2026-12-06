// Seite „Neue Druckdaten hochladen“ aus dem Link der Fehlermeldung (K1, Vertrag 0.3, artwork-link.schema.json).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadFakeFixtures, loadFixture, loadSnippets, readSource, SRC } from './helpers.mjs';

const K = await import(join(SRC, 'link.js'));
const R = await import(join(SRC, 'render.js'));
const U = await import(join(SRC, 'uploader.js'));
const RS = await import(join(SRC, 'resume-store.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const link = loadFixture('link/fehlermeldung-offen');
const de = flatten(loadSnippets('de-DE').ldProba.upload);
const ctx = { t: R.translator(de), locale: 'de-DE' };
const fakeFile = (name, size = 1024) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a }) });

test('Zustand der Seite: offen, benutzt, abgelaufen, ungültig, ohne Upload', () => {
    assert.equal(K.pageState(link), 'open');
    assert.equal(K.pageState({ ...link, state: 'used' }), 'used');
    assert.equal(K.pageState({ ...link, state: 'expired' }), 'expired');
    assert.equal(K.pageState(null), 'invalid');
    assert.equal(K.pageState({ ...link, canUpload: false }), 'closed');
});

test('„Neue Daten senden“ erst mit fertiger Datei und bestätigten Hinweisen; Body wie im Vertrag', () => {
    assert.equal(K.attachBlocker({ uploadIds: [] }), 'noFile');
    assert.equal(K.attachBlocker({ uploadIds: ['u'], uploading: true }), 'uploading');
    assert.equal(K.attachBlocker({ uploadIds: ['u'], openApprovals: 1 }), 'approval');
    assert.equal(K.attachBlocker({ uploadIds: ['u'], openApprovals: 0 }), null);
    assert.deepEqual(K.attachPayload({ uploadIds: ['u'], acknowledgements: [{ uploadId: 'u', key: 'color.space' }, { uploadId: 'x', key: 'y' }] }),
        { uploadId: 'u', acknowledgements: [{ key: 'color.space' }] });
});

test('Anzeige: Bestellung, Fehlermeldung mit Absätzen, abgelehnte Datei ohne Häkchen, Sollwerte mit Dateigröße', () => {
    assert.match(K.renderHead(link, ctx), /Bestellung 10057 · Position 1 · Aluverbund 1000 × 700 mm, 5 Stück/);
    const html = K.renderProblem(link, ctx);
    assert.equal((html.match(/<p>/g) || []).length >= 2, true, 'zwei Absätze');
    assert.match(html, /Unsere Nachricht vom 30\. November 2026/);
    assert.match(html, /Bisherige Datei: schild-ohne-beschnitt\.pdf/);
    assert.match(html, /Es fehlt der Beschnitt\./);
    assert.doesNotMatch(html, /type="checkbox"/);
    assert.match(html, /<dt>Endformat<\/dt><dd>1\.000 × 700 mm<\/dd>/);
    assert.match(html, /5 mm je Seite \(Datei 1\.010 × 710 mm\)/);
    assert.match(html, /<dt>Seiten<\/dt><dd>einseitig<\/dd>/);
    const xss = K.renderProblem({ ...link, message: { text: '<script>x</script>', createdAt: link.message.createdAt } }, ctx);
    assert.doesNotMatch(xss, /<script>/);
});

test('Anzeige: Zustände ohne Upload mit anderem Weg; „Neue Daten senden“ gesperrt mit Grund', () => {
    assert.match(K.renderClosed('invalid', null, ctx, 'daten@x.de'), /ungültig.*daten@x\.de/);
    assert.match(K.renderClosed('expired', link, ctx, 'daten@x.de'), /abgelaufen\. Er galt bis 14\. Dezember 2026\./);
    assert.match(K.renderClosed('used', link, ctx, 'daten@x.de'), /alert-success/);
    assert.doesNotMatch(K.renderClosed('used', link, ctx, 'daten@x.de'), /daten@x\.de/);
    const blocked = K.renderAttach({ uploadIds: [] }, ctx, link.expiresAt, 'de-DE');
    assert.match(blocked, /data-lp-link-attach disabled aria-describedby="lp-link-attach-reason"/);
    assert.match(blocked, /Bitte laden Sie zuerst die neue Datei hoch\./);
    assert.match(blocked, /gilt bis 14\. Dezember 2026/);
    assert.doesNotMatch(K.renderAttach({ uploadIds: ['u'] }, ctx, null, 'de-DE'), /disabled/);
});

test('Testbetrieb: hochladen mit Ziel linkToken, ohne Bestätigung 422, mit Bestätigung benutzt, danach 410', async () => {
    const client = new FakeClient({ fixtures: fx });
    const { uploadId } = await U.uploadFile(client, fakeFile('schild-rgb.pdf'), { target: { linkToken: 't'.repeat(40) } });
    await assert.rejects(client.attachArtworkLink('t'.repeat(40), { uploadId, acknowledgements: [] }), (e) => e.code === 'PROBA__APPROVAL_MISSING');
    const used = await client.attachArtworkLink('t'.repeat(40), { uploadId, acknowledgements: [{ key: 'color.space' }] });
    assert.equal(used.state, 'used');
    assert.equal(used.uploads[0].id, uploadId);
    await assert.rejects(client.attachArtworkLink('t'.repeat(40), { uploadId, acknowledgements: [] }), (e) => e.status === 410);
    await assert.rejects(client.artworkLink('unbekannt'), (e) => e.status === 404);
    assert.equal((await client.artworkLink('abgelaufen')).state, 'expired');
    assert.equal(RS.targetKey({ linkToken: 'abc' }), 'link:abc');
});

test('Texte: Twig reicht genau vorhandene Schlüssel durch, de-DE und en-GB vollständig', () => {
    const twig = readSource('src/Resources/views/storefront/page/ld-proba/artwork-link.html.twig');
    const keys = [...twig.match(/lpLinkKeys = \[([\s\S]*?)\]/)[1].matchAll(/'([^']+)'/g)].map((m) => `link.${m[1]}`);
    const en = flatten(loadSnippets('en-GB').ldProba.upload);
    for (const k of keys) { assert.ok(de[k], `de ${k}`); assert.ok(en[k], `en ${k}`); }
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/link.js') + readSource('src/Resources/app/storefront/src/ld-proba-upload/link.plugin.js');
    for (const m of src.matchAll(/'(link\.[a-zA-Z.]+)'/g)) assert.ok(keys.includes(m[1]), m[1]);
    for (const b of ['noFile', 'uploading', 'approval']) assert.ok(keys.includes(`link.attachBlocked.${b}`), b);
    assert.match(twig, /lpTarget: \{ linkToken: token \}/);
    assert.match(twig, /X-Robots-Tag: noindex, nofollow/, 'Suchmaschinen-Sperre kommt von der Route');
});

test('abgelehnte Datei: nur Fehler und Hinweise mit „Was tun?“, kein „Alles in Ordnung“', () => {
    const ok = { ...link, rejectedFile: { fileName: 'schild.pdf', quickCheck: { status: 'ok', results: [{ key: 'file.type', status: 'ok', message: 'PDF erkannt.' }] } } };
    const html = K.renderProblem(ok, ctx);
    assert.match(html, /Bisherige Datei: schild\.pdf/);
    assert.doesNotMatch(html, /Alles in Ordnung|PDF erkannt/);
    const err = K.renderProblem(link, ctx);
    assert.match(err, /<span class="lp-sr">Fehler: <\/span>Es fehlt der Beschnitt\./);
    assert.match(err, /Was tun\?<\/strong> Bitte legen Sie 5 mm Beschnitt/);
});

test('Vertrag 0.4: Frage offen sperrt „Neue Daten senden“; Aufteilung und Antworten gehen ohne uploadId mit', () => {
    assert.equal(K.attachBlocker({ uploadIds: ['u'], openApprovals: 0, questionOpen: true }), 'question');
    const body = K.attachPayload({ uploadIds: ['u'], acknowledgements: [], distribution: [{ page: 1, quantity: 5 }], answers: [{ key: 'pages.sides', answer: 'back_same' }] });
    assert.deepEqual(body, { uploadId: 'u', acknowledgements: [], distribution: [{ page: 1, quantity: 5 }], answers: [{ key: 'pages.sides', answer: 'back_same' }] });
    assert.deepEqual(Object.keys(K.attachPayload({ uploadIds: ['u'] })), ['uploadId', 'acknowledgements']);
    assert.match(K.renderAttach({ uploadIds: ['u'], questionOpen: true }, ctx, null, 'de-DE'), /Bitte beantworten Sie zuerst die Frage/);
});

test('Vertrag 0.6: schon übergeben → Hinweis zum Datentausch, Knopf „Tausch anfragen“, eigene Bestätigung', () => {
    const ex = loadFixture('link/datentausch');
    assert.equal(K.isExchange(ex), true);
    assert.equal(K.isExchange(link), false, 'ohne Feld wie bisher');
    assert.equal(K.pageState(ex), 'open', 'Link bleibt offen');
    assert.match(K.renderExchangeNotice(ex, ctx), /alert-info" role="status".*schon in der Produktion.*Anfrage zum Tausch/);
    assert.equal(K.renderExchangeNotice(link, ctx), '');
    const attach = K.renderAttach({ uploadIds: ['u'] }, ctx, null, 'de-DE', true);
    assert.match(attach, />Tausch anfragen</);
    assert.match(attach, /Bis wir entschieden haben, gilt die bisherige Datei/);
    assert.match(K.renderAttach({ uploadIds: ['u'] }, ctx, null, 'de-DE'), />Neue Daten senden</);
    assert.match(K.renderClosed('used', { ...ex, state: 'used' }, ctx, 'x@y.de'), /alert-success.*Anfrage zum Datentausch ist angekommen/);
    assert.match(K.renderClosed('used', { ...link, state: 'used' }, ctx, 'x@y.de'), /neuen Druckdaten sind bei uns angekommen/);
});

test('Testbetrieb 0.6: Token „tausch“ liefert den Beispielfall Datentausch, attach danach benutzt', async () => {
    const client = new FakeClient({ fixtures: fx });
    const l = await client.artworkLink('tausch');
    assert.deepEqual(l, loadFixture('link/datentausch'));
    assert.equal(l.exchange, true);
    assert.equal(l.state, 'open');
    assert.match(K.renderHead(l, ctx), /Position 3 · Weiße Folie mit Druck 1000 × 1000 mm/);
    assert.equal((await client.artworkLink('anderer')).exchange, undefined, 'andere Token wie bisher');
    const { uploadId } = await U.uploadFile(client, fakeFile('schild.pdf'), { target: { linkToken: 'tausch' } });
    const used = await client.attachArtworkLink('tausch', { uploadId });
    assert.equal(used.state, 'used');
    assert.equal(used.exchange, true);
});

test('Vertrag 0.4: Sicherheitsabstand aus den Sollwerten der Link-Seite', () => {
    assert.match(K.renderProblem(link, ctx), /<dt>Sicherheitsabstand<\/dt><dd>3 mm vom Rand – wichtige Inhalte bitte innerhalb<\/dd>/);
    const without = { ...link, target: { ...link.target, safetyMm: undefined } };
    assert.doesNotMatch(K.renderProblem(without, ctx), /Sicherheitsabstand/);
});

test('Testbetrieb 0.4: attach mit offener Rückseiten-Frage → 422 ANSWER_MISSING, mit Antwort benutzt; falsche Summe → 422', async () => {
    const client = new FakeClient({ fixtures: fx });
    const { uploadId } = await U.uploadFile(client, fakeFile('flyer-4-4.pdf'), { target: { linkToken: 'x'.repeat(40) } });
    await assert.rejects(client.attachArtworkLink('x'.repeat(40), { uploadId }), (e) => e.code === 'PROBA__ANSWER_MISSING');
    const used = await client.attachArtworkLink('x'.repeat(40), { uploadId, answers: [{ key: 'pages.sides', answer: 'back_same' }] });
    assert.equal(used.state, 'used');
    const c2 = new FakeClient({ fixtures: fx });
    const three = await U.uploadFile(c2, fakeFile('aufkleber-3-seiten.pdf'), { target: { linkToken: 'y'.repeat(40) } });
    await assert.rejects(c2.attachArtworkLink('y'.repeat(40), { uploadId: three.uploadId, distribution: [{ page: 1, quantity: 1 }] }), (e) => e.code === 'PROBA__DISTRIBUTION_SUM');
});

