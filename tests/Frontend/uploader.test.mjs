// Upload in Teilstücken (F1b, U7) gegen den FakeClient: Teilstücke, Fortschritt, Wiederholung, Abbruch, Fehlercodes.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { GB, loadFakeFixtures, loadFixture, SRC } from './helpers.mjs';

const U = await import(join(SRC, 'uploader.js'));
const { FakeClient } = await import(join(SRC, 'fake-client.js'));
const { ProbaApiError } = await import(join(SRC, 'api-client.js'));
const fixtures = loadFakeFixtures();
const MiB = 1024 * 1024;

/** Datei ohne echten Inhalt: slice liefert nur die Größe (reicht für FakeClient und Bereiche). */
const fakeFile = (name, size) => ({ name, size, type: '', slice: (a, b) => ({ size: b - a, start: a, end: b }) });

test('Bereiche der Teilstücke: lückenlos, letztes kürzer', () => {
    assert.deepEqual(U.chunkRanges(12 * MiB, 5 * MiB), [
        { index: 0, start: 0, end: 5 * MiB }, { index: 1, start: 5 * MiB, end: 10 * MiB }, { index: 2, start: 10 * MiB, end: 12 * MiB },
    ]);
    assert.deepEqual(U.chunkRanges(10, 5 * MiB), [{ index: 0, start: 0, end: 10 }]);
    assert.equal(U.chunkRanges(2 * GB, 5 * MiB).length, 410);
});

test('PDF 12 MiB: 3 Teilstücke, Fortschritt steigt bis 100 %, Ergebnis = Beispielfall mit Name und Größe', async () => {
    const client = new FakeClient({ fixtures });
    const file = fakeFile('schild.pdf', 12 * MiB);
    const seen = [];
    let started = null;
    const { uploadId, upload } = await U.uploadFile(client, file, { onStart: (s) => { started = s; }, onProgress: (p) => seen.push(p.loaded) });
    assert.equal(started.chunks, 3);
    assert.equal(started.uploadId, uploadId);
    assert.ok(seen.every((v, i) => i === 0 || v >= seen[i - 1]), 'Fortschritt fällt nie');
    assert.equal(seen[0], 0);
    assert.equal(seen.at(-1), 12 * MiB);
    assert.equal(upload.id, uploadId);
    assert.equal(upload.fileName, 'schild.pdf');
    assert.equal(upload.size, 12 * MiB);
    assert.equal(upload.quickCheck.status, fixtures.uploads.pdfOk.quickCheck.status);
});

test('Übernahme offener Daten: jede Datei ohne Schnellprüfung (ZIP wie PDF), ohne die Option wird geprüft', async () => {
    const client = new FakeClient({ fixtures, dataOption: 'takeover' });
    const { upload } = await U.uploadFile(client, fakeFile('offene-daten.zip', 7 * MiB));
    assert.equal(upload.quickCheck.skipped, true);
    assert.equal(upload.fileName, 'offene-daten.zip');
    const pdf = (await U.uploadFile(client, fakeFile('schild-rgb.pdf', MiB))).upload;
    assert.equal(pdf.quickCheck.skipped, true);
    assert.match(pdf.quickCheck.results[0].message, /\(PDF\)/);
    const normal = (await U.uploadFile(new FakeClient({ fixtures }), fakeFile('schild-rgb.pdf', MiB))).upload;
    assert.equal(normal.quickCheck.status, 'error');
});

test('Backend lehnt ab: 413 → tooLarge, 415 → format, ohne Teilstücke', async () => {
    const client = new FakeClient({ fixtures });
    let chunks = 0;
    client.uploadChunk = async () => { chunks++; };
    await assert.rejects(U.uploadFile(client, fakeFile('riesig.pdf', 3 * GB)), (e) => U.errorCode(e) === 'tooLarge');
    await assert.rejects(U.uploadFile(client, fakeFile('brief.docx', 10)), (e) => U.errorCode(e) === 'format');
    assert.equal(chunks, 0);
});

test('Netzfehler bei einem Teilstück: wird wiederholt, dann geht es weiter', async () => {
    const client = new FakeClient({ fixtures });
    const original = client.uploadChunk.bind(client);
    const calls = [];
    client.uploadChunk = async (id, index, blob, opts) => {
        calls.push(index);
        if (index === 1 && calls.filter((i) => i === 1).length < 3) throw new ProbaApiError(0);
        return original(id, index, blob, opts);
    };
    const { upload } = await U.uploadFile(client, fakeFile('a.pdf', 11 * MiB), { retryDelayMs: 1 });
    assert.deepEqual(calls, [0, 1, 1, 1, 2]);
    assert.equal(upload.fileName, 'a.pdf');
});

test('dauerhafter Netzfehler: nach den Wiederholungen Fehler network, kein Abschluss; 4xx ohne Wiederholung', async () => {
    const client = new FakeClient({ fixtures });
    let tries = 0;
    let completed = false;
    client.uploadChunk = async () => { tries++; throw new ProbaApiError(503); };
    client.uploadComplete = async () => { completed = true; };
    await assert.rejects(U.uploadFile(client, fakeFile('a.pdf', 10), { retryDelayMs: 1, retries: 2 }), (e) => U.errorCode(e) === 'server');
    assert.equal(tries, 3);
    assert.equal(completed, false);

    tries = 0;
    client.uploadChunk = async () => { tries++; throw new ProbaApiError(422, [{ code: 'X', detail: 'kaputt' }]); };
    await assert.rejects(U.uploadFile(client, fakeFile('a.pdf', 10), { retryDelayMs: 1 }), (e) => e.errors[0].detail === 'kaputt');
    assert.equal(tries, 1);
});

test('Abbrechen während der Teilstücke: AbortError, kein Abschluss', async () => {
    const client = new FakeClient({ fixtures, chunkDelayMs: 20 });
    const controller = new AbortController();
    let completed = false;
    const complete = client.uploadComplete.bind(client);
    client.uploadComplete = async (...a) => { completed = true; return complete(...a); };
    const p = U.uploadFile(client, fakeFile('a.pdf', 30 * MiB), {
        signal: controller.signal,
        onProgress: ({ loaded }) => { if (loaded >= 5 * MiB) controller.abort(); },
    });
    await assert.rejects(p, (e) => U.errorCode(e) === 'aborted');
    assert.equal(completed, false);
});

test('FakeClient: Abschluss mit fehlenden Teilstücken → 422; verworfen → 404', async () => {
    const client = new FakeClient({ fixtures });
    const { uploadId } = await client.uploadStart({ fileName: 'a.pdf', size: 11 * MiB });
    await client.uploadChunk(uploadId, 0, { size: 5 * MiB });
    const r = await client.uploadChunk(uploadId, 2, { size: MiB });
    assert.deepEqual(r, { received: 2, missing: [1] });
    await assert.rejects(client.uploadComplete(uploadId), (e) => e.status === 422);
    await client.uploadDelete(uploadId);
    await assert.rejects(client.uploadComplete(uploadId), (e) => e.status === 404);
});
