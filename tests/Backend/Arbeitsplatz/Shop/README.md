# Shop-Tests (Bereich Arbeitsplatz)

Prüft die **Admin-API des Arbeitsplatzes** (`src/Controller/Admin/ProbaWorkspaceController.php`, Vertrag
`docs/contract/admin-api.yaml` 0.1) über HTTP gegen den lokalen Shop – mit echten Benutzern und Rollen.

```bash
python3 -B tests/Backend/Arbeitsplatz/Shop/run.py
```

Abläufe: Zähler, Listen (auch unbekannter Bereich), Akte, Datei inline und als Download, Textbausteine · abhaken mit
veralteter Version (409 mit aktueller Akte in `meta.artwork`, W5), Rückfrage, fortsetzen, Notiz, Fehlermeldung mit
und ohne Version · Mitarbeiter-Upload (anmelden, Teilstück, abschließen als neue Version) · Rechte: Bearbeiter
(`ld_proba.viewer` + `ld_proba.editor`), Leser (nur `ld_proba.viewer`: keine erlaubten Aktionen, 403 bei Aktionen),
Benutzer ohne Proba-Rechte (403) · Gültigkeit des Links (0.2: null = Einstellung, bis 365) · Korrekturabzug senden
und Erinnerungen neu starten (0.4) · freigeben (offene Fehler: 409 CHECKLIST_OPEN), übergeben und erneut senden
(0.2, nur mit `ld_proba.release`; Ergebnis je nach Ziel laut `destination` der Akte). Antworten werden gegen die Vertrags-Schemas geprüft (wenn `jsonschema` installiert ist).

## Voraussetzungen
Wie bei den Shop-Tests der Prüfung (`tests/Backend/Pruefung/Shop/README.md`): Hauptordner `sw6-proba` auf dem zu
testenden Stand, `cache:clear` gelaufen, Mensura mit Musterprodukten, Admin `admin`/`shopware`. Die Hilfen
(`lib.py`, `kernel.php`) kommen von dort.

Der Test legt drei Benutzer „Proba Arbeitsplatztest …“ mit zufälligem Passwort und eigene Rollen an und löscht sie am
Ende wieder, ebenso Testbestellung, Gastkunde und Mitarbeiter-Uploads.
