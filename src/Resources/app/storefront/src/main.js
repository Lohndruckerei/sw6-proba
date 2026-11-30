// Styles: scss/base.scss (kompiliert der Theme-Compiler automatisch)
// Druckdaten-Upload (docs/FRONTEND.md): ein Baustein für Warenkorb, später Konfigurator, Kundenkonto und Link-Seite
window.PluginManager.register(
    'LdProbaUpload',
    () => import('./ld-proba-upload/upload.plugin.js'),
    '[data-ld-proba-upload]',
);

// Bestellsperre und Erinnerung (F4): Warenkorb (Hinweis) und Bestellbestätigung (sperrt „Zahlungspflichtig bestellen“)
window.PluginManager.register(
    'LdProbaOrderGuard',
    () => import('./ld-proba-upload/order-guard.plugin.js'),
    '[data-ld-proba-order-guard]',
);

// Seite „Neue Druckdaten hochladen“ aus dem Link der Fehlermeldung (K1)
window.PluginManager.register(
    'LdProbaArtworkLink',
    () => import('./ld-proba-upload/link.plugin.js'),
    '[data-ld-proba-artwork-link]',
);

// Seite „Druckfreigabe“ aus dem Link der Druckfreigabe-Mail (K2, Vertrag 0.5)
window.PluginManager.register(
    'LdProbaApproval',
    () => import('./ld-proba-upload/approval.plugin.js'),
    '[data-ld-proba-approval]',
);
