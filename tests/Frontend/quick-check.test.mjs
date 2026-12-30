// Schnellprüfung (F2, S1–S5, S8, S9): Auswertung und Anzeige über alle Beispielfälle aus docs/contract/fixtures.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { readdirSync } from 'node:fs';
import { flatten, loadFakeFixtures, loadSnippets, readSource, ROOT, SRC, UPLOAD_FIXTURES } from './helpers.mjs';

const Q = await import(join(SRC, 'quick-check.js'));
const RC = await import(join(SRC, 'render-check.js'));
const R = await import(join(SRC, 'render.js'));
const V = await import(join(SRC, 'validate.js'));
const { fakeFixtureFor } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const de = flatten(loadSnippets('de-DE').ldProba.upload);
const t = R.translator(de);
const ctx = { formats: V.allowedFormats(fx.options), options: fx.options, t, locale: 'de-DE' };
const entry = (upload, extra = {}) => ({ id: 'e1', name: upload.fileName, size: upload.size, status: 'done', upload, loaded: upload.size, ...extra });

test('alle Upload-Beispielfälle sind im Testbetrieb eingebunden', () => {
    const files = readdirSync(join(ROOT, 'docs/contract/fixtures/upload')).map((f) => f.replace(/\.json$/, '')).sort();
    assert.deepEqual(Object.values(UPLOAD_FIXTURES).sort(), files);
    const src = readSource('src/Resources/app/storefront/src/ld-proba-upload/fake-fixtures.js');
    for (const [name, file] of Object.entries(UPLOAD_FIXTURES)) {
        assert.match(src, new RegExp(`import ${name} from '[./]+/docs/contract/fixtures/upload/${file}\\.json'`), name);
    }
});

test('Gesamtstatus und Reihenfolge: Fehler vor Hinweisen vor „später“, in Ordnung getrennt', () => {
    const u = fx.uploads.ohneBeschnittRgb;
    assert.equal(Q.overallStatus(u), 'error');
    const g = Q.groupResults(u);
    assert.deepEqual(g.attention.map((r) => `${r.status}:${r.key}`), ['error:bleed.present', 'warning:color.space']);
    assert.deepEqual(g.ok.map((r) => r.key), ['file.type', 'format.size', 'pages.count']);
    assert.equal(Q.overallStatus(fx.uploads.zipTakeover), 'skipped');
    assert.equal(Q.overallStatus(fx.uploads.epsOhneVorschau), 'not_checked');
    assert.equal(Q.overallStatus({ quickCheck: { results: [{ status: 'ok' }, { status: 'warning' }] } }), 'warning');
    assert.equal(Q.overallStatus(null), null);
});

test('Kundenfreigabe (S9): RGB bzw. RGB + geringe Auflösung; offen bis bestätigt', () => {
    assert.deepEqual(Q.approvalKeys(fx.uploads.ohneBeschnittRgb), ['color.space']);
    assert.deepEqual(Q.approvalKeys(fx.uploads.jpgAufloesung), ['image.resolution', 'color.space']);
    assert.deepEqual(Q.approvalKeys(fx.uploads.pdfOk), []);
    const e = entry(fx.uploads.jpgAufloesung);
    assert.deepEqual(Q.openApprovals(e), ['image.resolution', 'color.space']);
    e.acks = Q.toggleAck(e.acks, 'color.space', true);
    assert.deepEqual(Q.openApprovals(e), ['image.resolution']);
    e.acks = Q.toggleAck(e.acks, 'image.resolution', true);
    assert.deepEqual(Q.openApprovals(e), []);
    assert.deepEqual(Q.acknowledgements([{ ...e, upload: { ...e.upload, id: 'u1' } }]), [{ uploadId: 'u1', key: 'color.space' }, { uploadId: 'u1', key: 'image.resolution' }]);
    e.acks = Q.toggleAck(e.acks, 'color.space', false);
    assert.deepEqual(Q.openApprovals(e), ['color.space']);
    // Bestätigungen zu Hinweisen, die es nicht (mehr) gibt, gehen nicht mit
    assert.deepEqual(Q.acknowledgements([{ ...entry(fx.uploads.pdfOk), acks: ['color.space'] }]), []);
});

