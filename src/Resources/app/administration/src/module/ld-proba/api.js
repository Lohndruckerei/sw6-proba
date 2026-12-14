/**
 * Admin-API des Arbeitsplatzes (docs/contract/admin-api.yaml, Controller ProbaWorkspaceController).
 * Fehler kommen im Format { errors: [{ code, detail, meta }] }; bei 409 steht die aktuelle Akte in meta.artwork (W5).
 */
const PREFIX = '/_action/ld-proba';

function client() {
    return Shopware.Application.getContainer('init').httpClient;
}

/**
 * Texte vom Server (nächster Schritt, Fehler, Textbausteine) in der Sprache der Oberfläche, nicht in der
 * Inhaltssprache: Shopware hält die Sprache des Benutzers in session.languageId, der Kontext steht sonst auf der
 * Systemsprache (im Shop z. B. Englisch, während der Benutzer Deutsch eingestellt hat).
 */
function languageId() {
    return Shopware.Store.get('session')?.languageId || Shopware.Context.api.languageId;
}

function headers() {
    return {
        Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
        'sw-language-id': languageId(),
    };
}

/** Erster Fehler einer Antwort als { status, code, detail, meta } (auch für Netzfehler). */
export function apiError(error) {
    const response = error?.response;
    const first = response?.data?.errors?.[0] || {};

    return {
        status: response?.status ?? 0,
        code: first.code || null,
        detail: first.detail || error?.message || '',
        meta: first.meta || {},
    };
}

/**
 * 409, bei dem die Seite die Akte neu zeigen soll: veraltete Version bzw. Stand (meta.artwork, W5) oder Zahlungstor
 * (PROBA__PAYMENT_HOLD, Q51, ohne Akte in der Antwort; die Seite lädt sie neu).
 */
export function isConflict(failure) {
    return failure.status === 409 && (!!failure.meta?.artwork || failure.code === 'PROBA__PAYMENT_HOLD');
}

export async function get(path) {
    const { data } = await client().get(PREFIX + path, { headers: headers() });

    return data;
}

export async function post(path, body = {}) {
    const { data } = await client().post(PREFIX + path, body, { headers: headers() });

    return data;
}

/**
 * Datei einer Version als Blob (Vorschau im Browser bzw. Download); fileUrl kommt aus der Akte (/api/…), bei einem
 * Teil mit ?part=a (Admin-API 0.13). Der Download heißt wie der interne Name (Content-Disposition des Servers).
 */
export async function fileBlob(fileUrl, download = false) {
    const url = String(fileUrl).replace(/^\/api/, '');
    const path = download ? `${url}${url.includes('?') ? '&' : '?'}download=1` : url;
    const response = await client().get(path, { headers: headers(), responseType: 'blob' });
    const disposition = response.headers?.['content-disposition'] || '';
    const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);

    return { blob: response.data, fileName: match ? decodeURIComponent(match[1]) : null };
}

/** Zähler: gleichzeitige Aufrufe (Leiste, Hinweise, Seite) teilen sich eine Abfrage; ein Treffer gilt 5 s, `fresh` holt neu. */
const COUNTS_TTL_MS = 5000;
let countsCache = { at: 0, promise: null };

function counts({ fresh = false } = {}) {
    const now = Date.now();
    if (!fresh && countsCache.promise && now - countsCache.at < COUNTS_TTL_MS) {
        return countsCache.promise;
    }
    const promise = get('/workspace/counts');
    countsCache = { at: now, promise };
    promise.catch(() => {
        if (countsCache.promise === promise) {
            countsCache = { at: 0, promise: null };
        }
    });

    return promise;
}

export const probaApi = {
    counts,
    list: (area, request = {}) => post(`/workspace/${area}`, request),
    artwork: (artworkId) => get(`/artwork/${artworkId}`),
    messageBlocks: () => get('/message-blocks'),

    // Aktionen (B4): jede schickt versionId mit (W5) und antwortet mit der neuen Akte; check-item mit { item, checklist }
    checkItem: (artworkId, itemId, body) => post(`/artwork/${artworkId}/check-item/${itemId}`, body),
    note: (artworkId, text) => post(`/artwork/${artworkId}/note`, { text }),
    question: (artworkId, body) => post(`/artwork/${artworkId}/question`, body),
    resume: (artworkId, body) => post(`/artwork/${artworkId}/resume`, body),
    reject: (artworkId, body) => post(`/artwork/${artworkId}/reject`, body),

    // Freigeben und Korrekturabzug (B6)
    approve: (artworkId, body) => post(`/artwork/${artworkId}/approve`, body),
    approvalRequest: (artworkId, body) => post(`/artwork/${artworkId}/approval`, body),
    approvalRemindersRestart: (artworkId, body) => post(`/artwork/${artworkId}/approval/reminders/restart`, body),

    // Übergabe und Datentausch (B7, Recht ld_proba.release)
    release: (artworkId, body) => post(`/artwork/${artworkId}/release`, body),
    resend: (handoverId, body) => post(`/handover/${handoverId}/resend`, body),
    exchangeDecide: (artworkId, body) => post(`/artwork/${artworkId}/exchange/decide`, body),

    // Anfrage von außen entscheiden (Ordo 1.22, 5.13.5): { decision: accepted|declined, note }
    decideRequest: (artworkId, body) => post(`/artwork/${artworkId}/request/decide`, body),
    // Datenservice vorschlagen (Ordo 1.26, 5.17.4, E20): {note, minutes?}; Ordo legt eine Aufgabe an, Proba berechnet nichts
    dataService: (artworkId, body) => post(`/artwork/${artworkId}/data-service`, body),

    // Mitarbeiter-Upload (B5): anmelden → Teilstücke → abschließen (neue Version bzw. Datentausch-Anfrage)
    uploadStart: (artworkId, body) => post(`/artwork/${artworkId}/upload`, body),
    uploadComplete: (uploadId, body) => post(`/upload/${uploadId}/complete`, body),
};

/** Ein Teilstück hochladen; onProgress(bytes) meldet die schon übertragenen Bytes dieses Teilstücks. */
export async function uploadChunk(uploadId, index, blob, onProgress) {
    const { data } = await client().put(`${PREFIX}/upload/${uploadId}/chunk/${index}`, blob, {
        headers: { ...headers(), 'Content-Type': 'application/octet-stream' },
        onUploadProgress: (event) => onProgress?.(event.loaded || 0),
    });

    return data;
}
