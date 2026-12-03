/**
 * Hilfen für die Pflege der Textbausteine (B8, Entity ld_proba_message_block über die Standard-Entity-API).
 *
 * Der Arbeitsplatz holt Bausteine über GET message-blocks (nur aktive, nach Position) und sendet beim Absenden
 * nur ihre Schlüssel (blockKeys); der Server setzt den Text daraus zusammen. Gesendete Nachrichten speichern den
 * fertigen Text, ändern oder löschen trifft also nur neue Nachrichten. Deshalb: Schlüssel nach dem Anlegen fest,
 * und vor dem Deaktivieren oder Löschen warnen, wenn es der letzte aktive Baustein zu einer Prüfregel ist.
 */
const { Criteria } = Shopware.Data;

export function blockRepository() {
    return Shopware.Service('repositoryFactory').create('ld_proba_message_block');
}

/** Zahl der übrigen aktiven Bausteine mit derselben Regel (ohne den Baustein selbst) */
export async function otherActiveForRule(ruleKey, exceptId) {
    if (!ruleKey) {
        return null;
    }
    const criteria = new Criteria(1, 1);
    criteria.addFilter(Criteria.equals('ruleKey', ruleKey));
    criteria.addFilter(Criteria.equals('active', true));
    if (exceptId) {
        criteria.addFilter(Criteria.not('AND', [Criteria.equals('id', exceptId)]));
    }
    criteria.setTotalCountMode(1);
    const result = await blockRepository().search(criteria, Shopware.Context.api);

    return result.total;
}

/** Ist der Schlüssel schon vergeben (eindeutig in der Datenbank)? */
export async function keyTaken(key, exceptId) {
    const criteria = new Criteria(1, 1);
    criteria.addFilter(Criteria.equals('key', key));
    if (exceptId) {
        criteria.addFilter(Criteria.not('AND', [Criteria.equals('id', exceptId)]));
    }
    const result = await blockRepository().searchIds(criteria, Shopware.Context.api);

    return result.total > 0;
}

/** Vorschlag für den Schlüssel aus dem Namen, z. B. „Beschnitt fehlt“ → beschnitt-fehlt */
export function keyFromName(name) {
    return String(name || '')
        .toLowerCase()
        .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
        .normalize('NFD').replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9._-]+/g, '-')
        .replace(/^[^a-z0-9]+|-+$/g, '')
        .slice(0, 64);
}