test('Anzeige: Zusammenfassung, Ampel mit Symbol + Text, „Was tun?“, Häkchen nur bei Freigabepflicht', () => {
    const html = RC.renderCheck(entry(fx.uploads.ohneBeschnittRgb), ctx);
    assert.match(html, /Schnellprüfung:/);
    assert.match(html, /Die Datei hat Fehler\. .* Bitte bestätigen Sie noch 1 Hinweis\(e\)\./);
    assert.match(html, /<span class="lp-sr">Fehler: <\/span>Es fehlt der Beschnitt\./);
    assert.match(html, /<strong>Was tun\?<\/strong> Bitte legen Sie 5 mm Beschnitt/);
    assert.equal((html.match(/type="checkbox"/g) || []).length, 1);
    assert.match(html, /data-lp-ack-key="color\.space"/);
    assert.match(html, /Ich habe den Hinweis gelesen und möchte so drucken\./);
    assert.match(html, /<details class="lp-check__ok"><summary>3 Punkte in Ordnung<\/summary>/);
    const acked = RC.renderCheck(entry(fx.uploads.ohneBeschnittRgb, { acks: ['color.space'] }), ctx);
    assert.match(acked, /data-lp-ack-key="color\.space" checked/);
    assert.doesNotMatch(acked, /Bitte bestätigen Sie noch/);
});

test('Anzeige: alles in Ordnung ohne Einklappen; offene Daten; EPS „prüfen wir später“', () => {
    const ok = RC.renderCheck(entry(fx.uploads.pdfOk), ctx);
    assert.match(ok, /Alles in Ordnung\./);
    assert.doesNotMatch(ok, /<details/);
    assert.equal((ok.match(/lp-check__item is-ok/g) || []).length, 5);
    assert.match(RC.renderCheck(entry(fx.uploads.zipTakeover), ctx), /Übernahme offener Daten: Wir prüfen und bearbeiten Ihre Datei nach der Bestellung/);
    const eps = RC.renderCheck(entry(fx.uploads.epsOhneVorschau), ctx);
    assert.match(eps, /Einige Punkte prüfen wir nach der Bestellung\./);
    assert.match(eps, /<span class="lp-sr">Prüfen wir später: <\/span>Den Beschnitt prüfen wir/);
});

test('Zeile einer fertigen Datei: Symbol nach der Prüfung, „Hochgeladen“ nur grün, wenn in Ordnung', () => {
    const icon = (u) => R.renderItem(entry(u), ctx).match(/class="lp-upload__item [^"]*"[\s\S]*?lp-upload__item-icon" aria-hidden="true">([^<]*)</);
    assert.equal(icon(fx.uploads.pdfOk)[1], '✓');
    assert.equal(icon(fx.uploads.ohneBeschnittRgb)[1], '✕');
    assert.equal(icon(fx.uploads.jpgAufloesung)[1], '!');
    assert.equal(icon(fx.uploads.epsOhneVorschau)[1], '○');
    assert.match(R.renderItem(entry(fx.uploads.ohneBeschnittRgb), ctx), /is-done is-check-error/);
    assert.match(R.renderItem(entry(fx.uploads.pdfOk), ctx), /lp-upload__item-status text-success/);
    assert.doesNotMatch(R.renderItem(entry(fx.uploads.ohneBeschnittRgb), ctx), /text-success/);
    assert.match(R.renderItem(entry(fx.uploads.ohneBeschnittRgb), ctx), /data-lp-check/);
});

test('jeder Status hat Texte (Zusammenfassung und Bildschirmleser)', () => {
    for (const s of ['ok', 'warning', 'error', 'not_checked', 'skipped']) {
        assert.ok(de[`check.summary.${s}`], s);
        assert.ok(de[`check.status.${s}`], s);
    }
});

test('Testbetrieb: Beispielfall nach Dateiname bzw. Endung', () => {
    const cases = {
        'schild.pdf': 'pdfOk', 'schild-rgb.pdf': 'ohneBeschnittRgb', 'ohne-beschnitt.pdf': 'ohneBeschnittRgb',
        'aufkleber-3-seiten.pdf': 'dreiSeiten', 'flyer-4-4.pdf': 'beidseitigEineSeite', 'folie-kontur.pdf': 'konturUnklar',
        'folie-ohne-kontur.pdf': 'freiformOhneKontur', 'foto.JPG': 'jpgAufloesung', 'bild.png': 'jpgAufloesung',
        'logo.eps': 'epsOhneVorschau', 'logo.ai': 'epsOhneVorschau', 'daten.zip': 'pdfOk',
    };
    for (const [name, fixture] of Object.entries(cases)) assert.equal(fakeFixtureFor(name), fixture, name);
    // Offene Daten hängen an der Daten-Option, nicht am Format: jede Datei ohne automatische Prüfung
    for (const name of ['layout.indd', 'schild.pdf', 'foto.jpg', 'daten.zip']) assert.equal(fakeFixtureFor(name, { takeover: true }), 'zipTakeover', name);
});

