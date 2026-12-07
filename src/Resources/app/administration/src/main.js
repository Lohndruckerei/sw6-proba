// Admin-Design: generiert aus ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design (dort ändern, nicht hier)
import './ld-admin-design';

// Arbeitsplatz Datenprüfung: Modul ld-proba mit Rechten ld_proba.*, Vollbild-Arbeitsplatz #/proba/<bereich>
import './module/ld-proba';

// Snippets (snippet/de-DE.json, en-GB.json) nicht importieren: Shopware liefert sie beim Start über
// GET /api/_admin/snippets aus (SnippetFinder sucht in src/ jedes Plugins). Ein Import legte die ~125 KB Texte
// zusätzlich in den Einstieg, den jede Admin-Seite lädt – auch außerhalb von Proba (Muster wie Opus 20364bb).
