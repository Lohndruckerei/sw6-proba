/**
 * Testbetrieb (`fake: true`) und Tests: FakeClient bedient die Schnittstelle von StorefrontClient (api-client.js) aus den
 * Beispielfällen in docs/contract/fixtures. Die Fixtures werden hineingereicht (im Shop aus fake-fixtures.js, in den
 * Tests per fs). Nur per dynamischem Import laden, damit es nicht im Shop-Bundle der Bausteine landet.
 */
import { extensionOf, validateFile } from './validate.js';
import { ProbaApiError, abortError } from './api-client.js';
import { maxFilesOf, partKey, SIZE_RULE, sizeMismatches, withSizeResult } from './parts.js';

/** Vorgabe der Einstellung maxFiles im Testbetrieb (wie im Backend, VersionParts::DEFAULT_MAX_FILES) */
export const FAKE_MAX_FILES = 4;

/** Token im Testbetrieb → Beispielfall der Druckfreigabe (fixtures/approval); sonst „offen“. */
export const FAKE_APPROVALS = {
    hinweis: 'offenMitHinweis', freigegeben: 'freigegeben', abgelehnt: 'abgelehntMitNeuenDaten',
    abgelaufen: 'abgelaufen', ueberholt: 'ueberholt',
};

/**
 * Beispielfall für den Testbetrieb nach Dateiname bzw. Endung, damit sich jeder Fall im Shop ausprobieren lässt
 * (z. B. „schild-rgb.pdf“ → Beschnitt fehlt + RGB). Schlüssel = Name in fixtures.uploads.
 * „Übernahme offener Daten“ hängt nur an der Daten-Option der Position, nie am Format: dann gibt es für jede Datei
 * keine automatische Prüfung (Beispielfall zipTakeover). Eine ZIP ohne diese Option ist eine normale Datei.
 */
export const FAKE_CASES = [
    { match: /bohr/i, fixture: 'bohrungen' },
    // Store-API 0.9: anderes Endformat (A5) für files.size_mismatch bei mehreren Dateien
    { match: /a5|klein/i, fixture: 'pdfOk', trimMm: { width: 148, height: 210 } },
    { match: /ohne-?kontur/i, fixture: 'freiformOhneKontur' },
    { match: /kontur|freiform/i, fixture: 'konturUnklar' },
    { match: /rgb|ohne-?beschnitt/i, fixture: 'ohneBeschnittRgb' },
    { match: /seiten|motive/i, fixture: 'dreiSeiten' },
    { match: /4-?4|rueckseite|rückseite|flyer/i, fixture: 'beidseitigEineSeite' },
];

export function fakeFixtureFor(fileName, { takeover = false } = {}) {
    const ext = extensionOf(fileName);
    if (takeover) return 'zipTakeover';
    if (['jpg', 'jpeg', 'png', 'tif', 'tiff', 'psd'].includes(ext)) return 'jpgAufloesung';
    if (['eps', 'ai'].includes(ext)) return 'epsOhneVorschau';
    return FAKE_CASES.find((c) => c.match.test(fileName))?.fixture || 'pdfOk';
}

/**
 * Spielt den Vertrag nach: prüft Größe und Format wie das Backend (413/415), zählt Teilstücke (422, wenn welche
 * fehlen) und liefert beim Abschluss den passenden Beispielfall mit Name und Größe der Datei.
 * Der Inhalt der Teilstücke wird nicht gelesen. Mit `storage` (z. B. sessionStorage) überlebt der Stand ein
 * Neuladen der Seite – so lässt sich das Wiederaufnehmen im Testbetrieb ausprobieren.
 */
export class FakeClient {
    /** fixtures: { options, uploads: { pdfOk, zipTakeover } } – Inhalte aus docs/contract/fixtures */
    constructor({ fixtures, delayMs = 0, chunkDelayMs = 0, dataOption = null, storage = null, maxFiles = FAKE_MAX_FILES } = {}) {
        this.maxFiles = maxFiles;
        this.fixtures = fixtures || {};
        this.delayMs = delayMs;
        this.chunkDelayMs = chunkDelayMs;
        this.dataOption = dataOption;
        this.isFake = true;
        this.storage = storage;
        this.uploads = new Map();
        this.load();
    }

    static STORAGE_KEY = 'ldProbaFakeUploads';

    load() {
        try {
            const raw = this.storage?.getItem(FakeClient.STORAGE_KEY);
            for (const [id, u] of Object.entries(raw ? JSON.parse(raw) : {})) this.uploads.set(id, { ...u, received: new Set(u.received) });
        } catch (e) { /* Speicher nicht verfügbar: nur im Arbeitsspeicher */ }
    }

    save() {
        try {
            const obj = {};
            for (const [id, u] of this.uploads) obj[id] = { ...u, received: [...u.received] };
            this.storage?.setItem(FakeClient.STORAGE_KEY, JSON.stringify(obj));
        } catch (e) { /* egal */ }
    }