test('Formatabweichung: Entscheidung „Endformat übernehmen / beibehalten“ (Store-API 0.9.4)', () => {
    const upload = { id: 'u1', fileName: 'a.pdf', size: 1, quickCheck: { status: 'error', results: [
        { key: 'format.size', status: 'error', message: 'Die Datei ist 500 × 300 mm groß.', suggestion: { widthMm: 500, heightMm: 300.5 } },
    ] } };
    const inConfigurator = RC.renderCheck(entry(upload), { ...ctx, adoptFormat: true });
    assert.match(inConfigurator, /data-lp-adopt-format="e1"[^>]*data-lp-w="500"[^>]*data-lp-h="300.5"/);
    assert.match(inConfigurator, /Endformat aus Datei übernehmen \(500 × 300,5 mm\)/);
    assert.match(inConfigurator, /data-lp-keep-format="e1"/);
    // Warenkorb/Konto: nur „beibehalten“
    const inCart = RC.renderCheck(entry(upload), { ...ctx, adoptFormat: false });
    assert.doesNotMatch(inCart, /data-lp-adopt-format/);
    assert.match(inCart, /data-lp-keep-format/);
    // nach „beibehalten“: nur noch ein Hinweis (Auftrag 30.12.), keine Knöpfe mehr
    const full = { ...upload, quickCheck: { status: 'error', results: [
        { ...upload.quickCheck.results[0], fix: 'Bitte neu hochladen', expected: { widthMm: 600, heightMm: 500 } },
        { key: 'format.ratio', status: 'warning', message: 'Verhältnis weicht ab' },
    ] } };
    const keptEntry = entry(full, { formatKept: true });
    const kept = RC.renderCheck(keptEntry, { ...ctx, adoptFormat: true });
    assert.match(kept, /Sie behalten das angegebene Format 600 × 500 mm bei\./);
    assert.doesNotMatch(kept, /Format falsch|Bitte neu hochladen|is-error|data-lp-adopt-format|data-lp-keep-format/);
    assert.equal(Q.shownUpload(keptEntry).quickCheck.status, 'warning');
    assert.equal(full.quickCheck.status, 'error', 'gespeichertes Ergebnis bleibt');
    assert.match(RC.renderCheck(entry(full), ctx), /is-error/, 'vor der Wahl wie bisher');
    // ein anderer echter Fehler derselben Datei bleibt rot
    const other = { ...full, quickCheck: { status: 'error', results: [...full.quickCheck.results, { key: 'fonts.embedded', status: 'error', message: 'Schrift fehlt' }] } };
    assert.equal(Q.shownUpload(entry(other, { formatKept: true })).quickCheck.status, 'error');
    // ohne Vorschlag keine Entscheidung
    const plain = { ...upload, quickCheck: { status: 'error', results: [{ key: 'format.size', status: 'error', message: 'x' }] } };
    assert.doesNotMatch(RC.renderCheck(entry(plain), { ...ctx, adoptFormat: true }), /data-lp-adopt-format/);
});

test('Formatabweichung bei gleichem Seitenverhältnis: dritter Knopf „hochskalieren“ (F-3, Benutzer 20.12.)', () => {
    const upload = { id: 'u1', fileName: 'a.pdf', size: 1, quickCheck: { status: 'warning', results: [
        { key: 'format.size', status: 'warning', message: 'wird skaliert', suggestion: { widthMm: 250, heightMm: 250 }, expected: { widthMm: 500, heightMm: 500 } },
    ] } };
    const html = RC.renderCheck(entry(upload), { ...ctx, adoptFormat: true });
    assert.match(html, /data-lp-scale-format="e1"/);
    assert.match(html, /Auf Endformat hochskalieren \(500 × 500 mm\)/);
    assert.match(html, /data-lp-adopt-format/);
    assert.match(html, /data-lp-keep-format/);
    const done = RC.renderCheck(entry(upload, { formatScaled: true }), { ...ctx, adoptFormat: true });
    assert.match(done, /Wir vergrößern Ihre Datei auf 500 × 500 mm/);
    assert.doesNotMatch(done, /data-lp-scale-format|data-lp-keep-format/);
    // anderes Seitenverhältnis (Fehler): kein Hochskalieren
    const wrong = { ...upload, quickCheck: { status: 'error', results: [{ ...upload.quickCheck.results[0], status: 'error' }] } };
    assert.doesNotMatch(RC.renderCheck(entry(wrong), { ...ctx, adoptFormat: true }), /data-lp-scale-format/);
});
