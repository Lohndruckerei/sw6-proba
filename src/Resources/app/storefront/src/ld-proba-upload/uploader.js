/**
 * Upload einer Datei in Teilstücken (FRONTEND.md F1, KONZEPT U7, Vertrag: anmelden → Teilstücke → abschließen).
 * Ohne DOM; `client` ist StorefrontClient oder FakeClient (api-client.js), `file` ein File/Blob mit name, size, slice().
 *
 * - Teilstücke nacheinander (eine Verbindung je Datei schont die Leitung des Kunden)
 * - Fortschritt in Bytes über alle Teilstücke: onProgress({ loaded, total })
 * - Netzfehler und 5xx bei einem Teilstück: bis zu `retries` weitere Versuche mit Wartezeit; 4xx sofort Fehler
 * - Abbrechen über AbortSignal (wirft DOMException 'AbortError')
 * Wiederaufnehmen nach Abbruch oder Neuladen (fehlende Teilstücke) folgt in F1c.
 */
import { ProbaApiError } from './api-client.js';

export const DEFAULT_RETRIES = 3;

const isAbort = (e) => e?.name === 'AbortError';
const retryable = (e) => e instanceof ProbaApiError ? (e.status === 0 || e.status >= 500) : !isAbort(e);

function sleep(ms, signal) {
    return new Promise((resolve, reject) => {
        if (signal?.aborted) { reject(new DOMException('Abgebrochen', 'AbortError')); return; }
        const timer = setTimeout(resolve, ms);
        signal?.addEventListener('abort', () => { clearTimeout(timer); reject(new DOMException('Abgebrochen', 'AbortError')); }, { once: true });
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

/**
 * Lädt `file` hoch und gibt den Upload mit Schnellprüfung zurück.
 * hooks: onStart({ uploadId, chunks }), onProgress({ loaded, total })
 */
export async function uploadFile(client, file, {
    target = {}, signal, onStart, onProgress, retries = DEFAULT_RETRIES, retryDelayMs = 1000,
} = {}) {
    const total = file.size;
    const start = await client.uploadStart({ fileName: file.name, size: total, mimeType: file.type }, { signal });
    onStart?.({ uploadId: start.uploadId, chunks: start.chunks });

    let done = 0; // Bytes vollständig übertragener Teilstücke
    onProgress?.({ loaded: 0, total });
    for (const range of chunkRanges(total, start.chunkSize, start.chunks)) {
        const blob = file.slice(range.start, range.end);
        for (let attempt = 0; ; attempt++) {
            try {
                await client.uploadChunk(start.uploadId, range.index, blob, {
                    signal,
                    onProgress: (sent) => onProgress?.({ loaded: done + Math.min(sent, blob.size), total }),
                });
                break;
            } catch (e) {
                if (!retryable(e) || attempt >= retries) throw e;
                await sleep(retryDelayMs * (attempt + 1), signal);
            }
        }
        done += range.end - range.start;
        onProgress?.({ loaded: done, total });
    }
    const upload = await client.uploadComplete(start.uploadId, target, { signal });
    return { uploadId: start.uploadId, upload };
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
