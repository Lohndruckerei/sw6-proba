/**
 * Vorschau einer hochgeladenen Datei (F6, KONZEPT V2): Bild der Seite mit Linien für Endformat (Schnitt),
 * Beschnitt und Sicherheitsabstand. Rein funktional (Geometrie + SVG), ohne DOM.
 *
 * Bildquelle (in dieser Reihenfolge): Vorschaubild des Servers (preview.server → /preview/{page}), bei JPG/PNG die
 * Originaldatei (preview.fileUrl), bei PDF die Originaldatei über pdf.js (F6b, pdf-render.js: der Platzhalter trägt
 * data-lp-preview-pdf und wird beim Aufklappen ersetzt), sonst Platzhalter mit Maßen.
 *
 * Ereignis an Mensura (Teilungsvorschau F17): `ldProba:preview` auf document,
 * detail { uploadId, productId, lineItemId, page, pages, imageUrl, trimMm, bleedMm, mediaMm, safetyMm }.
 * Fragt Mensura nach (`ldMensura:previewRequest` { productId }, z. B. wenn die Teilungsvorschau später geladen wird),
 * sendet der Konfigurator-Baustein dieses Produkts den zuletzt gesendeten Stand erneut (previewReply). Vorerst Seite 1.
 */
import { esc } from './render.js';

export const PROBA_PREVIEW = 'ldProba:preview';
export const MENSURA_PREVIEW_REQUEST = 'ldMensura:previewRequest';
/** Sicherheitsabstand, wenn die Seite keinen Wert mitbringt (mm, innen am Endformat). Ab Vertrag 0.4 kommt er aus
 *  dem Prüfprofil je Material: pageList[].safetyMm. */
export const DEFAULT_SAFETY_MM = 3;

const IMAGE_TYPES = ['jpg', 'png'];

/** Seite (1-basiert) aus pageList; fehlt sie, null. */
export function pageInfo(upload, page = 1) {
    const p = (upload?.pageList || []).find((x) => x.page === page) || (upload?.pageList || [])[page - 1];
    if (!p?.trimMm?.width || !p?.trimMm?.height) return null;
    const b = p.bleedMm || {};
    const bleed = { top: +b.top || 0, right: +b.right || 0, bottom: +b.bottom || 0, left: +b.left || 0 };
    return {
        page: p.page || page,
        safetyMm: Number.isFinite(+p.safetyMm) && p.safetyMm !== null ? +p.safetyMm : null,
        trimMm: { width: +p.trimMm.width, height: +p.trimMm.height },
        bleedMm: bleed,
        mediaMm: { width: +p.trimMm.width + bleed.left + bleed.right, height: +p.trimMm.height + bleed.top + bleed.bottom },
    };
}

/** URL des Bildes für die Vorschau oder null (dann Platzhalter bzw. später pdf.js). */
export function imageUrl(upload, { storefrontUrl = '', page = 1 } = {}) {
    if (!upload?.id) return null;
    const base = String(storefrontUrl || '').replace(/\/$/, '');
    // previewBase: andere Quelle der Vorschaubilder, z. B. /ld-proba/approval/{token}/preview beim Korrekturabzug
    if (upload.preview?.server) return `${base}${upload.preview.previewBase || `/ld-proba/upload/${encodeURIComponent(upload.id)}/preview`}/${page}`;
    if (upload.preview?.browser && IMAGE_TYPES.includes(upload.type) && upload.preview.fileUrl) {
        const u = upload.preview.fileUrl;
        return /^https?:\/\//.test(u) ? u : `${base}${u.startsWith('/') ? '' : '/'}${u}`;
    }
    return null;
}

/** URL der Originaldatei (für pdf.js) oder null. */
export function fileUrl(upload, { storefrontUrl = '' } = {}) {
    const u = upload?.preview?.fileUrl;
    if (!u) return null;
    const base = String(storefrontUrl || '').replace(/\/$/, '');
    return /^https?:\/\//.test(u) ? u : `${base}${u.startsWith('/') ? '' : '/'}${u}`;
}

/** Braucht die Datei pdf.js (PDF im Browser, kein Server-Bild)? */
export function needsPdfJs(upload) {
    return !!upload?.preview?.browser && !upload.preview.server && upload.type === 'pdf';
}

/**
 * Rechtecke in mm (Ursprung links oben der Datei): media (ganze Datei inkl. Beschnitt), trim (Endformat),
 * safety (Sicherheitsabstand innen). safety = null, wenn das Format zu klein dafür ist.
 */
