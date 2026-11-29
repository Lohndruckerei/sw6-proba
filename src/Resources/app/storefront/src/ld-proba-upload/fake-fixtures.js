/**
 * Beispielfälle aus dem Vertrag für den Fake-Betrieb im Shop (nur geladen, wenn `fake: true`; eigener Chunk).
 * Webpack bündelt die JSON-Dateien direkt aus docs/contract/fixtures – keine Kopie, die veralten kann.
 */
import options from '../../../../../../docs/contract/fixtures/options.json';
import pdfOk from '../../../../../../docs/contract/fixtures/upload/pdf-ok.json';
import zipTakeover from '../../../../../../docs/contract/fixtures/upload/zip-uebernahme-offener-daten.json';

export default {
    options,
    uploads: { pdfOk, zipTakeover },
};
