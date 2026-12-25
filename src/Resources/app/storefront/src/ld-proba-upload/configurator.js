/**
 * Upload im Mensura-Konfigurator (F5, KONZEPT V1, S2; Absprache mit Mensura in docs/INTEGRATION.md „Mensura“).
 * Rein funktional. Schnittstelle zu Mensura (lose gekoppelt, nur DOM-Ereignisse auf document):
 *
 *   von Mensura  `ldMensura:configurationChange`  detail { productId, configuration, holes? } – nach jeder Änderung
 *                (holes ab Vertrag 0.8.3 = Bohrbild-Soll wie Payload `ldMensura.holes`; ältere Mensura ohne Feld)
 *                print ab Store-API 0.9 (m25-1 a) = Druckangaben {sides, white, whiteOrder} wie Payload `ldMensura.print`;
 *                Proba leitet Seiten und Weiß daraus ab, die Farbigkeit gilt nur als Rückfall (im Backend)
 *   von Mensura  `ldMensura:cartAdded`             detail { ok, cart, lineItemId? }    – nach „In den Warenkorb“
 *   von Mensura  `ldMensura:formatAdoptResult`    detail { productId, uploadId, adopted, reason?, widthMm?, heightMm? } – Antwort darauf
 *                (reason: declined | fixedFormat | outOfRange | invalid; widthMm/heightMm = übernommene ganze mm)
 *   an Mensura   `ldProba:adoptFormat`            detail { productId, uploadId, widthMm, heightMm } – „Endformat aus Datei übernehmen“
 *                (ab Store-API 0.9.4; Mensura zeigt den neuen Preis, setzt Breite × Höhe und feuert configurationChange)
 *   an Mensura   `ldProba:configuratorArtwork`     detail { productId, uploadIds, acknowledgements, openApprovals }
 *
 * Nach „In den Warenkorb“ hängt Proba die Datei selbst per PATCH an die neue Position (Lieferweg „upload“).
 */

import { storableKeys } from './quick-check.js';

export const MENSURA_CHANGE = 'ldMensura:configurationChange';
export const MENSURA_CART_ADDED = 'ldMensura:cartAdded';
export const MENSURA_FORMAT_RESULT = 'ldMensura:formatAdoptResult';
export const PROBA_ADOPT_FORMAT = 'ldProba:adoptFormat';
export const PROBA_CONFIGURATOR_ARTWORK = 'ldProba:configuratorArtwork';

/**
 * Ziel der Schnellprüfung im Konfigurator; ohne Konfiguration nur die Regeln ohne Sollwerte.
 * `holes` (Vertrag 0.8.3, nur zusammen mit Konfiguration) = Bohrbild-Soll aus Mensura → `hole.count_mismatch` vor der Bestellung.
 */
export function configuratorTarget(productId, configuration, holes = null, print = null) {
    if (!configuration || typeof configuration !== 'object') return {};
    const target = { productId, configuration };
    if (holes && typeof holes === 'object') target.holes = holes;
    // Store-API 0.9: Druckangaben unverändert weiterreichen (je Feld null/fehlend = Rückfall auf die Farbigkeit)
    if (print && typeof print === 'object') target.print = print;
    return target;
}

/**
 * Seiten je Motiv (m25-1 a), gleiche Regel wie PrintSpec::sides + TargetResolver im Backend: `print.sides` (1|2, auch als
 * Text) aus Mensura vorrangig; fehlt es oder ist es unbekannt, gilt die Farbigkeit als Rückfall (`4-4`, `5-5-…` = 2,
 * `4-0` und alles andere = 1).
 */
export function sidesOf(print, colors = null) {
    const s = print?.sides;
    if ([1, 2, '1', '2'].includes(s)) return Number(s);
    const m = /^(\d+)-(\d+)/.exec(String(colors ?? ''));
    return m && Number(m[2]) > 0 ? 2 : 1;
}

/**
 * Gleiche Konfiguration? (Mensura feuert evtl. öfter, ohne dass sich etwas ändert). Mit `holes`: eine Änderung nur am
 * Bohrbild-Soll zählt ebenfalls als Änderung; fehlendes Feld und null gelten als gleich.
 */
export function sameConfiguration(a, b, holesA = null, holesB = null, printA = null, printB = null) {
    return JSON.stringify(a ?? null) === JSON.stringify(b ?? null)
        && JSON.stringify(holesA ?? null) === JSON.stringify(holesB ?? null)
        && JSON.stringify(printA ?? null) === JSON.stringify(printB ?? null);
}

/**
 * Warenkorb (Vertrag 0.8.3): Ziel für die einmalige Nachprüfung beim Laden bzw. nach dem Anhängen aus dem Konfigurator.
 * Nur außerhalb des Konfigurators und mit Warenkorbposition, sonst null (das Soll kommt dann aus `ldMensura.holes`
 * der Position, unabhängig vom Mensura-Frontend).
 */
export function cartRecheckTarget(context, target) {
    if (context === 'configurator' || context === 'link') return null;
    return target?.lineItemId ? target : null;
}

/**
 * Antwort von /ld-proba/quick-check (quick-check.schema.json) in den Upload übernehmen: neue Ergebnisse und Status
 * der Datei, Seiten-Angaben. Bestätigungen zu Hinweisen, die es danach nicht mehr gibt, fallen weg.
 * Ergebnis: { upload, acks } oder null, wenn die Antwort die Datei nicht enthält.
 */
export function applyQuickCheck(upload, acks, response) {
    const mine = (response?.uploads || []).find((u) => u.uploadId === upload?.id);
    if (!mine) return null;
    const next = {
        ...upload,
        quickCheck: { ...(upload.quickCheck || {}), status: mine.status, results: mine.results || [] },
        ...(response.pages ? { pages: response.pages } : {}),
    };
    // Eine Bestätigung gilt nur weiter, wenn der Hinweis derselbe ist (z. B. nach geändertem Format)
    const before = new Map((upload.quickCheck?.results || []).map((r) => [r.key, r.message]));
    const storable = storableKeys(mine.results);
    const same = (mine.results || []).filter((r) => storable.includes(r.key) && (!before.has(r.key) || before.get(r.key) === r.message)).map((r) => r.key);
    return { upload: next, acks: (acks || []).filter((k) => same.includes(k)) };
}

/**
 * Position, die „In den Warenkorb“ gerade angelegt hat: aus detail.lineItemId, sonst die letzte Position des
 * Warenkorbs (detail.cart.lineItems) zu diesem Produkt.
 */
export function addedLineItemId(detail, productId) {
    if (detail?.lineItemId) return detail.lineItemId;
    const items = detail?.cart?.lineItems || [];
    const match = items.filter((li) => li.referencedId === productId || li.productId === productId);
    return match.length ? match[match.length - 1].id : null;
}