export function boxes(info, safetyMm = DEFAULT_SAFETY_MM) {
    const { trimMm: t, bleedMm: b, mediaMm: m } = info;
    const trim = { x: b.left, y: b.top, width: t.width, height: t.height };
    const s = Math.max(0, safetyMm);
    const safety = t.width > 2 * s && t.height > 2 * s && s > 0
        ? { x: trim.x + s, y: trim.y + s, width: t.width - 2 * s, height: t.height - 2 * s } : null;
    return { media: { x: 0, y: 0, width: m.width, height: m.height }, trim, safety, hasBleed: b.top + b.right + b.bottom + b.left > 0 };
}

/**
 * Linien der Schneidlinie auf einer Seite (upload.cutLines, Vertrag 0.9.6) mit dem Namen der Farbe.
 * Farbe: die gewählte (`chosen`, nur wenn es eine der Linienfarben ist), sonst cutContour.selected, sonst die einzige.
 * Ohne Treffer { name: null, lines: [] }.
 */
export function cutLinesOf(upload, page = 1, chosen = null) {
    const colors = upload?.cutLines?.colors;
    if (!colors || typeof colors !== 'object') return { name: null, lines: [] };
    const names = Object.keys(colors);
    const name = [chosen, upload?.cutContour?.selected].find((c) => c && names.includes(c))
        || (names.length === 1 && upload?.cutContour?.status !== 'choose' ? names[0] : null);
    const lines = name ? (colors[name] || []).filter((l) => (l.page || 1) === page && Array.isArray(l.points) && l.points.length > 1) : [];

    return { name, lines };
}

const n = (v) => Math.round(v * 100) / 100;
const fmt = (v, locale) => new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(v);