    newId() {
        const hex = () => Math.floor(Math.random() * 0x10000).toString(16).padStart(4, '0');
        return Array.from({ length: 8 }, hex).join('');
    }

    wait(ms, signal) {
        return new Promise((resolve, reject) => {
            if (signal?.aborted) { reject(abortError()); return; }
            if (!(ms > 0)) { resolve(); return; }
            const timer = setTimeout(() => { signal?.removeEventListener('abort', onAbort); resolve(); }, ms);
            const onAbort = () => { clearTimeout(timer); reject(abortError()); };
            signal?.addEventListener('abort', onAbort, { once: true });
        });
    }

    async options() {
        await this.wait(this.delayMs);
        if (!this.fixtures.options) throw new Error('options fixture missing');
        // ab 0.9: höchstens maxFiles Dateien je Position (Beispielfall ohne Feld → Vorgabe des Backends)
        return { maxFiles: this.maxFiles, ...structuredClone(this.fixtures.options) };
    }

    async uploadStart({ fileName, size }, { signal } = {}) {
        await this.wait(this.delayMs, signal);
        const options = this.fixtures.options;
        const v = validateFile({ name: fileName, size }, options, { dataOption: this.dataOption });
        if (!v.ok && v.code === 'tooLarge') throw new ProbaApiError(413, [{ code: 'PROBA__FILE_TOO_LARGE', detail: 'Datei zu groß' }]);
        if (!v.ok && v.code === 'format') throw new ProbaApiError(415, [{ code: 'PROBA__FORMAT_NOT_ALLOWED', detail: 'Format nicht erlaubt' }]);
        const chunkSize = options.chunkSize;
        const chunks = Math.max(1, Math.ceil(size / chunkSize));
        const uploadId = this.newId();
        this.uploads.set(uploadId, { fileName, size, chunks, received: new Set(), takeover: this.dataOption === 'takeover' });
        this.save();
        return { uploadId, chunkSize, chunks };
    }

    async uploadChunk(uploadId, index, blob, { signal, onProgress } = {}) {
        const u = this.uploads.get(uploadId);
        if (!u) throw new ProbaApiError(404);
        if (index < 0 || index >= u.chunks) throw new ProbaApiError(422, [{ code: 'PROBA__CHUNK_INDEX', detail: 'Teilstück unbekannt' }]);
        // Fortschritt in zwei Schritten, damit die Anzeige wie beim echten Upload wandert
        await this.wait(this.chunkDelayMs / 2, signal);
        onProgress?.(Math.floor(blob.size / 2));
        await this.wait(this.chunkDelayMs / 2, signal);
        onProgress?.(blob.size);
        u.received.add(index);
        this.save();
        const missing = [];
        for (let i = 0; i < u.chunks; i++) if (!u.received.has(i)) missing.push(i);
        return { received: u.received.size, missing };
    }

    async uploadComplete(uploadId, target = {}, { signal } = {}) {
        await this.wait(this.delayMs, signal);
        const u = this.uploads.get(uploadId);
        if (!u) throw new ProbaApiError(404);
        if (u.received.size !== u.chunks) {
            const missing = [];
            for (let i = 0; i < u.chunks; i++) if (!u.received.has(i)) missing.push(i);
            throw new ProbaApiError(422, [{ code: 'PROBA__CHUNKS_MISSING', detail: 'Teilstücke fehlen', meta: { missing } }]);
        }
        const name = fakeFixtureFor(u.fileName, { takeover: u.takeover });
        const base = this.fixtures.uploads[name] || this.fixtures.uploads.pdfOk;
        const upload = fakeTrim({ ...structuredClone(base), id: uploadId, fileName: u.fileName, size: u.size });
        if (name === 'zipTakeover') {
            // Beispielfall ist eine ZIP; im Testbetrieb das Format der gewählten Datei nennen
            const ext = extensionOf(u.fileName).toUpperCase();
            for (const r of upload.quickCheck.results) r.message = r.message.replace('(ZIP)', `(${ext})`);
        }
        // Verweise im Beispielfall auf die neue Upload-ID umstellen
        if (upload.preview?.fileUrl) upload.preview.fileUrl = `/ld-proba/upload/${uploadId}/file`;
        for (const s of upload.pages?.suggestion || []) s.uploadId = uploadId;
        return upload;
    }

    async uploadDelete(uploadId) {
        await this.wait(this.delayMs);
        this.uploads.delete(uploadId);
        this.save();
    }

