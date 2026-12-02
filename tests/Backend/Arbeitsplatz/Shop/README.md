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

## Auf LD-DEV (seit 2026-12-02, docs/ENTWICKLUNG.md „Testumgebung LD-DEV“)
Der Test läuft auf der VM im Hauptordner, nicht im WSL-Worktree; vorher pushen und den Hauptordner von der
Hauptsitzung bekommen. Von der Windows-PowerShell aus, alles in einem ssh-Aufruf (`<commit>` ersetzen):

```powershell
ssh claude_ai@10.167.80.175 'cd ~/projekte/sw6-entwicklung-lohndruckerei/sw6-proba && git fetch -q && git checkout -q --detach <commit> && ../docker/sw bin/console cache:clear >/dev/null && python3 -B tests/Backend/Arbeitsplatz/Shop/run.py 2>&1 | tail -40'
```

Danach zurück: `docker/sw -u root chown -R 1000:1000 custom/plugins/LdProba/src/Resources/public`, `git checkout main`,
`docker/sw bin/console cache:clear`, `git status` leer. Auf der VM gilt weiter `http://localhost` (lib.py);
`demo_order.py` druckt die Akten-Links für den Browser unter Windows mit `http://ld-dev.lan/admin`
(anders über `PROBA_ADMIN_URL`).

Der Test legt drei Benutzer „Proba Arbeitsplatztest …“ mit zufälligem Passwort und eigene Rollen an und löscht sie am
Ende wieder, ebenso Testbestellung, Gastkunde und Mitarbeiter-Uploads.
