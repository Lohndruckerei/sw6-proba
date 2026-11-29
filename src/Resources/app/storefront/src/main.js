// Styles: scss/base.scss (kompiliert der Theme-Compiler automatisch)
// Druckdaten-Upload (docs/FRONTEND.md): ein Baustein für Warenkorb, später Konfigurator, Kundenkonto und Link-Seite
window.PluginManager.register(
    'LdProbaUpload',
    () => import('./ld-proba-upload/upload.plugin.js'),
    '[data-ld-proba-upload]',
);
