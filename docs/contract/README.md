# Vertrag Prüfung ↔ Frontend und Arbeitsplatz (Proba)

Das Backend (Sitzung „Proba Prüfung“) und das Frontend (Sitzung „Proba Frontend“, später auch das Partnerportal)
reden **nur** über die hier beschriebene Store-API und das Payload `ldProba` miteinander. Solange beide Seiten diesen
Vertrag erfüllen, können sie unabhängig entwickelt werden. Vertragsänderungen gehen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann wird umgesetzt. Nur erweitern, nie brechen.

Stand: 2026-11-30 · Store-API **0.4**: 0.2 für Stufe 1–2 und 0.3 (Link „Neue Daten hochladen“, eine Datei je Position,
ZIP in `formats`) sind umgesetzt; 0.4 ergänzt `distribution`/`answers` beim `attach` und den Sicherheitsabstand `safetyMm`. · Admin-API **0.1 (Entwurf)** für
Stufe 3 (Arbeitsplatz: Eingang, Warteschlange, Akte, Checkliste, Fehlermeldung, Datei zuordnen).
Routen für Kundenkonto, Korrekturabzug/Freigabe und Datentausch kommen mit Stufe 5/6.

## Übergabe an Produktion und Lieferanten (Stufe 5)
**Entwurf 0.1** zur Abstimmung: [uebergabe.md](uebergabe.md) – Freigeben, Übergeben, Paket mit Auftragsblatt und
Download-Link, Wege über Opus und LieferLotse, Datenmodell `ld_proba_handover`, Ereignisse, offene Fragen Q19–Q23.

## Admin-API (Prüfung ↔ Arbeitsplatz)
Die Prüfung liefert Dienste (Statuswechsel mit Protokoll, Versionen, Checkliste, Nachrichten, signierte Links,
Ereignisse), der Arbeitsplatz stellt die Routen unter `/api/_action/ld-proba/…` bereit, prüft die Rechte `ld_proba.*`
und baut die Oberfläche. Jede Aktion schickt `versionId` mit; veraltete Versionen beantwortet der Server mit 409
und der aktuellen Akte (W5).

| Datei | Inhalt |
|---|---|
| `admin-api.yaml` | Routen: Zähler, Listen je Bereich, Akte, Datei, Checkliste abhaken, Fehlermeldung, Rückfrage, fortsetzen, Notiz, Datei zuordnen (Upload), Textbausteine |
| `schema/admin-queue.schema.json` | Zähler, Listenanfrage, Listeneintrag |
| `schema/admin-artwork.schema.json` | Akte: Versionen, Checkliste, Kundenfreigaben, Nachrichten, Protokoll, erlaubte Aktionen |
| `schema/admin-action.schema.json` | Bodies der Aktionen |
| `fixtures/admin/` | Zähler, Liste „Prüfung“, Akte vor/nach Mitarbeiter-Korrektur, Fehlermeldung, Textbausteine, Konflikt (veraltete Version) |

| Datei | Inhalt |
|---|---|
| `store-api.yaml` | OpenAPI-Beschreibung der Routen |
| `schema/options.schema.json` | Einstellungen: Formate, Größen, andere Lieferwege, Konturnamen |
| `schema/upload.schema.json` | Upload mit Schnellprüfung (Seiten, Boxen, Farbraum, Volltonfarben, Kontur, Vorschau, Aufteilungsvorschlag) |
| `schema/quick-check.schema.json` | Schnellprüfung mehrerer Uploads gegen neue Sollwerte (Konfigurator) |
| `schema/line-item-artwork.schema.json` | Payload `ldProba` einer Position (Lieferweg, Uploads, externer Weg, Aufteilung, Konturfarbe) |
| `schema/cart-artwork.schema.json` | Stand aller Warenkorbpositionen, `canOrder` |
| `schema/artwork-link.schema.json` | Link „Neue Daten hochladen“ aus der Fehlermeldung (0.3) |
| `fixtures/` | Beispielfälle als **Sollergebnis**. Das Backend muss sie liefern, das Frontend nutzt sie als Testdaten, solange das Backend fehlt |

## Storefront-Routen (Aufruf aus dem Shop)
Wie bei Mensura: Shopware 6.7 gibt den Kontext-Token nicht an HTML/JS heraus. Das Frontend ruft deshalb im Shop
Storefront-Routen mit **denselben Bodies und Antworten** auf (`/ld-proba/…` relativ zur Storefront-URL inkl.
Sprachpräfix, Routennamen `frontend.ld-proba.*`). Die Store-API-Routen (`/store-api/ld-proba/…`) nutzen
Partnerportal und Apps.

## Beispielfälle

| Datei | Fall |
|---|---|
| `fixtures/options.json` | Standard-Einstellungen (2 GB, 5-MiB-Teilstücke, `daten@lohndruckerei.eu`, WeTransfer/Mail/Link/Sonstiges, Formate für offene Daten) |
| `fixtures/upload/pdf-ok.json` | Schild (Platte) im richtigen Format mit 5 mm Beschnitt, CMYK – alles grün |
| `fixtures/upload/pdf-ohne-beschnitt-rgb.json` | Beschnitt fehlt (Fehler), RGB (Hinweis mit Kundenfreigabe) |
| `fixtures/upload/pdf-3-seiten-30-stueck.json` | 3 Seiten, 30 Stück → Vorschlag 3 × 10 zum Bestätigen |
| `fixtures/upload/pdf-freiform-konturfarbe-unklar.json` | Freiformschnitt, zwei Volltonfarben, keine eindeutig → Kunde wählt |
| `fixtures/upload/pdf-freiform-ohne-kontur.json` | Freiformschnitt ohne Volltonfarbe → Fehler mit Anleitung |
| `fixtures/upload/jpg-aufloesung-gering.json` | Banner-Foto mit 30 dpi und RGB: Hinweise mit Kundenfreigabe; 10 mm Beschnitt wird ergänzt |
| `fixtures/upload/pdf-4-4-nur-vorderseite.json` | Flyer 4/4 gewählt, aber nur 1 Seite → Frage an den Kunden (`mode: ask`) |
| `fixtures/upload/zip-uebernahme-offener-daten.json` | „Übernahme offener Daten“: ZIP ohne Vorprüfung |
| `fixtures/upload/eps-ohne-vorschau.json` | EPS: nur Kopfdaten prüfbar, keine Vorschau (`not_checked`) |
| `fixtures/quick-check/format-geaendert.json` | Kunde ändert nach dem Upload das Format im Konfigurator |
| `fixtures/cart/zwei-positionen-eine-offen.json` | Warenkorb: eine Position fertig, eine ohne Lieferweg (`canOrder: false`), Zubehör ohne Druck |
| `fixtures/link/fehlermeldung-offen.json` | Link aus der Fehlermeldung: Beschnitt fehlt, Upload möglich (0.3) |
| `fixtures/cart/hinweis-freigabe-offen-und-spaeter.json` | Hinweis zur Auflösung noch nicht bestätigt (`canOrder: false`), zweite Position „später“ mit Liefertermin-Hinweis |
