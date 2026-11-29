// Wiederaufnehmen (F1c, U7): nur fehlende Teilstücke, gemerkter Stand im Browser, dieselbe Datei erkennen,
// abgelaufener Upload beim Backend, fehlende Teilstücke beim Abschluss.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadFixture, SRC } from './helpers.mjs';

const U = await import(join(SRC, 'uploader.js'));
const RS = await import(join(SRC, 'resume-store.js'));
const L = await import(join(SRC, 'file-list.js'));
const { FakeClient, ProbaApiError } = await import(join(SRC, 'api-client.js'));
const options = loadFixture('options');
const fixtures = { options, uploads: { pdfOk: loadFixture('upload/pdf-ok'), zipTakeover: loadFixture('upload/zip-uebernahme-offener-daten') } };
const MiB = 1024 * 1024;
const fakeFile = (name, size, lastModified = 1700000000000) => ({ name, size, lastModified, type: '', slice: (a, b) => ({ size: b - a }) });

/** Speicher wie localStorage, im Arbeitsspeicher. */
const memoryStorage = () => {
    const m = new Map();
    return { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k), map: m };
};

/** Lädt bis zum Teilstück `stopAt` und bricht dann „die Verbindung“ ab. */
async function interrupted(client, file, stopAt) {
    const original = client.uploadChunk.bind(client);
    let session;
    const done = [];
    client.uploadChunk = (id, index, ...rest) => (index === stopAt ? Promise.reject(new ProbaApiError(0)) : original(id, index, ...rest));
    await assert.rejects(U.uploadFile(client, file, { retries: 0, onStart: (s) => { session = s; }, onChunk: (i) => done.push(i) }), (e) => U.errorCode(e) === 'network');
    client.uploadChunk = original;
    return { ...session, done };
}

test('Netzabbruch bei Teilstück 2 von 5: Fortsetzen schickt nur 2–4 und beginnt bei 40 %', async () => {
    const client = new FakeClient({ fixtures });
    const file = fakeFile('banner.pdf', 23 * MiB);
    const resume = await interrupted(client, file, 2);
    assert.equal(resume.chunks, 5);
    assert.deepEqual(resume.done, [0, 1]);

    const sent = [];
    const original = client.uploadChunk.bind(client);
    client.uploadChunk = (id, index, ...rest) => { sent.push(index); return original(id, index, ...rest); };
    const progress = [];
    let started;
    const { uploadId, upload } = await U.uploadFile(client, file, { resume, onStart: (s) => { started = s; }, onProgress: (p) => progress.push(p.loaded) });
    assert.deepEqual(sent, [2, 3, 4]);
    assert.equal(started.resumed, true);
    assert.equal(uploadId, resume.uploadId);
    assert.equal(progress[0], 10 * MiB);
    assert.equal(progress.at(-1), 23 * MiB);
    assert.equal(upload.fileName, 'banner.pdf');
});

test('gemerkter Upload beim Backend unbekannt (404): neu anmelden und von vorn', async () => {
    const client = new FakeClient({ fixtures });
    const file = fakeFile('a.pdf', 12 * MiB);
    let starts = 0;
    const s0 = client.uploadStart.bind(client);
    client.uploadStart = (...a) => { starts++; return s0(...a); };
    const resume = { uploadId: 'deadbeef'.repeat(4), chunkSize: 5 * MiB, chunks: 3, done: [0] };
    const { uploadId, upload } = await U.uploadFile(client, file, { resume });
    assert.equal(starts, 1);
    assert.notEqual(uploadId, resume.uploadId);
    assert.equal(upload.size, 12 * MiB);
});

test('Stand passt nicht zur Datei (andere Teilung): neu beginnen statt falsch fortsetzen', () => {
    assert.equal(U.resumeFits({ uploadId: 'x', chunkSize: 5 * MiB, chunks: 3 }, 12 * MiB), true);
    assert.equal(U.resumeFits({ uploadId: 'x', chunkSize: 5 * MiB, chunks: 2 }, 12 * MiB), false);
    assert.equal(U.resumeFits(null, 1), false);
    assert.equal(U.bytesDone(12 * MiB, 5 * MiB, [0, 2]), 7 * MiB);
});

