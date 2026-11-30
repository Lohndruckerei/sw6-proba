/**
 * PDF-Seite im Browser als Bild zeichnen (F6b, KONZEPT V2) – mit pdf.js (pdfjs-dist, Legacy-Build für ältere
 * Browser). Wird erst geladen, wenn eine PDF-Vorschau gebraucht wird (eigener Chunk, rund 1,8 MB).
 *
 * pdf.js läuft hier ohne eigenen Web-Worker: Der Worker-Code wird als Modul geladen und als `globalThis.pdfjsWorker`
 * bereitgestellt, dann nutzt pdf.js ihn im Hauptthread („fake worker“). Für ein Vorschaubild einer Seite reicht das,
 * und Shopware muss keine zusätzliche Worker-Datei ausliefern.
 */

let loading = null;

/** pdf.js einmalig laden. */
export function loadPdfJs() {
    if (!loading) {
        loading = Promise.all([
            import(/* webpackChunkName: "pdfjs" */ 'pdfjs-dist/legacy/build/pdf.min.mjs'),
            import(/* webpackChunkName: "pdfjs-worker" */ 'pdfjs-dist/legacy/build/pdf.worker.min.mjs'),
        ]).then(([pdfjs, worker]) => {
            globalThis.pdfjsWorker = worker;
            return pdfjs;
        }).catch((e) => {
            loading = null;
            throw e;
        });
    }
    return loading;
}

/**
 * Zeichnet Seite `page` der PDF unter `url` und gibt eine Bild-URL (data:image/png) zurück.
 * maxPx = längste Kante des Bildes; die Seite wird mit ihrer MediaBox gezeichnet (= Endformat + Beschnitt).
 */
export async function renderPdfPage(url, { page = 1, maxPx = 1200 } = {}) {
    const pdfjs = await loadPdfJs();
    const task = pdfjs.getDocument({ url, withCredentials: true, isEvalSupported: false, disableAutoFetch: true });
    const doc = await task.promise;
    try {
        const p = await doc.getPage(Math.min(page, doc.numPages));
        const base = p.getViewport({ scale: 1 });
        const scale = maxPx / Math.max(base.width, base.height);
        const viewport = p.getViewport({ scale });
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(viewport.width);
        canvas.height = Math.round(viewport.height);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        await p.render({ canvasContext: ctx, viewport }).promise;
        return canvas.toDataURL('image/png');
    } finally {
        doc.destroy();
    }
}