    /** Merkt sich den Payload je Position (mit `storage` auch über Neuladen) und gibt den Stand wie das Backend zurück. */
    async updateLineItemArtwork(lineItemId, payload) {
        await this.wait(this.delayMs);
        if (payload.uploadIds) {
            this.load();
            this.checkParts(payload.uploadIds);
        }
        if (payload.distribution?.length) {
            // wie das Backend: Summe je Position = Stückzahl (hier aus dem Beispielfall der Datei)
            this.load();
            const sum = payload.distribution.reduce((n, r) => n + r.quantity, 0);
            const quantity = this.fakeUpload(payload.distribution[0].uploadId)?.pages?.quantity;
            if (quantity && sum !== quantity) {
                throw new ProbaApiError(422, [{ code: 'PROBA__DISTRIBUTION_SUM', detail: `Die Aufteilung ergibt ${sum} Stück, bestellt sind ${quantity}.`, meta: { sum, quantity } }]);
            }
        }
        const items = this.loadLineItems();
        const next = { ...(items[lineItemId] || {}), ...payload };
        items[lineItemId] = next;
        this.saveLineItems(items);
        return this.cartItem(lineItemId, next);
    }

    /**
     * Wie das Backend beim Anhängen (PartsCheck::attachError): zu viele Dateien bzw. mehrere, aber nicht alle PDF → 422.
     */
    checkParts(uploadIds) {
        const ids = [...new Set(uploadIds || [])];
        const max = maxFilesOf({ maxFiles: this.maxFiles });
        if (ids.length > max) {
            throw max <= 1
                ? new ProbaApiError(422, [{ code: 'PROBA__ONE_FILE_ONLY', detail: 'Nur eine Datei je Position.' }])
                : new ProbaApiError(422, [{ code: 'PROBA__TOO_MANY_FILES', detail: `Höchstens ${max} Dateien je Position.`, meta: { max } }]);
        }
        if (ids.length > 1 && ids.some((id) => this.fakeUpload(id)?.type !== 'pdf')) {
            throw new ProbaApiError(422, [{ code: 'PROBA__PARTS_PDF_ONLY', detail: 'Mehrere Dateien nur als PDF.' }]);
        }
        return ids;
    }

    /**
     * Schnellprüfung gegen neue Sollwerte. Testbetrieb: Weicht das Format der Konfiguration vom Beispielfall
     * (1000 × 700 mm) ab, kommt der Beispielfall „Format geändert“, sonst die Ergebnisse der Datei.
     * Mit `target.holes` (0.8.3, festes Bohrbild) kommt `hole.count_mismatch`, wenn ein Motiv der Datei abweicht.
     * Mehrere Dateien (0.9): `pages` über alle Teile, Seiten je Motiv aus `target.print.sides` vor dem Beispielfall.
     */
    /** Testbetrieb: kleines Platzhalter-PDF statt der echten Vorlage (Store-API 0.9.5) */
    async template() {
        return { blob: new Blob(['%PDF-1.5\n%%EOF\n'], { type: 'application/pdf' }), fileName: 'Druckvorlage.pdf' };
    }

    async quickCheck({ uploadIds, target }) {
        await this.wait(this.delayMs);
        this.load();
        const format = target?.configuration?.format;
        const changed = format && (Number(format.width) !== 1000 || Number(format.height) !== 700);
        const uploads = (uploadIds || []).map((id) => {
            const u = this.fakeUpload(id);
            if (!u) throw new ProbaApiError(404);
            const alt = this.fixtures.quickCheck?.formatGeaendert?.uploads?.[0];
            const results = structuredClone(changed && alt ? alt.results : u.quickCheck.results);
            let status = changed && alt ? alt.status : u.quickCheck.status;
            const mismatch = fakeHoleMismatch(u, target?.holes);
            if (mismatch) {
                results.push(mismatch);
                if (status === 'ok') status = 'warning';
            }
            return { uploadId: id, status, results };
        });
        const order = ['error', 'warning', 'not_checked', 'skipped', 'ok'];
        const status = uploads.map((u) => u.status).sort((a, b) => order.indexOf(a) - order.indexOf(b))[0] || 'ok';
        // Store-API 0.9: mehrere Dateien → Seiten über alle Teile (wie PagesCheck), Ergebnisse je Datei ohne pages.*
        if ((uploadIds || []).length > 1) {
            for (const u of uploads) u.results = u.results.filter((r) => !String(r.key).startsWith('pages.'));
            return { status, uploads, pages: fakePages((uploadIds || []).map((id) => this.fakeUpload(id)), target) };
        }
        return { status, uploads };
    }

    /**
     * Link aus der Fehlermeldung: Beispielfall „offen“; Token „abgelaufen“/„benutzt“ spielen die anderen Zustände,
     * Token „tausch“ liefert den Beispielfall „Datentausch“ (Position schon übergeben, Vertrag 0.6).
     */
    async artworkLink(token) {
        await this.wait(this.delayMs);
        const base = token === 'tausch' ? this.fixtures.link?.datentausch : this.fixtures.link?.fehlermeldungOffen;
        if (!base || token === 'unbekannt') throw new ProbaApiError(404, [{ code: 'PROBA__LINK_INVALID', detail: 'Unbekannter Link' }]);
        const link = structuredClone(base);
        if (token === 'abgelaufen') Object.assign(link, { state: 'expired', canUpload: false });
        if (token === 'benutzt' || this.usedLinks?.has(token)) Object.assign(link, { state: 'used', canUpload: false });
        return link;
    }

