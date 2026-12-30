/**
 * Letzte Meldung `ldMensura:configurationChange` je Produkt (N27). Mensura meldet nur Änderungen; der nachgeladene
 * Upload-Baustein kommt für die erste Meldung manchmal zu spät. Deshalb hört schon main.js mit und merkt sie sich.
 */
const KEY = 'ldProbaConfigurations';

export function rememberConfigurations(doc) {
    if (doc[KEY]) return;
    doc[KEY] = new Map();
    doc.addEventListener('ldMensura:configurationChange', (e) => {
        if (e.detail?.configuration) doc[KEY].set(e.detail.productId || '', e.detail);
    });
}

export function rememberedConfiguration(doc, productId) {
    return doc[KEY]?.get(productId) || doc[KEY]?.get('') || null;
}
