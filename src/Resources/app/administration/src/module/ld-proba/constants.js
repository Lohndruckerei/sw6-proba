/** Bereiche des Arbeitsplatzes (KONZEPT 3.6, Admin-API workspace/{area}); Reihenfolge = Reiter. */
export const AREAS = [
    { name: 'eingang', icon: 'regular-inbox' },
    { name: 'pruefung', icon: 'regular-search' },
    { name: 'ausgang', icon: 'regular-upload' },
    { name: 'freigabe', icon: 'regular-file-export' },
    { name: 'archiv', icon: 'regular-archive' },
];

export const AREA_NAMES = AREAS.map((area) => area.name);

/** Vorgabe beim Öffnen ohne Bereich: die Warteschlange der Prüfung. */
export const DEFAULT_AREA = 'pruefung';

/** Archiv: alle Positionen, nur mit Suche (z. B. Quelle einer Nachbestellung) */
export const ARCHIVE_AREA = 'archiv';

export const WORKSPACE_ROUTE = 'ld.proba.workspace';
export const FILE_ROUTE = 'ld.proba.workspaceFile';

/** Ü1: Einsprung aus anderen Arbeitsplätzen (`#/ld-proba/proba?order=…&lineItem=…`, DESIGN 7.15) */
export const JUMP_ROUTE = 'ld.proba.jump';

/** Zähler und Liste neu laden (nur wenn das Fenster sichtbar ist). */
export const COUNTS_REFRESH_MS = 60000;

/** Offene Akte still neu laden (W5: neue Version erkennen) */
export const FILE_REFRESH_MS = 30000;

/** Stände je Bereich (Admin-API workspace/{area}); Archiv: alle */
export const AREA_STATUSES = {
    eingang: ['missing', 'external_pending'],
    pruefung: ['checking', 'manual_review', 'in_work'],
    ausgang: ['customer_action', 'question', 'awaiting_approval'],
    freigabe: ['approved', 'exchange_requested', 'released'],
    archiv: [],
};

/** Mensura-Option „Daten“ (KONZEPT 3.8) */
export const CHECK_OPTIONS = ['none', 'check', 'takeover'];

/** Dringlichkeit (Admin-API 0.5): Kundenservice-Fälle ganz oben */
export const URGENCIES = ['customer_service', 'overdue', 'today'];

/** B4: Standardfilter „Heute fällig“ (Sammelwert) und „Alle“; `due` umfasst Kundenservice, überfällig, heute */
export const URGENCY_DUE = 'due';
export const URGENCY_ALL = 'all';
export const DUE_URGENCIES = ['customer_service', 'overdue', 'today'];

/** Sortierung der Liste; Vorgabe urgency */
export const SORTS = ['urgency', 'orderDate', 'waitingSince'];

/** Einträge je Seite */
export const PAGE_LIMIT = 25;

/** Diese Adressparameter gehören zur Liste (Zurück aus der Akte behält sie) */
export const QUERY_KEYS = ['status', 'option', 'urgency', 'paymentHold', 'term', 'sort', 'page', 'profiles'];

/**
 * Filter „Zahlung“ (Zahlungstor, Q51, Admin-API 0.12 filter.paymentHold): Werte in der Adresse; nur im Eingang und
 * im Archiv wirksam, weil wartende Positionen nur dort stehen.
 */
export const PAYMENT_HOLD_VALUES = ['yes', 'no'];
export const PAYMENT_HOLD_AREAS = ['eingang', 'archiv'];

/** Seite „Textbausteine“ (B8) */
export const MESSAGE_BLOCK_ROUTE = 'ld.proba.messageBlocks';

/** Seite „Prüfprofile“ (B9a) */
export const CHECK_PROFILE_ROUTE = 'ld.proba.checkProfiles';

/**
 * Regel-Schlüssel der Prüfung (docs/PRUEFREGELN.md), zur Auswahl am Textbaustein: Ein Baustein mit Regel wird im
 * Dialog „Fehlermeldung senden“ vorausgewählt, wenn diese Regel in der Checkliste offen als Fehler steht.
 */
export const RULE_KEYS = [
    'bleed.present', 'color.profile', 'color.space', 'color.total_ink', 'cut.contour', 'file.readable', 'file.size',
    'file.type', 'fonts.embedded', 'format.ratio', 'format.size', 'geometry.angle', 'geometry.max_size',
    'geometry.web_width', 'image.resolution', 'lines.min_width', 'pages.count', 'pages.sides', 'review.required',
    'safety.margin', 'spot.colors', 'spot.unexpected', 'spot.white',
    // Admin-API 0.13 (mehrere Dateien je Position, Weiß)
    'files.merge', 'files.parts_pdf_only', 'files.size_mismatch', 'white.missing',
];

/** Schlüssel eines Textbausteins: klein, ohne Leerzeichen, z. B. bleed.missing (eindeutig, max. 64 Zeichen) */
export const BLOCK_KEY_PATTERN = /^[a-z0-9][a-z0-9._-]{0,63}$/;