    async attachArtworkLink(token, { uploadId, uploadIds = null, acknowledgements = [], distribution = [], answers = [] }) {
        await this.wait(this.delayMs);
        this.load();
        const link = await this.artworkLink(token);
        if (link.state !== 'open') throw new ProbaApiError(410, [{ code: link.state === 'used' ? 'PROBA__LINK_USED' : 'PROBA__LINK_EXPIRED', detail: 'Link nicht mehr gültig' }]);
        // ab 0.9 auch uploadIds[] (Teile a, b …); Prüfung je Teil wie das Backend
        const uploads = this.attachUploads(uploadId, uploadIds, { acknowledgements, answers });
        const upload = uploads[0];
        if ((distribution || []).length) {
            const sum = distribution.reduce((n, r) => n + r.quantity, 0);
            if (sum !== link.target?.quantity) {
                throw new ProbaApiError(422, [{ code: 'PROBA__DISTRIBUTION_SUM', detail: `Die Aufteilung ergibt ${sum} Stück, bestellt sind ${link.target?.quantity}.` }]);
            }
        }
        this.usedLinks = this.usedLinks || new Set();
        this.usedLinks.add(token);
        return { ...link, state: 'used', canUpload: false, uploads };
    }

    /**
     * attach-Wege (Link, Konto, Freigabe „Ändern“): uploadId oder uploadIds[] auflösen und je Teil prüfen wie das Backend –
     * Anzahl/PDF, Hinweise mit Kundenfreigabe ({key} gilt für alle Teile, {uploadId, key} für eines), offene Frage.
     */
    attachUploads(uploadId, uploadIds, { acknowledgements = [], answers = [], notFound = null } = {}) {
        const ids = uploadIds?.length ? this.checkParts(uploadIds) : [uploadId];
        const uploads = ids.map((id) => this.fakeUpload(id));
        if (uploads.some((u) => !u)) throw notFound || new ProbaApiError(404);
        const forPart = (rows, u) => (rows || []).filter((r) => !r.uploadId || r.uploadId === u.id);
        for (const u of uploads) {
            const open = u.quickCheck.results.filter((r) => r.customerApproval && !forPart(acknowledgements, u).some((a) => a.key === r.key));
            if (open.length) throw new ProbaApiError(422, [{ code: 'PROBA__APPROVAL_MISSING', detail: 'Bitte bestätigen Sie die Hinweise zu Ihrer Datei.' }]);
        }
        // Vertrag 0.4: offene Frage zur Rückseite; mehrere Dateien: Gesamtfrage, Antwort an Teil a (ohne uploadId gilt Teil a)
        const q = fakeQuestion(uploads);
        if (q && !forPart(answers, uploads[0]).some((a) => a.key === q.key)) {
            throw new ProbaApiError(422, [{ code: 'PROBA__ANSWER_MISSING', detail: 'Bitte beantworten Sie die Frage zu Ihrer Datei.' }]);
        }
        return uploads;
    }

    /**
     * Druckfreigabe (Vertrag 0.5): Token wählt den Beispielfall (FAKE_APPROVALS), „unbekannt“ → 404.
     * Entschiedene Links merkt sich der Client im Arbeitsspeicher.
     */
    async approval(token) {
        await this.wait(this.delayMs);
        const all = this.fixtures.approval || {};
        if (!all.offen || token === 'unbekannt') throw new ProbaApiError(404, [{ code: 'PROBA__APPROVAL_INVALID', detail: 'Unbekannter Link' }]);
        this.decided = this.decided || new Map();
        if (this.decided.has(token)) return structuredClone(this.decided.get(token));
        return structuredClone(all[FAKE_APPROVALS[token]] || all.offen);
    }

