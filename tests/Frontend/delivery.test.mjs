// Lieferweg je Position (F3, U4, U5, U10): Pflichtwahl, anderer Weg mit Dienst, Liefertermin-Hinweis, Speichern.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, GB, loadFakeFixtures, loadFixture, loadSnippets, SRC } from './helpers.mjs';

const D = await import(join(SRC, 'delivery.js'));
const RD = await import(join(SRC, 'render-delivery.js'));
const R = await import(join(SRC, 'render.js'));
const V = await import(join(SRC, 'validate.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const fx = loadFakeFixtures();
const de = flatten(loadSnippets('de-DE').ldProba.upload);
const en = flatten(loadSnippets('en-GB').ldProba.upload);
const ctx = { formats: V.allowedFormats(fx.options), options: fx.options, t: R.translator(de), locale: 'de-DE' };
const state = (delivery, external = {}, deliveryNote = null) => ({ delivery, external: { channel: null, note: '', ...external }, deliveryNote });

test('Pflichtwahl: ohne Wahl fehlt etwas, anderer Weg braucht einen Dienst', () => {
    assert.equal(D.deliveryMissing(D.emptyDelivery()), 'choose');
    assert.equal(D.deliveryMissing(state('upload')), null);
    assert.equal(D.deliveryMissing(state('later')), null);
    assert.equal(D.deliveryMissing(state('external')), 'channel');
    assert.equal(D.deliveryMissing(state('external', { channel: 'wetransfer' })), null);
    assert.equal(D.deliveryMissing(state('irgendwas')), 'choose');
});

test('Payload für PATCH: nur Vollständiges, Hinweis gekürzt und ohne Leerraum, external null bei anderen Wegen', () => {
    assert.equal(D.deliveryPayload(D.emptyDelivery()), null);
    assert.deepEqual(D.deliveryPayload(state('later')), { delivery: 'later', external: null });
    assert.deepEqual(D.deliveryPayload(state('upload')), { delivery: 'upload', external: null });
    assert.deepEqual(D.deliveryPayload(state('external')), { delivery: null, external: null }, 'ohne Dienst: noch nicht gewählt');
    assert.deepEqual(D.deliveryPayload(state('external', { channel: 'mail', note: '  ' })), { delivery: 'external', external: { channel: 'mail' } });
    const long = 'x'.repeat(600);
    assert.equal(D.deliveryPayload(state('external', { channel: 'link', note: long })).external.note.length, 500);
});

test('Stand aus /cart/artwork: Beispielfall „später“ mit Liefertermin-Hinweis, fehlende Wahl', () => {
    const cart = loadFixture('cart/hinweis-freigabe-offen-und-spaeter');
    const later = D.deliveryFromItem(cart.items[1]);
    assert.equal(later.delivery, 'later');
    assert.match(later.deliveryNote, /Liefertermin gilt ab Eingang/);
    assert.equal(D.deliveryFromItem(cart.items[0]).delivery, 'upload');
    const open = loadFixture('cart/zwei-positionen-eine-offen').items.find((i) => i.state === 'choice_missing');
    assert.equal(D.deliveryFromItem(open).delivery, null);
    assert.deepEqual(D.deliveryFromItem(null), D.emptyDelivery());
});

test('Ablagefläche nur bei „Jetzt hochladen“ oder noch ohne Wahl; Liefertermin ab Dateneingang bei später/anderer Weg', () => {
    assert.equal(D.showUploadArea(D.emptyDelivery()), true);
    assert.equal(D.showUploadArea(state('upload')), true);
    assert.equal(D.showUploadArea(state('later')), false);
    assert.equal(D.showUploadArea(state('external')), false);
    assert.equal(D.dependsOnArrival(state('later')), true);
    assert.equal(D.dependsOnArrival(state('upload')), false);
});

test('Anzeige: Radiogruppe mit Pflicht-Kennzeichen, keine Vorauswahl; Wahl wird markiert', () => {
    const html = RD.renderDeliveryFieldset(D.emptyDelivery(), ctx, 'p');
    assert.match(html, /<fieldset class="lp-delivery"/);
    assert.match(html, /Wie kommen Ihre Druckdaten zu uns\?/);
    assert.match(html, /\(Pflichtangabe\)/);
    assert.equal((html.match(/type="radio"/g) || []).length, 3);
    assert.doesNotMatch(html, /checked/);
    assert.match(RD.renderDeliveryFieldset(state('later'), ctx, 'p'), /value="later" data-lp-delivery-choice checked/);
    assert.equal(RD.deliveryMissingText(D.emptyDelivery(), ctx), 'Bitte wählen Sie, wie die Druckdaten zu uns kommen.');
    assert.equal(RD.deliveryMissingText(state('upload'), ctx), '');
});

test('Anzeige anderer Weg: Dienste aus den Einstellungen, Mailadresse, Bitte um Bestellnummer, Liefertermin-Hinweis', () => {
    const html = RD.renderDeliveryDetail(state('external', { channel: 'link', note: 'https://x' }), ctx, 'p');
    for (const c of fx.options.external.channels) assert.match(html, new RegExp(`value="${c.key}"`));
    assert.match(html, /value="link" selected/);
    assert.match(html, /Bitte senden Sie die Druckdaten an <a class="lp-delivery__mail" href="mailto:daten@lohndruckerei\.eu">daten@lohndruckerei\.eu<\/a>\./);
    assert.equal((html.match(/daten@lohndruckerei\.eu/g) || []).length, 2, 'Adresse nur einmal sichtbar (Link + Text)');
    assert.match(html, /Bestellnummer/);
    assert.match(html, /value="https:\/\/x"/);
    assert.match(html, /Der Liefertermin gilt ab Eingang der Druckdaten\./);
    const later = RD.renderDeliveryDetail(state('later', {}, 'Ab Eingang: Do, 03.12.2026.'), ctx, 'p');
    assert.match(later, /Kundenkonto/);
    assert.match(later, /Ab Eingang: Do, 03\.12\.2026\./);
    assert.equal(RD.renderDeliveryDetail(state('upload'), ctx, 'p'), '');
});

test('zu große Datei: Zeile schlägt den anderen Weg vor', () => {
    const html = R.renderItem({ id: 'a', name: 'riesig.pdf', size: 3 * GB, status: 'rejected', code: 'tooLarge', meta: {} }, ctx);
    assert.match(html, /data-lp-suggest-external>Auf anderem Weg senden</);
    assert.doesNotMatch(R.renderItem({ id: 'b', name: 'x.docx', size: 1, status: 'rejected', code: 'format', meta: {} }, ctx), /suggest-external/);
});

test('Texte für alle Wahlmöglichkeiten und fehlenden Angaben in de-DE und en-GB', () => {
    for (const k of [...D.DELIVERY.map((d) => `delivery.${d}`), 'delivery.missing.choose', 'delivery.missing.channel']) {
        assert.ok(de[k], k);
        assert.ok(en[k], k);
    }
});

test('Testbetrieb: Wahl speichern, Liefertermin-Hinweis zurück, Stand nach „Neuladen“ aus /cart/artwork', async () => {
    const m = new Map();
    const storage = { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k) };
    const a = new FakeClient({ fixtures: fx, storage });
    const item = await a.updateLineItemArtwork('li1', { delivery: 'external', external: { channel: 'wetransfer' } });
    assert.equal(item.state, 'external');
    assert.match(item.deliveryNote, /Liefertermin/);
    const upload = await a.updateLineItemArtwork('li2', { delivery: 'upload', uploadIds: ['u'] });
    assert.equal(upload.deliveryNote, null);
    const cart = await new FakeClient({ fixtures: fx, storage }).cartArtwork();
    assert.deepEqual(cart.items.map((i) => [i.lineItemId, i.artwork.delivery]), [['li1', 'external'], ['li2', 'upload']]);
    assert.equal(D.deliveryFromItem(cart.items[0]).external.channel, 'wetransfer');
});
