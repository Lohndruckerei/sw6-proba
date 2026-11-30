/**
 * Upload im Mensura-Konfigurator (F5, KONZEPT V1, S2; Absprache mit Mensura in docs/INTEGRATION.md „Mensura“).
 * Rein funktional. Schnittstelle zu Mensura (lose gekoppelt, nur DOM-Ereignisse auf document):
 *
 *   von Mensura  `ldMensura:configurationChange`  detail { productId, configuration }  – nach jeder Änderung
 *   von Mensura  `ldMensura:cartAdded`             detail { ok, cart, lineItemId? }    – nach „In den Warenkorb“
 *   an Mensura   `ldProba:configuratorArtwork`     detail { productId, uploadIds, acknowledgements, openApprovals }
 *
 * Nach „In den Warenkorb“ hängt Proba die Datei selbst per PATCH an die neue Position (Lieferweg „upload“).
 */

export const MENSURA_CHANGE = 'ldMensura:configurationChange';
export const MENSURA_CART_ADDED = 'ldMensura:cartAdded';
export const PROBA_CONFIGURATOR_ARTWORK = 'ldProba:configuratorArtwork';

/** Ziel der Schnellprüfung im Konfigurator; ohne Konfiguration nur die Regeln ohne Sollwerte. */
export function configuratorTarget(productId, configuration) {
    if (configuration && typeof configuration === 'object') return { productId, configuration };
    return {};
}

/** Gleiche Konfiguration? (Mensura feuert evtl. öfter, ohne dass sich etwas ändert) */
export function sameConfiguration(a, b) {
    return JSON.stringify(a ?? null) === JSON.stringify(b ?? null);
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
    const keys = (mine.results || []).filter((r) => r.customerApproval).map((r) => r.key);
    return { upload: next, acks: (acks || []).filter((k) => keys.includes(k)) };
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
