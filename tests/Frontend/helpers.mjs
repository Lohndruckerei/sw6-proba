// Gemeinsame Helfer der Frontend-Tests: Fixtures aus docs/contract laden, Snippets und Quelltexte lesen.
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
export const SRC = join(ROOT, 'src/Resources/app/storefront/src/ld-proba-upload');
const F = join(ROOT, 'docs/contract/fixtures');

const json = (p) => JSON.parse(readFileSync(p, 'utf8'));

export const loadFixture = (name) => json(join(F, `${name}.json`));
export const loadSnippets = (locale) => json(join(ROOT, `src/Resources/snippet/storefront.${locale}.json`));
export const readSource = (path) => readFileSync(join(ROOT, path), 'utf8');

/** Verschachtelte Snippets als { 'a.b': text } unterhalb von prefix. */
export function flatten(obj, prefix = '') {
    return Object.entries(obj).reduce((acc, [k, v]) => {
        const key = prefix ? `${prefix}.${k}` : k;
        return v && typeof v === 'object' ? { ...acc, ...flatten(v, key) } : { ...acc, [key]: v };
    }, {});
}

export const GB = 1024 ** 3;

/** Alle Upload-Beispielfälle unter den Namen, die fake-fixtures.js verwendet. */
export const UPLOAD_FIXTURES = {
    pdfOk: 'pdf-ok', ohneBeschnittRgb: 'pdf-ohne-beschnitt-rgb', dreiSeiten: 'pdf-3-seiten-30-stueck',
    konturUnklar: 'pdf-freiform-konturfarbe-unklar', freiformOhneKontur: 'pdf-freiform-ohne-kontur',
    jpgAufloesung: 'jpg-aufloesung-gering', beidseitigEineSeite: 'pdf-4-4-nur-vorderseite',
    zipTakeover: 'zip-uebernahme-offener-daten', epsOhneVorschau: 'eps-ohne-vorschau',
    bohrungen: 'pdf-bohrungen-4',
};
/** Beispielfälle der Druckfreigabe (Vertrag 0.5) unter den Namen aus fake-fixtures.js. */
export const APPROVAL_FIXTURES = {
    offen: 'offen', offenMitHinweis: 'offen-mit-hinweis', freigegeben: 'freigegeben',
    abgelehntMitNeuenDaten: 'abgelehnt-mit-neuen-daten', abgelaufen: 'abgelaufen', ueberholt: 'ueberholt',
};
export function loadFakeFixtures() {
    return {
        options: loadFixture('options'),
        uploads: Object.fromEntries(Object.entries(UPLOAD_FIXTURES).map(([k, f]) => [k, loadFixture(`upload/${f}`)])),
        quickCheck: { formatGeaendert: loadFixture('quick-check/format-geaendert') },
        link: { fehlermeldungOffen: loadFixture('link/fehlermeldung-offen'), datentausch: loadFixture('link/datentausch') },
        approval: Object.fromEntries(Object.entries(APPROVAL_FIXTURES).map(([k, f]) => [k, loadFixture(`approval/${f}`)])),
        account: {
            bestellungGemischt: loadFixture('account/bestellung-gemischt'), uebersicht: loadFixture('account/uebersicht'),
            versionenMehrereDateien: loadFixture('account/versionen-mehrere-dateien'),
        },
    };
}
