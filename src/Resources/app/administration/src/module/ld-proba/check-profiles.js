/**
 * Hilfen für die Pflege der Prüfprofile (B9a, Entity ld_proba_check_profile über die Standard-Entity-API).
 *
 * CheckProfileResolver (Kern) nimmt das spezifischste aktive Profil: Kalkulation + Material vor Material vor
 * Kalkulation vor Daten-Option vor Standard; leere Felder erben vom weniger spezifischen Profil.
 *
 * Kalkulation und Material kommen lose aus Mensura (IDs ohne Fremdschlüssel). Ob Mensura da ist, steht an den
 * Entity-Definitionen (nicht am Plugin-Namen). Geladen werden nur Name und Nummer (Criteria-includes), nie Preis-,
 * EK- oder Margenfelder (CLAUDE.md: EK nur mit eigenem Recht).
 */
const { Criteria } = Shopware.Data;

export const MENSURA_ENTITIES = { calculation: 'ld_mensura_calculation', material: 'ld_mensura_material' };

/** Nur diese Felder von Mensura laden */
export const MENSURA_INCLUDES = {
    ld_mensura_calculation: ['id', 'name', 'technicalName', 'active'],
    ld_mensura_material: ['id', 'name', 'technicalName', 'code', 'active', 'translated'],
};

/** Vorgaben des Kerns, wenn kein Profil etwas setzt (CheckProfileResolver::DEFAULT_*) */
export const RESOLVER_DEFAULTS = { bleedMm: 2, safetyMm: 3, minDpi: 72, warnDpi: 150 };

/** Standard-Konturnamen des Kerns (ContourNames::DEFAULT) für den Hinweis bei leerer Liste */
export const DEFAULT_CONTOUR_NAMES = [
    'cutcontour', 'cutcontur', 'contour', 'kontur', 'konturschnitt', 'schnitt', 'schneidlinie', 'stanze',
    'stanzkontur', 'cut', 'thru-cut', 'cutline', 'plotter', 'perfcut', 'kisscut',
];

export function profileRepository() {
    return Shopware.Service('repositoryFactory').create('ld_proba_check_profile');
}

/** Ist die Mensura-Entity da? (Mensura installiert und aktiv) */
export function hasMensura(kind) {
    try {
        return Shopware.EntityDefinition.has(MENSURA_ENTITIES[kind]);
    } catch {
        return false;
    }
}

/** Criteria für die Auswahl bzw. das Nachschlagen: nur Name und Nummer */
export function mensuraCriteria(kind, ids = null) {
    const entity = MENSURA_ENTITIES[kind];
    const criteria = new Criteria(1, ids ? ids.length : 25);
    criteria.addIncludes({ [entity]: MENSURA_INCLUDES[entity] });
    if (ids) {
        criteria.setIds(ids);
    }
    criteria.addSorting(Criteria.sort('technicalName', 'ASC'));

    return criteria;
}

export function mensuraLabel(item) {
    if (!item) {
        return '';
    }
    const name = item.translated?.name || item.name || item.technicalName || item.id;
    const number = item.code || item.technicalName;

    return number && number !== name ? `${name} (${number})` : name;
}

/** Namen zu IDs (id → Bezeichnung); ohne Mensura oder Recht leer */
export async function mensuraNames(kind, ids) {
    const unique = [...new Set(ids.filter(Boolean))];
    if (!unique.length || !hasMensura(kind) || !Shopware.Service('acl').can(`${MENSURA_ENTITIES[kind]}:read`)) {
        return {};
    }
    try {
        const repository = Shopware.Service('repositoryFactory').create(MENSURA_ENTITIES[kind]);
        const result = await repository.search(mensuraCriteria(kind, unique), Shopware.Context.api);

        return Object.fromEntries(result.map((item) => [item.id, mensuraLabel(item)]));
    } catch {
        return {};
    }
}

/** Standardprofil (is_default) oder null */
export async function defaultProfile() {
    const criteria = new Criteria(1, 1);
    criteria.addFilter(Criteria.equals('isDefault', true));
    const result = await profileRepository().search(criteria, Shopware.Context.api);

    return result.first() || null;
}