    async decideApproval(token, body = {}) {
        await this.wait(this.delayMs);
        this.load();
        const a = await this.approval(token);
        if (a.state === 'expired') throw new ProbaApiError(410, [{ code: 'PROBA__APPROVAL_EXPIRED', detail: 'Link abgelaufen' }]);
        if (a.state !== 'open') {
            const code = a.state === 'superseded' ? 'PROBA__APPROVAL_SUPERSEDED' : 'PROBA__APPROVAL_DECIDED';
            throw new ProbaApiError(a.state === 'superseded' ? 409 : 410, [{ code, detail: 'Schon entschieden oder überholt', meta: { approval: a } }]);
        }
        if (body.versionId !== a.proof.versionId) throw new ProbaApiError(409, [{ code: 'PROBA__APPROVAL_SUPERSEDED', detail: 'Es gibt einen neueren Korrekturabzug.', meta: { approval: a } }]);
        const name = body.name || null;
        const decidedAt = new Date().toISOString();
        let next;
        if (body.decision === 'approve') {
            if (body.approvalTextHash !== a.approvalText.hash) throw new ProbaApiError(409, [{ code: 'PROBA__APPROVAL_TEXT_CHANGED', detail: 'Der Wortlaut der Freigabe hat sich geändert.', meta: { approval: a } }]);
            const open = (a.acknowledgements || []).filter((x) => !(body.acknowledgements || []).some((k) => k.key === x.key));
            if (open.length) throw new ProbaApiError(422, [{ code: 'PROBA__APPROVAL_MISSING', detail: 'Bitte bestätigen Sie die Hinweise.' }]);
            next = { ...a, state: 'approved', decision: { result: 'approved', decidedAt, name, comment: null, newVersion: false } };
        } else if (body.decision === 'reject') {
            if (body.uploadId || body.uploadIds?.length) {
                if (!a.canUpload) throw new ProbaApiError(422, [{ code: 'PROBA__UPLOAD_NOT_ALLOWED', detail: 'Neue Daten sind hier nicht möglich.' }]);
                this.attachUploads(body.uploadId, body.uploadIds, {
                    acknowledgements: body.acknowledgements, answers: body.answers,
                    notFound: new ProbaApiError(404, [{ code: 'PROBA__APPROVAL_INVALID', detail: 'Upload unbekannt' }]),
                });
            } else if (!String(body.comment || '').trim()) {
                throw new ProbaApiError(422, [{ code: 'PROBA__COMMENT_REQUIRED', detail: 'Bitte beschreiben Sie, was wir ändern sollen.' }]);
            }
            next = { ...a, state: 'rejected', decision: { result: 'rejected', decidedAt, name, comment: body.comment || null, newVersion: !!(body.uploadId || body.uploadIds?.length) } };
        } else {
            throw new ProbaApiError(422, [{ code: 'PROBA__DECISION_INVALID', detail: 'Entscheidung fehlt.' }]);
        }
        Object.assign(next, { canDecide: false, canUpload: false });
        this.decided.set(token, next);
        return structuredClone(next);
    }

    /**
     * Kundenkonto (Vertrag 0.7): jede Bestellung liefert den Beispielfall „gemischt“ (mit der gefragten orderId);
     * attach und Freigabe ändern den Stand der Position im Arbeitsspeicher wie das Backend.
     */
    async accountSummary(orderIds = []) {
        await this.wait(this.delayMs);
        const orders = this.fixtures.account?.uebersicht?.orders || [];
        return { orders: structuredClone(orders.filter((o) => orderIds.includes(o.orderId))) };
    }

    /**
     * Beispielbestellung des Kontos: „gemischt“ plus die Position aus „versionen-mehrere-dateien“ (Store-API 0.9:
     * Grundnummer, Teile, Versionsliste), damit der Testbetrieb beide Stände zeigt.
     */
    accountBase() {
        const base = this.fixtures.account?.bestellungGemischt;
        if (!base) return null;
        const more = this.fixtures.account?.versionenMehrereDateien?.items || [];
        return { ...base, items: [...base.items, ...more.filter((i) => !base.items.some((b) => b.orderLineItemId === i.orderLineItemId))] };
    }

    async accountOrder(orderId) {
        await this.wait(this.delayMs);
        const base = this.accountBase();
        if (!base || orderId === 'unbekannt') throw new ProbaApiError(404, [{ code: 'PROBA__ORDER_NOT_FOUND', detail: 'Bestellung nicht gefunden' }]);
        this.accountItems = this.accountItems || new Map();
        const order = structuredClone(base);
        order.orderId = orderId;
        order.items = order.items.map((i) => structuredClone(this.accountItems.get(i.orderLineItemId) || i));
        return order;
    }

    accountItem(orderLineItemId) {
        const base = this.accountBase()?.items?.find((i) => i.orderLineItemId === orderLineItemId);
        return structuredClone(this.accountItems?.get(orderLineItemId) || base || null);
    }

    async replyAccount(orderLineItemId, { text = '', currentVersionId = null } = {}) {
        await this.wait(this.delayMs);
        this.load();
        this.accountItems = this.accountItems || new Map();
        const item = this.accountItem(orderLineItemId);
        if (!item) throw new ProbaApiError(404, [{ code: 'PROBA__LINE_ITEM_NOT_FOUND', detail: 'Position nicht gefunden' }]);
        if (item.status !== 'question') throw new ProbaApiError(409, [{ code: 'PROBA__NO_QUESTION_OPEN', detail: 'Keine offene Rückfrage', meta: { item } }]);
        if ((item.currentFile?.versionId ?? null) !== currentVersionId) throw new ProbaApiError(409, [{ code: 'PROBA__VERSION_OUTDATED', detail: 'Es gibt eine neuere Version', meta: { item } }]);
        if (!String(text).trim()) throw new ProbaApiError(422, [{ code: 'PROBA__INVALID_REQUEST', detail: 'Text fehlt' }]);
        Object.assign(item, { status: 'manual_review', nextAction: null, message: null });

        return item;
    }