test('Abschluss meldet fehlende Teilstücke (meta.missing): genau diese nachschicken, dann fertig', async () => {
    const client = new FakeClient({ fixtures });
    const file = fakeFile('a.pdf', 12 * MiB);
    const original = client.uploadChunk.bind(client);
    let dropped = false;
    const sent = [];
    // Teilstück 1 „geht verloren“: Antwort ok, kommt aber nicht an
    client.uploadChunk = async (id, index, blob, opts) => {
        sent.push(index);
        if (index === 1 && !dropped) { dropped = true; return { received: 0, missing: [] }; }
        return original(id, index, blob, opts);
    };
    const { upload } = await U.uploadFile(client, file);
    assert.deepEqual(sent, [0, 1, 2, 1]);
    assert.equal(upload.size, 12 * MiB);
});

test('Speicher je Stelle: setzen, Teilstücke nachtragen, ablaufen, löschen; kaputter Speicher stört nicht', () => {
    let now = 1000;
    const storage = memoryStorage();
    const store = RS.createResumeStore(storage, { now: () => now, maxAgeMs: 100 });
    const key = RS.targetKey({ lineItemId: 'abc' });
    assert.equal(key, 'lineItem:abc');
    assert.equal(RS.targetKey({}), null);
    store.set(key, { uploadId: 'u1', name: 'a.pdf', size: 10, chunkSize: 5, chunks: 2, done: [] });
    store.addDone(key, 1);
    store.addDone(key, 1);
    assert.deepEqual(store.get(key).done, [1]);
    now += 99;
    assert.ok(store.get(key));
    now += 200;
    assert.equal(store.get(key), null);
    assert.equal(storage.map.size, 0, 'abgelaufener Eintrag entfernt');
    store.set(key, { uploadId: 'u2', name: 'a.pdf', size: 10, done: [] });
    store.clear(key);
    assert.equal(store.get(key), null);

    storage.setItem(RS.STORAGE_KEY, '{kaputt');
    assert.equal(store.get(key), null);
    const none = RS.createResumeStore(null);
    none.set(key, { uploadId: 'x', size: 1 });
    assert.equal(none.get(key), null);
});

test('dieselbe Datei erkennen: Name, Größe und Änderungsdatum', () => {
    const entry = { name: 'a.pdf', size: 10, lastModified: 5 };
    assert.equal(RS.sameFile(entry, { name: 'a.pdf', size: 10, lastModified: 5 }), true);
    assert.equal(RS.sameFile(entry, { name: 'a.pdf', size: 10, lastModified: 6 }), false);
    assert.equal(RS.sameFile(entry, { name: 'a.pdf', size: 11, lastModified: 5 }), false);
    assert.equal(RS.sameFile(entry, { name: 'b.pdf', size: 10, lastModified: 5 }), false);
});

test('nach Neuladen: unterbrochener Eintrag; dieselbe Datei setzt fort, eine andere ersetzt ihn', () => {
    const stored = { uploadId: 'u1', name: 'banner.pdf', size: 12 * MiB, lastModified: 7, chunkSize: 5 * MiB, chunks: 3, done: [0] };
    const restored = L.restoredEntry(stored, U.bytesDone(stored.size, stored.chunkSize, stored.done));
    assert.equal(restored.status, 'interrupted');
    assert.equal(L.percent(restored), 41);
    assert.equal(L.nextQueued([restored]), null);
    assert.deepEqual(L.uploadIds([restored]), []);

    const same = L.setFile([restored], { name: 'banner.pdf', size: 12 * MiB, lastModified: 7 }, options);
    assert.equal(same.resumed, true);
    assert.equal(same.replaced, null);
    assert.equal(same.entry.resume.uploadId, 'u1');
    assert.equal(same.entry.loaded, 5 * MiB);

    const other = L.setFile([restored], { name: 'anders.pdf', size: 3, lastModified: 1 }, options);
    assert.equal(other.resumed, false);
    assert.equal(other.replaced, restored);
    assert.equal(other.entry.resume, null);
});

test('FakeClient mit Speicher: Stand überlebt einen neuen Client (Neuladen im Testbetrieb)', async () => {
    const storage = memoryStorage();
    const a = new FakeClient({ fixtures, storage });
    const file = fakeFile('a.pdf', 12 * MiB);
    const resume = await interrupted(a, file, 1);
    const b = new FakeClient({ fixtures, storage });
    const { upload } = await U.uploadFile(b, file, { resume });
    assert.equal(upload.id, resume.uploadId);
});
