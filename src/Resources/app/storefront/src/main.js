// Styles: scss/base.scss (kompiliert der Theme-Compiler automatisch)
import { rememberConfigurations } from './ld-proba-upload/configuration-memory.js';

// Vor allen nachgeladenen Bausteinen: die Konfiguration aus Mensura merken (N27)
rememberConfigurations(document);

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

// Kundenkonto (Vertrag 0.7): Druckdaten je Bestellposition und Hinweis in der Bestellübersicht
window.PluginManager.register(
    'LdProbaAccountLine',
    () => import('./ld-proba-upload/account.plugin.js'),
    '[data-ld-proba-account-line]',
);
window.PluginManager.register(
    'LdProbaAccountBadge',
    () => import('./ld-proba-upload/account-badge.plugin.js'),
    '[data-ld-proba-account-badge]',
);

// Seite „Druckfreigabe“ aus dem Link der Druckfreigabe-Mail (K2, Vertrag 0.5), auch im Kundenkonto
window.PluginManager.register(
    'LdProbaApproval',
    () => import('./ld-proba-upload/approval.plugin.js'),
    '[data-ld-proba-approval]',
);

// Mini-Warenkorb: hängt die Datei erst nach dem Öffnen an der Position, stimmt der Text sofort
document.addEventListener('ldProba:artworkChanged', (e) => {
    const { lineItemId, item } = e.detail || {};
    if (!lineItemId || !item?.artwork?.uploadIds?.length) return;
    document.querySelectorAll(`[data-lp-mini="${lineItemId}"]`).forEach((el) => {
        el.textContent = el.getAttribute('data-lp-mini-ok');
    });
});
