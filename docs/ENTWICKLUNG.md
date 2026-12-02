# Entwicklung Proba

Proba ist **ein Plugin und ein Repository** mit drei Arbeitsbereichen. Jeder Bereich wird in einer eigenen
Claude-Sitzung und einem eigenen Worktree entwickelt. Dazu kommt die Hauptsitzung „Proba“, die koordiniert.

| Bereich (Sitzung) | Ordner | Inhalt |
|---|---|---|
| **Prüfung** (Sitzung „Proba Kern“) | `src/Core/`, `src/Migration/`, `src/Service/`, `src/Message/`, `src/Command/`, `src/Subscriber/`, `src/Controller/Store/`, `src/Resources/config/services/pruefung.xml`, `tests/Backend/Pruefung/` | **Datenmodell** (alle `ld_proba_*`-Entities, Status, Versionen), Datei-Ablage, Upload-Service, Store-API, **automatische Prüfung** (`PreflightEngineInterface`, Ghostscript/qpdf/pdfcpu, asynchron über die Message Queue), Prüfbericht und Vorschaubilder, Prüfprofile, Events `proba.artwork.*`, **Druckdatenpaket und Übergabe an Lieferanten** (über LieferLotse) |
| **Arbeitsplatz** („Proba Arbeitsplatz“) | `src/Resources/app/administration/` (ohne `ld-admin-design/`), `src/Resources/public/administration/`, `src/Controller/Admin/`, `src/Resources/config/services/arbeitsplatz.xml`, `tests/Backend/Arbeitsplatz/` | **Eigene Arbeitsoberfläche** (Vollbild wie Ordo) für die Datenprüfung: Eingang, Warteschlange, Vorschau, Prüfbericht, Konfiguration, Entscheidungen (Freigeben, Fehlermeldung, Korrekturabzug, an Opus bzw. Lieferant übergeben), Upload durch Mitarbeiter, Textbausteine, Admin-API, ACL `ld_proba.*` |
| **Frontend** („Proba Frontend“) | `src/Resources/app/storefront/`, `src/Resources/views/storefront/`, `src/Resources/snippet/storefront.*`, `tests/Frontend/` | Upload je Position im Checkout und Kundenkonto, Freigabe-/Ablehnungsseite des Korrekturabzugs, Fehlermeldung mit erneutem Upload |
| **Vertrag** | `docs/contract/` | Store-API (Prüfung → Frontend) und Admin-API (Prüfung → Arbeitsplatz): Routen, Schemas, Beispielfälle |
| gemeinsam (Hauptsitzung) | `docs/`, `README.md`, `CLAUDE.md`, `composer.json`, `.github/`, `src/LdProba.php`, `src/Resources/config/services.xml`, `config.xml` | Doku, Version, Prüfungen, Plugin-Klasse. Version und CLAUDE.md nur in der Hauptsitzung ändern |

Regeln für die Zusammenarbeit:
- Jeder Bereich ändert nur seine eigenen Ordner. Braucht ein Bereich etwas aus einem anderen, wird es zuerst im
  **Vertrag** beschrieben (Branch `contract/<thema>`). Erst danach wird es umgesetzt.
- **Das Datenmodell gehört der Sitzung Prüfung.** Sie liefert es als Erstes nach `main` (Entities, Migration,
  Status, `ArtworkStatusProvider`). Bis dahin arbeiten Arbeitsplatz und Frontend gegen den Vertrag und die
  Beispielfälle in `docs/contract/fixtures/`.
- Migrationen: Prüfung ab `1795500000`, Arbeitsplatz ab `1795550000`. So kommen sich die Zeitstempel nicht in die Quere.
- Services registriert jeder Bereich in seiner eigenen Datei unter `src/Resources/config/services/`. Die
  Hauptsitzung bindet diese Dateien einmalig in `services.xml` ein.
- Proba hat eine **eigene Arbeitsoberfläche wie Ordo**: Vollbild-Arbeitsplatz `#/proba/<bereich>` ohne Shopware-Menü
  (KONZEPT 3.6). Ordo verlinkt nur dorthin. Proba bleibt allein lauffähig.

## Branches
- `main` ist immer lauffähig und im Shop getestet.
- `contract/<thema>`: Vertragsänderung, geht zuerst nach `main`.
- Arbeits-Branches `pruefung/<thema>`, `arbeitsplatz/<thema>` bzw. `frontend/<thema>`, regelmäßig `main` holen.
- Schnittstellen zu anderen Plugins zuerst in docs/INTEGRATION.md beschreiben (und im anderen Plugin
  abstimmen), dann umsetzen. Nur erweitern, nie brechen.
- Zusammenführen nur bei grüner Prüfung (.github/workflows/ci.yml); kein Force-Push.

## Sitzungen und Worktrees
Der Container lädt das Plugin aus dem Hauptordner `sw6-proba` (Hauptsitzung, Branch `main`). Die drei Bereiche
arbeiten jeweils in einem eigenen Worktree unter `.claude/worktrees/` (nicht versioniert):

| Sitzung | Ordner | Start-Branch |
|---|---|---|
| Proba-Entwicklung (Hauptsitzung) | `sw6-proba` | `main` |
| Proba Kern (Bereich Prüfung) | `sw6-proba/.claude/worktrees/pruefung` | `pruefung/datenmodell` |
| Proba Arbeitsplatz | `sw6-proba/.claude/worktrees/arbeitsplatz` | `arbeitsplatz/warteschlange` |
| Proba Frontend | `sw6-proba/.claude/worktrees/frontend` | `frontend/upload` |

Testen im Shop: Den Hauptordner vergibt die Hauptsitzung, immer nur an eine Sitzung für genau ihren aktuellen
Schritt (Meldung „Hauptordner frei“). Branch dann mit `git checkout --detach <commit>` auschecken, danach zurück auf
`main` mit `chown`, `cache:clear` und leerem `git status`. Befehle im Container immer über `docker/sw` (Sperre, ../CLAUDE.md). Alternativ zuerst nach `main` zusammenführen (grüne Prüfung) und dort testen.

Startauftrag für jede Sitzung, `<Bereich>` ersetzen:
> Du bist die Sitzung „Proba <Bereich>“. Lies CLAUDE.md, docs/ENTWICKLUNG.md (dein Bereich und die Regeln),
> docs/KONZEPT.md und docs/contract/. Arbeite nur in deinen Ordnern und auf deinem Branch. Verschaffe dir einen
> Überblick und schlage mir den ersten kleinen Schritt vor, bevor du loslegst.

## Prüfen
- Lokal im Container: `docker exec -w /var/www/html/custom/plugins/LdProba shopware bash .github/scripts/check-all.sh`
- Prüft PHP-Syntax und Vollständigkeit der Snippets (de-DE/en-GB). Tests kommen nach `tests/`.

## Installieren und bauen
```bash
~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "bin/console plugin:refresh && bin/console plugin:install --activate LdProba"
~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh && bin/console assets:install && bin/console cache:clear"
```
Die gebauten Dateien unter `src/Resources/public` werden mit eingecheckt.

## Admin-Design
```bash
cd ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design && ./sync.sh proba
```
