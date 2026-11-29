# Vertrag Backend ↔ Frontend (Proba)

Das Backend (Sitzung „Proba Prüfung“) und das Frontend (Sitzung „Proba Frontend“, später auch das Partnerportal)
reden **nur** über die hier beschriebene Store-API und das Payload `ldProba` miteinander. Solange beide Seiten diesen
Vertrag erfüllen, können sie unabhängig entwickelt werden. Vertragsänderungen gehen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann wird umgesetzt. Nur erweitern, nie brechen.

Stand: 2026-11-29 · **Entwurf 0.2** für Stufe 1–2 (mit den Entscheidungen Q1–Q15) (Upload, Schnellprüfung, Lieferweg, Aufteilung, Konturfarbe).
Routen nach der Bestellung (Kundenkonto, Link aus Mail, Freigabe, Datentausch) kommen mit Stufe 5/6.

| Datei | Inhalt |
|---|---|
| `store-api.yaml` | OpenAPI-Beschreibung der Routen |
| `schema/options.schema.json` | Einstellungen: Formate, Größen, andere Lieferwege, Konturnamen |
| `schema/upload.schema.json` | Upload mit Schnellprüfung (Seiten, Boxen, Farbraum, Volltonfarben, Kontur, Vorschau, Aufteilungsvorschlag) |
| `schema/quick-check.schema.json` | Schnellprüfung mehrerer Uploads gegen neue Sollwerte (Konfigurator) |
| `schema/line-item-artwork.schema.json` | Payload `ldProba` einer Position (Lieferweg, Uploads, externer Weg, Aufteilung, Konturfarbe) |
| `schema/cart-artwork.schema.json` | Stand aller Warenkorbpositionen, `canOrder` |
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
| `fixtures/cart/hinweis-freigabe-offen-und-spaeter.json` | Hinweis zur Auflösung noch nicht bestätigt (`canOrder: false`), zweite Position „später“ mit Liefertermin-Hinweis |
