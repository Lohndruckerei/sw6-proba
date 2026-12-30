// N28: Vom Klick auf „beibehalten“ bzw. „hochskalieren“ bis zur neu gezeichneten Liste.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { flatten, loadSnippets, SRC } from './helpers.mjs';

globalThis.window ??= globalThis;
window.addEventListener ??= () => {};
window.PluginBaseClass ??= class {};
globalThis.CSS ??= { escape: (s) => s };
const { default: Plugin } = await import(join(SRC, 'upload.plugin.js'));
const { translator } = await import(join(SRC, 'render.js'));
const t = translator(flatten(loadSnippets('de-DE').ldProba.upload));

/** Element-Attrappe: merkt sich Zuhörer; die Liste liefert den Format-Punkt, sobald sie ihn gezeichnet hat. */
function element() {
    const handlers = {};
    return {
        handlers, innerHTML: '', textContent: '', hidden: false,
        addEventListener: (type, fn) => (handlers[type] ||= []).push(fn),
        querySelector: () => null, querySelectorAll: () => [], setAttribute() {}, closest: () => null,
    };
}

function mount(status) {
    const focused = [];
    const item = { closest: () => null, setAttribute: (a, v) => { item[a] = v; }, focus: () => focused.push(item) };
    const list = element();
    list.querySelector = (sel) => (sel.includes('data-lp-check-key="format.size"') && list.innerHTML.includes('data-lp-check-key="format.size"') ? item : null);
    const dom = new Proxy({ list, partsPages: null, template: null }, { get: (o, k) => (k in o ? o[k] : (o[k] = element())) });
    const result = { key: 'format.size', status, message: 'Die Datei hat ein anderes Format.', suggestion: { widthMm: 400, heightMm: 500 }, expected: { widthMm: 500, heightMm: 500 } };
    const upload = { id: 'u1', fileName: 'a.pdf', size: 1, type: 'pdf', quickCheck: { status, results: [result] } };
    const plugin = Object.create(Plugin.prototype);
    Object.assign(plugin, {
        el: element(), dom, t, compact: false, maxFiles: 1, inConfigurator: false, onLinkPage: false, openShown: new Map(), detailsOpen: new Set(), replacing: new Map(),
        entries: [{ id: 'e1', name: 'a.pdf', size: 1, status: 'done', upload, loaded: 1, acks: [] }],
        options: { target: {} }, ctx: () => ({ t, locale: 'de-DE', adoptFormat: false }),
        announce() {}, changed() {}, hydratePdfPreviews() {}, saveArtwork() {}, client: {},
    });
    globalThis.document = { activeElement: null, addEventListener() {}, getElementById: () => null };
    return { plugin, list, item, focused };
}

function click(plugin, attribute) {
    const target = { closest: (sel) => (sel === `[${attribute}]` ? { getAttribute: () => 'e1' } : null) };
    plugin.el.handlers.click.forEach((fn) => fn({ target, preventDefault() {} }));
}

for (const [name, attribute, status, expected] of [
    ['beibehalten', 'data-lp-keep-format', 'error', /Sie behalten das angegebene Format 500 × 500 mm bei/],
    ['hochskalieren', 'data-lp-scale-format', 'warning', /Wir vergrößern Ihre Datei auf 500 × 500 mm/],
]) {
    test(`Klick auf „${name}“ zeichnet die Liste neu und setzt den Fokus`, () => {
        const { plugin, list, item, focused } = mount(status);
        plugin.bind();
        plugin.renderList();
        assert.match(list.innerHTML, new RegExp(attribute));
        click(plugin, attribute);
        assert.match(list.innerHTML, expected);
        assert.doesNotMatch(list.innerHTML, /data-lp-keep-format|data-lp-scale-format/);
        if (status === 'error') assert.doesNotMatch(list.innerHTML, /is-error/);
        assert.deepEqual(focused, [item]);
        assert.equal(item.tabindex, '-1');
    });
}
