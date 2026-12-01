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

/** Zähler neu laden (nur wenn das Fenster sichtbar ist). */
export const COUNTS_REFRESH_MS = 60000;
