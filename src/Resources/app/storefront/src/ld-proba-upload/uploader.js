/**
 * Upload einer Datei in Teilstücken (FRONTEND.md F1, KONZEPT U7, Vertrag: anmelden → Teilstücke → abschließen).
 * Ohne DOM; `client` ist StorefrontClient oder FakeClient (fake-client.js), `file` ein File/Blob mit name, size, slice().
 *
 * - Teilstücke nacheinander (eine Verbindung je Datei schont die Leitung des Kunden)
 * - Fortschritt in Bytes über alle Teilstücke: onProgress({ loaded, total }); onChunk(index) nach jedem angekommenen
 * - Netzfehler und 5xx bei einem Teilstück: bis zu `retries` weitere Versuche mit Wartezeit; 4xx sofort Fehler
 * - Abbrechen über AbortSignal (wirft DOMException 'AbortError')
 * - Wiederaufnehmen (F1c): `resume = { uploadId, chunkSize, chunks, done: [Indizes] }` überspringt die Anmeldung und
 *   schickt nur fehlende Teilstücke. Kennt das Backend den Upload nicht mehr (404, z. B. abgelaufen), beginnt der
 *   Upload neu. Meldet der Abschluss fehlende Teilstücke (422), werden sie einmal nachgeschickt – die in
 *   `meta.missing`, sonst alle (Teilstücke sind laut Vertrag wiederholbar).
 */
import { ProbaApiError } from './api-client.js';

export const DEFAULT_RETRIES = 3;

const isAbort = (e) => e?.name === 'AbortError';
const retryable = (e) => e instanceof ProbaApiError ? (e.status === 0 || e.status >= 500) : !isAbort(e);

function sleep(ms, signal) {
    return new Promise((resolve, reject) => {
        if (signal?.aborted) { reject(new DOMException('Abgebrochen', 'AbortError')); return; }
        const onAbort = () => { clearTimeout(timer); reject(new DOMException('Abgebrochen', 'AbortError')); };
        const timer = setTimeout(() => { signal?.removeEventListener('abort', onAbort); resolve(); }, ms);
        signal?.addEventListener('abort', onAbort, { once: true });
    });
}

/** Byte-Bereiche der Teilstücke: [{ index, start, end }] (end exklusiv). */
export function chunkRanges(size, chunkSize, chunks = Math.max(1, Math.ceil(size / chunkSize))) {
    const ranges = [];
    for (let index = 0; index < chunks; index++) {
        const start = index * chunkSize;
        ranges.push({ index, start, end: Math.min(size, start + chunkSize) });
    }
    return ranges;
}

/** Bytes, die mit den Teilstücken `done` schon übertragen sind. */
export function bytesDone(size, chunkSize, done) {
    return chunkRanges(size, chunkSize).filter((r) => done.includes(r.index)).reduce((sum, r) => sum + (r.end - r.start), 0);
}

/** Passt ein gemerkter Stand zur Datei (Größe und Teilung)? Sonst lieber neu beginnen. */
export function resumeFits(resume, size) {
    return !!resume?.uploadId && resume.chunkSize > 0 && resume.chunks === Math.max(1, Math.ceil(size / resume.chunkSize));
}

/**
 * Lädt `file` hoch und gibt { uploadId, upload } zurück (upload = Antwort von complete).
 * hooks: onStart({ uploadId, chunkSize, chunks, resumed }), onProgress({ loaded, total }), onChunk(index)
 */
export async function uploadFile(client, file, {
    target = {}, signal, onStart, onProgress, onChunk, resume = null, retries = DEFAULT_RETRIES, retryDelayMs = 1000,
} = {}) {
    const total = file.size;
    let session;
    const done = new Set();

    const startFresh = async () => {
        const s = await client.uploadStart({ fileName: file.name, size: total, mimeType: file.type }, { signal });
        session = { uploadId: s.uploadId, chunkSize: s.chunkSize, chunks: s.chunks };
        done.clear();
        onStart?.({ ...session, resumed: false });
    };

    if (resumeFits(resume, total)) {
        session = { uploadId: resume.uploadId, chunkSize: resume.chunkSize, chunks: resume.chunks };
        for (const i of resume.done || []) if (i >= 0 && i < session.chunks) done.add(i);
        onStart?.({ ...session, resumed: true });
    } else {
        await startFresh();
    }

    const loadedNow = () => bytesDone(total, session.chunkSize, [...done]);

    /** Teilstücke `indices` schicken (bereits angekommene überspringen, außer force). */
    const sendChunks = async (indices, { force = false } = {}) => {
        for (const range of chunkRanges(total, session.chunkSize, session.chunks)) {
            if (!indices.includes(range.index) || (!force && done.has(range.index))) continue;
            const blob = file.slice(range.start, range.end);
            const before = loadedNow() - (done.has(range.index) ? range.end - range.start : 0);
            for (let attempt = 0; ; attempt++) {
                try {
                    await client.uploadChunk(session.uploadId, range.index, blob, {
                        signal,
                        onProgress: (sent) => onProgress?.({ loaded: before + Math.min(sent, blob.size), total }),
                    });
                    break;
                } catch (e) {
                    if (!retryable(e) || attempt >= retries) throw e;
                    await sleep(retryDelayMs * (attempt + 1), signal);
                }
            }
            done.add(range.index);
            onChunk?.(range.index);
            onProgress?.({ loaded: loadedNow(), total });
        }
    };

    const all = () => chunkRanges(total, session.chunkSize, session.chunks).map((r) => r.index);
    onProgress?.({ loaded: loadedNow(), total });
    try {
        await sendChunks(all());
    } catch (e) {
        // Gemerkter Upload beim Backend nicht mehr vorhanden → neu beginnen
        if (!(resume && e instanceof ProbaApiError && e.status === 404)) throw e;
        await startFresh();
        onProgress?.({ loaded: 0, total });
        await sendChunks(all());
    }

    let upload;
    try {
        upload = await client.uploadComplete(session.uploadId, target, { signal });
    } catch (e) {
        if (!(e instanceof ProbaApiError && e.status === 422 && e.code === 'PROBA__CHUNKS_MISSING')) throw e;
        const missing = e.errors[0]?.meta?.missing;
        if (Array.isArray(missing) && missing.length) {
            for (const i of missing) done.delete(i);
            await sendChunks(missing);
        } else {
            await sendChunks(all(), { force: true });
        }
        upload = await client.uploadComplete(session.uploadId, target, { signal });
    }
    return { uploadId: session.uploadId, upload };
}

/** Fehler eines Uploads auf einen Code für die Anzeige abbilden. */
export function errorCode(e) {
    if (isAbort(e)) return 'aborted';
    if (e instanceof ProbaApiError) {
        if (e.status === 413 || e.code === 'PROBA__FILE_TOO_LARGE') return 'tooLarge';
        if (e.status === 415 || e.code === 'PROBA__FORMAT_NOT_ALLOWED') return 'format';
        if (e.status === 0) return 'network';
        return 'server';
    }
    return 'network';
}
