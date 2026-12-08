/**
 * Beispielfälle aus dem Vertrag für den Testbetrieb im Shop (nur geladen, wenn `fake: true`; eigener Chunk).
 * Webpack bündelt die JSON-Dateien direkt aus docs/contract/fixtures – keine Kopie, die veralten kann.
 * Welcher Fall zu welcher Datei passt: fakeFixtureFor() in fake-client.js.
 */
import options from '../../../../../../docs/contract/fixtures/options.json';
import pdfOk from '../../../../../../docs/contract/fixtures/upload/pdf-ok.json';
import ohneBeschnittRgb from '../../../../../../docs/contract/fixtures/upload/pdf-ohne-beschnitt-rgb.json';
import dreiSeiten from '../../../../../../docs/contract/fixtures/upload/pdf-3-seiten-30-stueck.json';
import konturUnklar from '../../../../../../docs/contract/fixtures/upload/pdf-freiform-konturfarbe-unklar.json';
import freiformOhneKontur from '../../../../../../docs/contract/fixtures/upload/pdf-freiform-ohne-kontur.json';
import jpgAufloesung from '../../../../../../docs/contract/fixtures/upload/jpg-aufloesung-gering.json';
import beidseitigEineSeite from '../../../../../../docs/contract/fixtures/upload/pdf-4-4-nur-vorderseite.json';
import zipTakeover from '../../../../../../docs/contract/fixtures/upload/zip-uebernahme-offener-daten.json';
import epsOhneVorschau from '../../../../../../docs/contract/fixtures/upload/eps-ohne-vorschau.json';
import bohrungen from '../../../../../../docs/contract/fixtures/upload/pdf-bohrungen-4.json';
import formatGeaendert from '../../../../../../docs/contract/fixtures/quick-check/format-geaendert.json';
import fehlermeldungOffen from '../../../../../../docs/contract/fixtures/link/fehlermeldung-offen.json';
import datentausch from '../../../../../../docs/contract/fixtures/link/datentausch.json';
import offen from '../../../../../../docs/contract/fixtures/approval/offen.json';
import offenMitHinweis from '../../../../../../docs/contract/fixtures/approval/offen-mit-hinweis.json';
import freigegeben from '../../../../../../docs/contract/fixtures/approval/freigegeben.json';
import abgelehntMitNeuenDaten from '../../../../../../docs/contract/fixtures/approval/abgelehnt-mit-neuen-daten.json';
import abgelaufen from '../../../../../../docs/contract/fixtures/approval/abgelaufen.json';
import ueberholt from '../../../../../../docs/contract/fixtures/approval/ueberholt.json';
import bestellungGemischt from '../../../../../../docs/contract/fixtures/account/bestellung-gemischt.json';
import uebersicht from '../../../../../../docs/contract/fixtures/account/uebersicht.json';
import versionenMehrereDateien from '../../../../../../docs/contract/fixtures/account/versionen-mehrere-dateien.json';

export default {
    options,
    uploads: { pdfOk, ohneBeschnittRgb, dreiSeiten, konturUnklar, freiformOhneKontur, jpgAufloesung, beidseitigEineSeite, zipTakeover, epsOhneVorschau, bohrungen },
    quickCheck: { formatGeaendert },
    link: { fehlermeldungOffen, datentausch },
    approval: { offen, offenMitHinweis, freigegeben, abgelehntMitNeuenDaten, abgelaufen, ueberholt },
    account: { bestellungGemischt, uebersicht, versionenMehrereDateien },
};
