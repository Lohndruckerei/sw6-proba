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

export async function get(path) {
    const { data } = await client().get(PREFIX + path, { headers: headers() });

    return data;
}

export async function post(path, body = {}) {
    const { data } = await client().post(PREFIX + path, body, { headers: headers() });

    return data;
}

export const probaApi = {
    counts: () => get('/workspace/counts'),
    list: (area, request = {}) => post(`/workspace/${area}`, request),
    artwork: (artworkId) => get(`/artwork/${artworkId}`),
};