    async attachAccount(orderLineItemId, { uploadId, uploadIds = null, currentVersionId = null, acknowledgements = [], answers = [] } = {}) {
        await this.wait(this.delayMs);
        this.load();
        this.accountItems = this.accountItems || new Map();
        const item = this.accountItem(orderLineItemId);
        if (!item) throw new ProbaApiError(404, [{ code: 'PROBA__LINE_ITEM_NOT_FOUND', detail: 'Position nicht gefunden' }]);
        if (!item.canUpload) throw new ProbaApiError(409, [{ code: 'PROBA__UPLOAD_NOT_ALLOWED', detail: 'Gerade nicht möglich', meta: { uploadBlockedReason: item.uploadBlockedReason, item } }]);
        if ((item.currentFile?.versionId ?? null) !== currentVersionId) throw new ProbaApiError(409, [{ code: 'PROBA__VERSION_OUTDATED', detail: 'Es gibt eine neuere Version', meta: { item } }]);
        const uploads = this.attachUploads(uploadId, uploadIds, {
            acknowledgements, answers, notFound: new ProbaApiError(404, [{ code: 'PROBA__ORDER_NOT_FOUND', detail: 'Upload unbekannt' }]),
        });
        const upload = uploads[0];
        const now = new Date().toISOString();
        // ab 0.9: mehrere Dateien = eine Version mit Teilen; Versionsliste neueste zuerst (interner Name nur fürs Portal)
        const parts = fakeParts(uploads);
        const versionNumber = Math.max(0, ...(item.versions || []).map((v) => v.versionNumber), item.currentFile?.versionNumber || 0) + 1;
        const version = {
            versionId: this.newId(), versionNumber, fileName: upload.fileName,
            internalName: `${item.baseNumber || 'X'}${versionNumber > 1 ? `-${versionNumber}` : ''}`, parts, uploadedAt: now, source: 'customer',
            state: item.exchange ? 'requested' : 'current', approved: false, approvedAt: null, approvedBy: null, proofUrl: null,
        };
        if (item.exchange) {
            Object.assign(item, { status: 'exchange_requested', nextAction: null, exchangeRequest: { status: 'open', requestedAt: now, decidedAt: null, fileName: upload.fileName, text: null } });
            if (item.versions) item.versions = [version, ...item.versions.filter((v) => v.state !== 'requested')];
        } else {
            Object.assign(item, {
                status: 'manual_review', nextAction: null, message: null, deliveryNote: null,
                currentFile: {
                    versionId: version.versionId, versionNumber, fileName: upload.fileName, uploadedAt: now, source: 'customer',
                    fileUrl: `/ld-proba/account/line-item/${orderLineItemId}/file`,
                    pageCount: uploads.reduce((n, u) => n + (u.pageCount || 1), 0), parts,
                },
            });
            if (item.versions) item.versions = [version, ...item.versions.map((v) => (v.state === 'current' ? { ...v, state: 'replaced' } : v))];
        }
        this.accountItems.set(orderLineItemId, item);
        return structuredClone(item);
    }

    async accountApproval(orderLineItemId) {
        await this.wait(this.delayMs);
        const item = this.accountItem(orderLineItemId);
        if (!item) throw new ProbaApiError(404, [{ code: 'PROBA__LINE_ITEM_NOT_FOUND', detail: 'Position nicht gefunden' }]);
        const a = await this.approval(`account:${orderLineItemId}`);
        if (item.status !== 'awaiting_approval' && a.state === 'open') throw new ProbaApiError(404, [{ code: 'PROBA__APPROVAL_NOT_OPEN', detail: 'Keine Freigabe offen' }]);
        a.proof.preview.fileUrl = `/ld-proba/account/line-item/${orderLineItemId}/approval/file`;
        return a;
    }

    async decideAccountApproval(orderLineItemId, body) {
        const item = this.accountItem(orderLineItemId);
        if (!item) throw new ProbaApiError(404, [{ code: 'PROBA__LINE_ITEM_NOT_FOUND', detail: 'Position nicht gefunden' }]);
        const res = await this.decideApproval(`account:${orderLineItemId}`, body);
        Object.assign(item, res.state === 'approved'
            ? { status: 'approved', nextAction: null, canUpload: true, uploadBlockedReason: null }
            : { status: 'manual_review', nextAction: null, canUpload: true, uploadBlockedReason: null });
        this.accountItems = this.accountItems || new Map();
        this.accountItems.set(orderLineItemId, item);
        return res;
    }

