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
