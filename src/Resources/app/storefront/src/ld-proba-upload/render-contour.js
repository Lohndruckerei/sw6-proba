/**
 * Anzeige zur Schneidlinie unter einer fertigen Datei (F8): Auswahl der Konturfarbe bzw. Anleitung, wenn sie fehlt.
 * Farbmuster aus der Ersatzfarbe der Volltonfarbe (spotColors[].alternate, Vertrag 0.4.1), sonst nur der Name.
 */
import { esc } from './render.js';
import { candidateSwatch, contourMissing, NONE, needsContourChoice } from './contour.js';

/** Farbfeld vor dem Namen (nur Schmuck, der Name trägt die Information). */
function swatch(upload, name) {
    const css = candidateSwatch(upload, name);
    return css ? `<span class="lp-contour__swatch" style="background-color: ${esc(css)}" aria-hidden="true"></span>` : '';
}

export function renderContour(entry, ctx) {
    const { t } = ctx;
    if (entry.status !== 'done' || ctx.contourDisabled) return '';
    if (contourMissing(entry.upload)) {
        return `
        <details class="lp-pages lp-contour-help">
            <summary>${esc(t('contour.howTo'))}</summary>
            <ol>${['step1', 'step2', 'step3', 'step4'].map((s) => `<li>${esc(t(`contour.${s}`))}</li>`).join('')}</ol>
        </details>`;
    }
    if (!needsContourChoice(entry.upload)) return '';
    const name = `lp-contour-${entry.id}`;
    const options = [...entry.upload.cutContour.candidates, NONE];
    return `
        <fieldset class="lp-pages lp-pages--question" data-lp-contour="${esc(entry.id)}">
            <legend class="lp-pages__legend">${esc(t('contour.question'))}</legend>
            <p class="lp-pages__intro">${esc(t('contour.intro'))}</p>
            ${options.map((c, i) => `
            <div class="form-check">
                <input class="form-check-input" type="radio" name="${esc(name)}" id="${esc(name)}-${i}" value="${esc(c)}" data-lp-contour-choice="${esc(entry.id)}"${entry.contour === c ? ' checked' : ''}>
                <label class="form-check-label" for="${esc(name)}-${i}">${c === NONE ? esc(t('contour.none')) : `${swatch(entry.upload, c)}<span class="lp-contour__name">${esc(c)}</span>`}</label>
            </div>`).join('')}
            ${entry.contour === NONE ? `<p class="lp-pages__hint">${esc(t('contour.noneHint'))}</p>` : ''}
            ${entry.contour ? '' : `<p class="lp-pages__open">${esc(t('contour.open'))}</p>`}
        </fieldset>`;
}
