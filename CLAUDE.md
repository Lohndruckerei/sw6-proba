# Projekt: sw6-proba (Shopware 6 Plugin „Proba“ der Lohndruckerei)

Arbeitsname „Proba“ – Druckdaten: Upload je Position, automatische Prüfung, Fehlermeldungen, Korrekturabzug und Kundenfreigabe, Druckdaten-Archiv.
Konzept und offene Entscheidungen: docs/KONZEPT.md · Schnittstellen: docs/INTEGRATION.md ·
Branches und Prüfung: docs/ENTWICKLUNG.md (bei Änderungen mitpflegen).
Prüfregeln: docs/PRUEFREGELN.md · Frontend-Plan: docs/FRONTEND.md · Offene Fragen: docs/KONZEPT.md Abschnitt 7.
Gesamtablauf der Familie Ordo/Proba/Opus: ../sw6-ordo/docs/KONZEPT.md

## Umgebung
- Shopware 6.7 läuft lokal im gemeinsamen Docker-Container "shopware" (Compose, siehe ../CLAUDE.md)
- Dieser Ordner ist im Container eingebunden unter: /var/www/html/custom/plugins/LdProba
- Shopware-Befehle im Container, z. B.:
  ~/projekte/sw6-entwicklung-lohndruckerei/docker/sw bin/console plugin:refresh
  (immer über `docker/sw`, das nimmt die gemeinsame Sperre gegen gleichzeitiges cache:clear/Build, siehe ../CLAUDE.md)
- Administration bauen (nur Plugins, siehe ../CLAUDE.md):
  ~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh"
- Shop: http://ld-dev.lan, Administration: http://ld-dev.lan/admin

## Plugin
- Technischer Name: LdProba
- Namespace: Lohndruckerei\Proba
- Tabellen-/Entity-Präfix: `ld_proba_`, ACL-Schlüssel `ld_proba`, Flow-Ereignisse `proba.*`
- Admin: Modul `ld-proba` (Routen `ld.proba.*`), Komponenten-/CSS-Präfix `lp-`
- Migrationen: Zeitstempel ab 1795500000 (Bereiche der Familie in ../sw6-ordo/docs/INTEGRATION.md)

## Konventionen
- PHP 8.2+, strict_types, Shopware-Coding-Standards; services.xml mit autowire/autoconfigure
- Texte und Snippets auf Deutsch (de-DE) und Englisch (en-GB)
- Keine Fremdplugins als Abhängigkeit; Composer-Bibliotheken sind erlaubt
- Shopware erweitern, nicht ersetzen: Bestell-/Zahlungs-/Lieferstatus, Dokumente, Mail-Templates, Flow Builder,
  Rule Builder und Rollen bleiben Shopware-Standard
- Nichts doppelt bauen, was Mensura, LieferLotse oder Vectura können (Tabelle in docs/INTEGRATION.md);
  nur lose koppeln (IDs ohne Fremdschlüssel, Events), allein lauffähig
- EK/Marge nur mit eigenem Recht, serverseitig geschützt (setzt `ld_mensura.purchase` voraus), nie in die Store-API
- Admin-Design kommt aus ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design – dort ändern, nicht lokal:
  `src/Resources/app/administration/src/ld-admin-design/` ist generiert (`./sync.sh proba`, Präfix `lp-`,
  Store `lpDesign`, Mixin `lp-design`); Regeln in dessen DESIGN.md
- Jedes Feld mit Hilfetext und Praxisbeispiel, Erklärkarte je Seite/Arbeitsplatz, Warnungen beim Speichern
- Jede Status- und Datenänderung an Aufträgen protokollieren (wer/Automatik, wann, Grund)
- Kleine, nachvollziehbare Schritte; nach jedem Schritt im Shop testen; Prüfung: `bash .github/scripts/check-all.sh`

## Git
- Repository: git@github.com:Lohndruckerei/sw6-proba.git (Branch `main`, vom Benutzer anzulegen)
- Zugriff über Deploy-Key `~/.ssh/proba_deploy` (in `core.sshCommand` hinterlegt, ohne Passphrase)
- Nach jedem abgeschlossenen und im Shop getesteten Schritt committen und den aktuellen Branch pushen;
  halbfertige Zwischenstände nicht pushen. Kurz melden, was gepusht wurde (Commit-Hash).
- Nie force-pushen und keine Historie umschreiben, außer der Benutzer verlangt es ausdrücklich.
