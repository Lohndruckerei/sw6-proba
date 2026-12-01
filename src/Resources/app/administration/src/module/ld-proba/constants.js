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

export const WORKSPACE_ROUTE = 'ld.proba.workspace';
export const FILE_ROUTE = 'ld.proba.workspaceFile';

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

/** Sortierung der Liste; Vorgabe urgency */
export const SORTS = ['urgency', 'orderDate', 'waitingSince'];

/** Einträge je Seite */
export const PAGE_LIMIT = 25;

/** Diese Adressparameter gehören zur Liste (Zurück aus der Akte behält sie) */
export const QUERY_KEYS = ['status', 'option', 'urgency', 'term', 'sort', 'page'];