/** Anderes aktives Profil mit genau derselben Zuordnung (der Resolver nähme sonst zufällig eins) */
export async function sameAssignment(profile) {
    const criteria = new Criteria(1, 1);
    criteria.addFilter(Criteria.equals('active', true));
    criteria.addFilter(Criteria.equals('isDefault', false));
    criteria.addFilter(Criteria.equals('calculationId', profile.calculationId || null));
    criteria.addFilter(Criteria.equals('materialId', profile.materialId || null));
    criteria.addFilter(Criteria.equals('checkOption', profile.checkOption || null));
    if (profile.id) {
        criteria.addFilter(Criteria.not('AND', [Criteria.equals('id', profile.id)]));
    }
    const result = await profileRepository().search(criteria, Shopware.Context.api);

    return result.first() || null;
}

export function hasAssignment(profile) {
    return !!(profile.calculationId || profile.materialId || profile.checkOption);
}

/**
 * Regeln, die das Prüfprofil steuern kann (B9b): die Regeln der Tiefenprüfung (OpenToolsEngine::defaultRules).
 * Die Schnellprüfung wertet `rules` nicht aus; neue Regeln hier ergänzen, sobald der Kern sie liest.
 */
export const DEEP_RULES = ['file.readable', 'color.profile', 'color.total_ink', 'fonts.embedded', 'spot.unexpected', 'transparency'];

/** Grenzen des Gesamtfarbauftrags ohne Profil (TotalInk::WARNING/ERROR, PRUEFREGELN 3.1) */
export const INK_DEFAULTS = { threshold: 300, errorThreshold: 340 };

/** Snippet-Schlüssel ohne Punkte (vue-i18n liest Punkte als Ebenen) */
export function ruleSnippetKey(key) {
    return key.replace(/\./g, '_');
}

/** Feste Punkte der Checkliste (Q48): Grenzen wie im Kern (ManualItems::MAX_ITEMS/MAX_LENGTH) */
export const MANUAL_ITEMS_MAX = 20;
export const MANUAL_ITEM_LENGTH = 200;

/** Text eines Punkts (Liste von Texten, der Kern liest auch `{label: …}`) */
function manualLabel(item) {
    const label = item && typeof item === 'object' ? item.label : item;

    return typeof label === 'string' ? label : '';
}

/** Rohe Texte zum Bearbeiten (ohne Bereinigung, damit beim Tippen nichts springt) */
export function manualItemTexts(items) {
    return Array.isArray(items) ? items.map(manualLabel) : [];
}

/** Bereinigt wie ManualItems::normalize: Leerraum zusammenfassen, kürzen, leere und doppelte (ohne Groß/klein) weg */
export function normalizeManualItems(items) {
    const list = [];
    const seen = new Set();
    manualItemTexts(items).forEach((text) => {
        const label = text.replace(/\s+/g, ' ').trim().slice(0, MANUAL_ITEM_LENGTH);
        const key = label.toLowerCase();
        if (label === '' || seen.has(key) || list.length >= MANUAL_ITEMS_MAX) {
            return;
        }
        seen.add(key);
        list.push(label);
    });

    return list;
}

/** Vergleichsschlüssel eines Punkts (wie der Kern: ohne Groß/klein, Leerraum zusammengefasst) */
export function manualItemKey(text) {
    return String(text || '').replace(/\s+/g, ' ').trim().toLowerCase();
}

/** Doppelte Texte der Liste (jeweils der erste Wortlaut), leere zählen nicht */
export function duplicateManualItems(items) {
    const seen = new Map();
    const duplicates = new Map();
    manualItemTexts(items).forEach((text) => {
        const key = manualItemKey(text);
        if (!key) {
            return;
        }
        if (seen.has(key)) {
            duplicates.set(key, seen.get(key));
        } else {
            seen.set(key, text.trim());
        }
    });

    return [...duplicates.values()];
}