    async cartArtwork() {
        await this.wait(this.delayMs);
        // Andere Bausteine der Seite haben eigene Fake-Clients: gemeinsamen Speicher neu lesen
        this.load();
        const items = Object.entries(this.loadLineItems()).map(([id, a]) => this.cartItem(id, a));
        const blocks = (i) => i.state === 'choice_missing' || i.state === 'approval_missing'
            || (i.reminder && i.uploads.some((u) => u.pages?.question || u.cutContour?.status === 'choose'));
        return { canOrder: !items.some(blocks), items };
    }

    /**
     * Stand einer Position wie /cart/artwork (vereinfacht): Lieferweg, Liefertermin-Hinweis, Uploads aus den
     * Beispielfällen, offene Kundenfreigaben (approval_missing) und Fragen zu den Seiten (reminder).
     */
    cartItem(lineItemId, artwork) {
        const delivery = artwork.delivery || null;
        const later = delivery === 'later' || delivery === 'external';
        let uploads = withPartSizes(delivery === 'upload' ? (artwork.uploadIds || []).map((id) => this.fakeUpload(id)).filter(Boolean) : []);
        if (uploads.length > 1) {
            // wie der Kern (kern/seitenfrage-teile): Gesamtfrage nur an Teil a, die anderen Teile ohne Frage
            const combined = fakeQuestion(uploads);
            uploads = uploads.map((u, i) => ({ ...u, pages: { ...(u.pages || {}), question: i === 0 ? combined : null } }));
        }
        const acks = artwork.acknowledgements || [];
        const openApprovals = uploads.flatMap((u) => u.quickCheck.results.filter((r) => r.customerApproval && !acks.some((a) => a.uploadId === u.id && a.key === r.key))
            .map((r) => ({ uploadId: u.id, key: r.key, message: r.message })));
        // Mehrere Dateien (0.9): eine Frage über alle Teile, Antwort an Teil a
        const q = fakeQuestion(uploads);
        const question = q && !(artwork.answers || []).some((a) => a.uploadId === uploads[0].id && a.key === q.key) ? { pages: { question: q } } : null;
        const contour = uploads.some((u) => u.cutContour?.status === 'choose') && !artwork.cutContourColor;
        const worst = uploads.map((u) => u.quickCheck.status).includes('error') ? 'upload_error' : uploads.some((u) => u.quickCheck.status === 'warning') ? 'upload_warning' : 'upload_ok';
        let state = 'choice_missing';
        if (delivery === 'later') state = 'later';
        else if (delivery === 'external') state = 'external';
        else if (delivery === 'upload') state = openApprovals.length ? 'approval_missing' : worst;
        let reminder = null;
        if (openApprovals.length) reminder = 'Bitte bestätigen Sie die Hinweise zu Ihrer Datei oder laden Sie eine bessere Datei hoch.';
        else if (question) reminder = `Bitte beantworten Sie die Frage zu Ihrer Datei: ${question.pages.question.text}`;
        else if (contour) reminder = 'Bitte wählen Sie, welche Volltonfarbe Ihre Schneidlinie ist.';
        return {
            lineItemId, requiresArtwork: true, artwork: structuredClone(artwork), state, uploads, openApprovals, reminder,
            parts: uploads.length > 1 ? fakeParts(uploads).map((p, i) => ({ ...p, uploadId: uploads[i].id })) : null,
            deliveryNote: later ? 'Der Liefertermin gilt ab Eingang der Druckdaten.' : null,
        };
    }

    /** Upload mit Schnellprüfung aus dem gemerkten Stand (Beispielfall nach Dateiname). */
    fakeUpload(uploadId) {
        const u = this.uploads.get(uploadId);
        if (!u) return null;
        const base = this.fixtures.uploads?.[fakeFixtureFor(u.fileName, { takeover: u.takeover })] || this.fixtures.uploads?.pdfOk;
        return base ? fakeTrim({ ...structuredClone(base), id: uploadId, fileName: u.fileName, size: u.size }) : null;
    }

    static LINE_ITEMS_KEY = 'ldProbaFakeLineItems';

    loadLineItems() {
        try {
            if (this.storage) return JSON.parse(this.storage.getItem(FakeClient.LINE_ITEMS_KEY) || '{}');
        } catch (e) { /* kaputt oder gesperrt */ }
        this.memoryLineItems = this.memoryLineItems || {};
        return this.memoryLineItems;
    }

    saveLineItems(items) {
        try {
            if (this.storage) { this.storage.setItem(FakeClient.LINE_ITEMS_KEY, JSON.stringify(items)); return; }
        } catch (e) { /* egal */ }
        this.memoryLineItems = items;
    }
}

/**
 * Testbetrieb (Vertrag 0.8.3): `hole.count_mismatch` wie im Backend (ContourCheck), vereinfacht – festes Bohrbild
 * (countSource fixed/manual) mit perPiece, gezählte Bohrungen je Motiv aus contours.hole.pages; sonst null.
 */