/** Vorschau als HTML: Bild bzw. Platzhalter, SVG-Linien darüber, Legende (Linienart + Text, nie nur Farbe). */
export function renderPreview(upload, { t, locale = 'de-DE', storefrontUrl = '', safetyMm = DEFAULT_SAFETY_MM, page = 1, contour = null } = {}) {
    const info = pageInfo(upload, page);
    if (!info) return '';
    // Wert der Seite (Prüfprofil, Vertrag 0.4) vor dem Standard
    safetyMm = info.safetyMm ?? safetyMm;
    const bx = boxes(info, safetyMm);
    const { width: W, height: H } = info.mediaMm;
    const url = imageUrl(upload, { storefrontUrl, page });
    const pdf = !url && needsPdfJs(upload) ? fileUrl(upload, { storefrontUrl }) : null;
    const size = `${fmt(info.trimMm.width, locale)} × ${fmt(info.trimMm.height, locale)} mm`;
    const alt = t('preview.alt', { name: upload.fileName, page: info.page, size });
    // Bild als <image> im SVG, damit Linien und Bild exakt im selben Maßstab liegen
    const placeholder = `<rect class="lp-preview__placeholder" x="0" y="0" width="${n(W)}" height="${n(H)}"/>
           <text class="lp-preview__placeholder-text" x="${n(W / 2)}" y="${n(H / 2)}" text-anchor="middle" dominant-baseline="middle" font-size="${n(Math.min(W, H) / 12)}">${esc(size)}</text>`;
    let image = placeholder;
    if (url) image = `<image href="${esc(url)}" x="0" y="0" width="${n(W)}" height="${n(H)}" preserveAspectRatio="none"/>`;
    // PDF: Platzhalter, den das Plugin beim Aufklappen durch die mit pdf.js gezeichnete Seite ersetzt
    if (pdf) image = `<g data-lp-preview-pdf="${esc(pdf)}" data-lp-preview-page="${info.page}" data-lp-preview-w="${n(W)}" data-lp-preview-h="${n(H)}">${placeholder}</g>`;
    const stroke = n(Math.max(W, H) / 300);
    const bleedMask = bx.hasBleed
        ? `<path class="lp-preview__bleed" fill-rule="evenodd" d="M0 0H${n(W)}V${n(H)}H0Z M${n(bx.trim.x)} ${n(bx.trim.y)}h${n(bx.trim.width)}v${n(bx.trim.height)}h-${n(bx.trim.width)}Z"/>` : '';
    const safety = bx.safety
        ? `<rect class="lp-preview__safety" x="${n(bx.safety.x)}" y="${n(bx.safety.y)}" width="${n(bx.safety.width)}" height="${n(bx.safety.height)}" fill="none" stroke-width="${stroke}" stroke-dasharray="${n(stroke * 2)} ${n(stroke * 2)}"/>` : '';
    // Konturschnitt (cutContour vorhanden): das Endformat ist nicht die Schneidlinie, die steht in der Datei
    const contourCut = !!upload.cutContour;
    const cut = contourCut ? cutLinesOf(upload, info.page, contour) : { name: null, lines: [] };
    const cutPath = cut.lines.map((l) => `M${l.points.map(([x, y]) => `${n(bx.trim.x + x)} ${n(bx.trim.y + y)}`).join('L')}${l.closed ? 'Z' : ''}`).join('');
    const cutSvg = cutPath ? `<path class="lp-preview__cut" d="${cutPath}" fill="none" stroke-width="${stroke}"/>` : '';
    // PT-4: Text zu nah an der Schnittkante (safety.margin, regions in mm ab Endformat) rot umrandet
    const near = ((upload.quickCheck?.results || []).find((r) => r.key === 'safety.margin')?.regions || []).filter((g) => g.page === info.page);
    const nearSvg = near.map((g) => `<rect class="lp-preview__near" x="${n(bx.trim.x + g.x)}" y="${n(bx.trim.y + g.y)}" width="${n(Math.max(g.width, 1))}" height="${n(Math.max(g.height, 1))}" fill="none" stroke-width="${stroke}"/>`).join('');
    const nearLegend = near.length ? `<li><span class="lp-preview__key lp-preview__key--near" aria-hidden="true"></span>${esc(t('preview.near'))}</li>` : '';
    let cutLegend = '';
    let cutNote = '';
    if (contourCut) {
        if (cutPath) cutLegend = `<li><span class="lp-preview__key lp-preview__key--cut" aria-hidden="true"></span>${esc(t('preview.cut', { name: cut.name }))}</li>`;
        else if (upload.cutContour.status === 'missing') cutNote = `<p class="lp-preview__note lp-preview__note--warn" data-lp-preview-cut>${esc(t('preview.cutMissing'))}</p>`;
        else if (upload.cutContour.status === 'choose' && !cut.name) cutNote = `<p class="lp-preview__note" data-lp-preview-cut>${esc(t('preview.cutChoose'))}</p>`;
        else cutLegend = `<li><span class="lp-preview__key lp-preview__key--cut" aria-hidden="true"></span>${esc(t('preview.cutRead'))}</li>`;
    }
    const legend = [
        `<li><span class="lp-preview__key lp-preview__key--trim" aria-hidden="true"></span>${esc(t(contourCut ? 'preview.trimContour' : 'preview.trim', { size }))}</li>`,
        cutLegend,
        nearLegend,
        bx.hasBleed ? `<li><span class="lp-preview__key lp-preview__key--bleed" aria-hidden="true"></span>${esc(t('preview.bleed'))}</li>` : '',
        bx.safety ? `<li><span class="lp-preview__key lp-preview__key--safety" aria-hidden="true"></span>${esc(t('preview.safety', { mm: fmt(safetyMm, locale) }))}</li>` : '',
    ].join('');
    const note = url ? '' : `<p class="lp-preview__note" data-lp-preview-note>${esc(t(pdf ? 'preview.pdfLoading' : 'preview.none'))}</p>`;
    return `
        <figure class="lp-preview" data-lp-preview>
            <svg class="lp-preview__svg" viewBox="0 0 ${n(W)} ${n(H)}" role="img" aria-label="${esc(alt)}" preserveAspectRatio="xMidYMid meet">
                ${image}${bleedMask}
                <rect class="lp-preview__trim" x="${n(bx.trim.x)}" y="${n(bx.trim.y)}" width="${n(bx.trim.width)}" height="${n(bx.trim.height)}" fill="none" stroke-width="${stroke}"/>
                ${safety}${cutSvg}${nearSvg}
            </svg>
            <figcaption><ul class="lp-preview__legend">${legend}</ul>${cutNote}${note}</figcaption>
        </figure>`;
}

/** Detail für `ldProba:preview` (Mensura F17). */
export function previewDetail(upload, { storefrontUrl = '', productId = null, lineItemId = null, page = 1 } = {}) {
    const info = pageInfo(upload, page);
    if (!info) return null;
    return {
        uploadId: upload.id, productId, lineItemId, page: info.page, pages: upload.pageCount || (upload.pageList || []).length || 1,
        imageUrl: imageUrl(upload, { storefrontUrl, page }), trimMm: info.trimMm, bleedMm: info.bleedMm, mediaMm: info.mediaMm,
        safetyMm: info.safetyMm ?? DEFAULT_SAFETY_MM,
    };
}

/**
 * Antwort auf ldMensura:previewRequest: der zuletzt gesendete detail (bei PDF mit dem gezeichneten Bild), ohne Datei
 * { uploadId: null }. null = Anfrage gilt einem anderen Produkt.
 */
export function previewReply(request, { productId = null, last = null } = {}) {
    const wanted = request?.productId || null;
    if (wanted && productId && wanted !== productId) return null;
    return last ? { ...last } : { uploadId: null, productId, lineItemId: null };
}
