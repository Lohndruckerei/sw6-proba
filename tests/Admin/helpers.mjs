// Helfer der Admin-Tests: Quelltexte der Administration ohne Build laden (Importe ohne Endung wie im Admin-Build).
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
export const ADMIN = join(ROOT, 'src/Resources/app/administration/src');
export const MODULE = join(ADMIN, 'module/ld-proba');

const json = (p) => JSON.parse(readFileSync(p, 'utf8'));

export const readSource = (path) => readFileSync(join(ADMIN, path), 'utf8');
export const loadSnippets = (locale) => json(join(ADMIN, `snippet/${locale}.json`));
export const loadFixture = (name) => json(join(ROOT, 'docs/contract/fixtures', `${name}.json`));

/** Verschachtelte Snippets als { 'a.b': text } */
export function flatten(obj, prefix = '') {
    return Object.entries(obj).reduce((acc, [k, v]) => {
        const key = prefix ? `${prefix}.${k}` : k;
        return v && typeof v === 'object' ? { ...acc, ...flatten(v, key) } : { ...acc, [key]: v };
    }, {});
}

/**
 * Modul der Administration laden: relative Importe (ohne .js, wie im Webpack-Build) werden rekursiv als data:-Module
 * eingesetzt. Nur für Dateien ohne Shopware-Globals beim Laden (z. B. workplace.js, constants.js).
 */
function inline(file) {
    let source = readFileSync(file, 'utf8');
    source = source.replace(/from '(\.{1,2}\/[^']+)'/g, (match, rel) => {
        const target = join(dirname(file), rel.endsWith('.js') ? rel : `${rel}.js`);
        if (!existsSync(target)) {
            throw new Error(`Import nicht gefunden: ${rel} in ${file}`);
        }
        return `from '${inline(target)}'`;
    });
    return `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
}

export const importAdmin = (path) => import(inline(join(ADMIN, path)));