export function fakeHoleMismatch(upload, holes) {
    const expected = Number(holes?.perPiece);
    if (!holes || !['fixed', 'manual'].includes(holes.countSource) || !Number.isFinite(expected)) return null;
    const off = (upload?.contours?.hole?.pages || []).filter((p) => p.count !== null && p.count !== expected);
    if (!off.length) return null;
    const motifs = off.map((p) => p.motif ?? p.page).join(', ');
    return {
        key: 'hole.count_mismatch', status: 'warning', customerApproval: false,
        message: `Bohrungen weichen ab: Motiv ${motifs} hat ${off.map((p) => p.count).join(', ')}, bestellt sind ${expected} je Stück.`,
        fix: 'Es gilt die Zahl aus der Datei, sonst Datei oder Bohrbild anpassen.', value: off[0].count, expected,
    };
}

/** Testbetrieb: Endformat nach Dateiname (FAKE_CASES mit trimMm, z. B. „…-a5.pdf“) auf alle Seiten setzen. */
export function fakeTrim(upload) {
    const c = FAKE_CASES.find((x) => x.trimMm && x.match.test(upload?.fileName || ''));
    if (!c) return upload;
    for (const p of upload.pageList || []) p.trimMm = { ...c.trimMm };
    return upload;
}

/** Teile a, b … wie /cart/artwork bzw. Konto (fileName des Kunden, Seiten fortlaufend); null bei einer Datei. */
export function fakeParts(uploads) {
    if ((uploads || []).length < 2) return null;
    let offset = 0;
    return uploads.map((u, i) => {
        const pageCount = u.pageCount || 1;
        const part = { key: partKey(i), fileName: u.fileName, pageCount, pageOffset: offset };
        offset += pageCount;
        return part;
    });
}

/** Wie CartArtworkService: files.size_mismatch am Teil mit anderem Endformat als Teil a. */
export function withPartSizes(uploads) {
    const m = sizeMismatches(uploads.map((u) => ({ id: u.id, status: 'done', upload: u })));
    return uploads.map((u) => {
        const hit = m.find((x) => x.id === u.id);
        if (!hit) return u;
        const r = { key: SIZE_RULE, status: 'error', customerApproval: false,
            message: `Datei ${hit.key.toUpperCase()} hat ein anderes Endformat (${hit.value.widthMm} × ${hit.value.heightMm} mm) als Datei A (${hit.expected.widthMm} × ${hit.expected.heightMm} mm).`,
            fix: 'Alle Dateien einer Position brauchen dasselbe Endformat. Bitte laden Sie die Datei im richtigen Format hoch.',
            value: { ...hit.value, part: hit.key }, expected: hit.expected };
        return { ...u, quickCheck: withSizeResult(u.quickCheck, r) };
    });
}

/**
 * Seiten über alle Teile wie PagesCheck im Backend (vereinfacht): Soll (Motive, Stück, Seiten je Motiv) aus dem Beispielfall
 * von Teil a, Seiten = Summe der Teile, Vorschlag je uploadId + Seite des Teils.
 */
export function fakePages(uploads, target = null) {
    const ref = uploads[0]?.pages || {};
    const motifs = Math.max(1, ref.motifs || 1);
    const perMotif = Math.max(1, ref.perMotif || 1);
    const quantity = Math.max(1, ref.quantity || motifs * perMotif);
    // Store-API 0.9: Druckangaben aus Mensura (target.print.sides) vor dem Beispielfall
    const sides = [1, 2, '1', '2'].includes(target?.print?.sides) ? Number(target.print.sides) : (ref.sides === 2 ? 2 : 1);
    const expected = motifs * sides;
    const units = uploads.flatMap((u) => Array.from({ length: Math.max(1, u?.pageCount || 1) }, (_, i) => ({ uploadId: u.id, page: i + 1 })));
    const total = units.length;
    const pages = { total, quantity, motifs, perMotif, sides, expected, mode: 'match', suggestion: [], question: null };
    if (sides === 2 && (total < expected || total % 2 === 1)) return { ...pages, mode: 'ask', question: ref.question || null };
    const front = sides === 2 ? units.filter((u) => u.page % 2 === 1) : units;
    if (total === expected) return { ...pages, suggestion: front.map((u) => ({ ...u, quantity: perMotif })) };
    const count = sides === 2 ? Math.floor(total / 2) : total;
    if (count > 0 && quantity % count === 0) return { ...pages, mode: 'even', suggestion: front.map((u) => ({ ...u, quantity: quantity / count })) };
    return { ...pages, mode: 'manual' };
}

/** Frage zu den Seiten: eine Datei wie im Beispielfall, mehrere über alle Teile (fakePages) – null ohne Frage. */
export function fakeQuestion(uploads) {
    if ((uploads || []).length > 1) return fakePages(uploads).question || null;
    return uploads?.[0]?.pages?.question || null;
}
