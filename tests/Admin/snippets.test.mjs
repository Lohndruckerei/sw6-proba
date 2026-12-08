// Snippets der Administration: Ü2-Begriffe (DESIGN 7.16) und alle in den Vorlagen benutzten Schlüssel vorhanden.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { flatten, loadSnippets, MODULE, ADMIN, readSource } from './helpers.mjs';

const de = flatten(loadSnippets('de-DE'));
const en = flatten(loadSnippets('en-GB'));

test('Ü2: „Freigegeben“ nie allein, Status und Korrekturabzug mit den einheitlichen Begriffen', () => {
    for (const [key, value] of Object.entries(de)) {
        assert.doesNotMatch(value, /^\s*[Ff]reigegeben\s*$/, `de-DE ${key}`);
    }
    for (const [key, value] of Object.entries(en)) {
        assert.doesNotMatch(value, /^\s*[Aa]pproved\s*$/, `en-GB ${key}`);
    }
    assert.equal(de['ld-proba.status.approved'], 'Für Produktion frei');
    assert.equal(en['ld-proba.status.approved'], 'Released for production');
    assert.equal(de['ld-proba.status.customer_action'], 'Neue Daten nötig');
    assert.equal(en['ld-proba.status.customer_action'], 'New files needed');
    assert.match(de['ld-proba.file.approvalState.approved'], /^vom Kunden freigegeben$/i);
    assert.match(en['ld-proba.file.approvalState.approved'], /^approved by customer$/i);
    // „Released“ heißt jetzt „Für Produktion frei“; übergeben ist „Handed over“
    assert.equal(en['ld-proba.status.released'], 'Handed over');
    assert.equal(de['sw-flow.triggers.approved'], 'Für Produktion frei');
});

function sources(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        return statSync(path).isDirectory() ? sources(path) : (name.endsWith('.js') ? [path] : []);
    });
}

test('jeder feste Snippet-Schlüssel der Vorlagen steht in de-DE und en-GB', () => {
    const missing = [];
    for (const file of sources(MODULE)) {
        const source = readSource(relative(ADMIN, file));
        for (const [, key] of source.matchAll(/\$t?c?\('(ld-proba\.[a-zA-Z0-9_.]+[a-zA-Z0-9_])'\s*[,)]/g)) {
            for (const [locale, snippets] of [['de-DE', de], ['en-GB', en]]) {
                if (!(key in snippets) && !Object.keys(snippets).some((k) => k.startsWith(`${key}.`))) {
                    missing.push(`${locale} ${key} (${relative(MODULE, file)})`);
                }
            }
        }
    }
    assert.deepEqual(missing, []);
});

test('Regel-Hinweise der Akte für die neuen Prüfposten (Admin-API 0.13)', () => {
    for (const rule of ['files_merge', 'files_parts_pdf_only', 'files_size_mismatch', 'white_missing']) {
        assert.ok(de[`ld-proba.file.ruleHint.${rule}`], `de-DE ${rule}`);
        assert.ok(en[`ld-proba.file.ruleHint.${rule}`], `en-GB ${rule}`);
    }
});

test('Download-Hinweis nennt das Namensschema 0.13 statt des alten {Bestellnummer}_{Position}_v{Version}', () => {
    for (const snippets of [de, en]) {
        const text = snippets['ld-proba.file.preview.downloadHelp'];
        assert.match(text, /270001 - 1-2\.pdf/);
        assert.doesNotMatch(text, /_v\d/);
    }
});
