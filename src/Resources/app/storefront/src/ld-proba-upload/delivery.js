/**
 * Lieferweg je Position (F3, KONZEPT U4, U5, U10; line-item-artwork.schema.json → delivery, external).
 * Rein funktional. Die Wahl ist Pflicht (Q1): upload = Datei hier hochladen, later = später hochladen,
 * external = kommt auf anderem Weg (Dienst + Hinweis). Bei later/external gilt der Liefertermin ab Dateneingang.
 *
 * Zustand: { delivery: null|'upload'|'later'|'external', external: { channel, note }, deliveryNote }
 */
export const DELIVERY = ['upload', 'later', 'external'];

export function emptyDelivery() {
    return { delivery: null, external: { channel: null, note: '' }, deliveryNote: null };
}

/** Zustand aus einem Eintrag von /ld-proba/cart/artwork (cart-artwork.schema.json#/$defs/item). */
export function deliveryFromItem(item) {
    const a = item?.artwork || {};
    return {
        delivery: DELIVERY.includes(a.delivery) ? a.delivery : null,
        external: { channel: a.external?.channel || null, note: a.external?.note || '' },
        deliveryNote: item?.deliveryNote || null,
    };
}

/**
 * Payload für PATCH …/artwork zur aktuellen Wahl; null, wenn noch nichts gewählt ist.
 * „Anderer Weg“ ohne Dienst ist noch keine gültige Wahl (Schema: channel Pflicht) → `delivery: null`, damit an der
 * Position kein alter Lieferweg stehen bleibt und das Bestellen gesperrt ist.
 */
export function deliveryPayload(state) {
    if (!DELIVERY.includes(state?.delivery)) return null;
    if (state.delivery !== 'external') return { delivery: state.delivery, external: null };
    if (!state.external?.channel) return { delivery: null, external: null };
    const note = String(state.external.note || '').trim().slice(0, 500);
    return { delivery: 'external', external: { channel: state.external.channel, ...(note ? { note } : {}) } };
}

/** Was der Kunde an dieser Position noch tun muss: 'choose' | 'channel' | null. */
export function deliveryMissing(state) {
    if (!DELIVERY.includes(state?.delivery)) return 'choose';
    if (state.delivery === 'external' && !state.external?.channel) return 'channel';
    return null;
}

/** Liefertermin hängt vom Dateneingang ab (U10). */
export function dependsOnArrival(state) {
    return state?.delivery === 'later' || state?.delivery === 'external';
}

/** Soll die Ablagefläche zu sehen sein? Ja bei „Jetzt hochladen“ und solange noch nichts gewählt ist. */
export function showUploadArea(state) {
    return !state?.delivery || state.delivery === 'upload';
}
