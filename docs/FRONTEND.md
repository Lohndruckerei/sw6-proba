# Proba – Frontend (Storefront)

Arbeitsplan der Sitzung „Proba Frontend“. Grundlage: [KONZEPT.md](KONZEPT.md) Abschnitt 2 (Nummern U, S, M, V, K),
Vertrag in [contract/](contract/). Solange das Backend fehlt, arbeitet das Frontend gegen die Beispielfälle
in `contract/fixtures/` (Fake-Antworten im JS, abschaltbar).

## Grundsätze
- Ein JS-Plugin `LdProbaUpload` (Storefront-Plugin-System), das an jeder Stelle gleich arbeitet: Konfigurator,
  Warenkorb, Bestellbestätigung, später Kundenkonto und Link-Seite. Die Stelle bestimmt nur das Ziel (`target`).
- Wortwahl für Kunden: „Druckdaten“, „hochladen“, „Schneidlinie“, kein Fachjargon ohne Erklärung. Texte de-DE und en-GB.
- Barrierefrei: per Tastatur bedienbar, Status nie nur als Farbe (Symbol + Text), Fortschritt mit `aria-live`.
- Optik aus LdTheme (Storefront-Theme); keine eigenen Farben außerhalb der Theme-Variablen.
- Upload-Box (Shop-CI, abgestimmt mit Theme 04.12.): Überschrift `$sw-font-family-headline`, Rahmen `$sw-border-color`,
  Text `$sw-text-color`, gestrichelte Ablage mit leichtem Hover und Fokusring in `$sw-color-brand-primary`,
  Radius `var(--bs-border-radius)`; „Datei auswählen“ `btn btn-primary`, Zeilenaktionen `btn btn-outline-secondary`.
  Proba ändert keine Theme-Klassen; in der breiten Kaufbox (`ld-pd-buy-wide`, Design V3) nutzt der Hinweis die volle Breite.

## Stand (2026-11-30, Version 0.2.0)
Erledigt und im Shop getestet: F1–F8, die Link-Seite „Neue Daten hochladen“ (K1) und die Freigabeseite des
Korrekturabzugs (K2, Store-API 0.5.1, Desktop und Handy-Breite). F5 läuft mit Mensura ab sw6-mensura 15aa2f0
(Block `ld_mensura_configurator_artwork`, Ereignis `ldMensura:configurationChange`).
Offen: Vorbelegung des Namens auf der Freigabeseite (Q26) braucht ein Vertragsfeld (z. B. `customerName` in der
Antwort von `approval`), bis dahin bleibt das Feld leer.

## Stufe 1 – Warenkorb und Checkout
| Schritt | Inhalt | Anforderungen |
|---|---|---|
| F1 | Upload-Baustein: Ziehen & Ablegen oder Datei wählen, mehrere Dateien bis 2 GB, erlaubte Formate aus `/ld-proba/options` (bei „Übernahme offener Daten“ zusätzlich ZIP/INDD …, ohne Schnellprüfung), Teilstück-Upload mit Fortschritt, Abbrechen, Wiederaufnehmen | U1, U2, U3, U7 |
| F2 | Ergebnis der Schnellprüfung je Datei: Ampel je Prüfpunkt mit Text und „Was tun?“, Datei entfernen/ersetzen. Hinweise mit `customerApproval` (RGB, Auflösung < 72 dpi) brauchen ein Häkchen „Ich habe den Hinweis gelesen und möchte so drucken“ | S1–S5, S8, S9 |
| F3 | Lieferweg je Position (Pflichtwahl): „Jetzt hochladen“ / „Später hochladen“ / „Kommt auf anderem Weg“ (Dienst wählen, Hinweis mit `daten@lohndruckerei.eu` und Bestellnummer). Über der Größengrenze wird der andere Weg automatisch vorgeschlagen. Bei „später“/„anderer Weg“ Hinweis „Liefertermin gilt ab Eingang der Druckdaten“ (`deliveryNote`) | U4, U5, U10 |
| F4 | Warenkorb und Bestellbestätigung: Stand je Position aus `/ld-proba/cart/artwork`, Erinnerung bei fehlender Wahl, „Zahlungspflichtig bestellen“ gesperrt, solange `canOrder: false` (fehlender Lieferweg, offene Kundenfreigabe, unbeantwortete Frage; mit Sprung zur Position) | U6, S9, Q1 |
| F4a | Nachbestellung „Dieselben Druckdaten“ aus dem Partnerportal (Vertrag 0.8.4, `reuse.js`): meldet `/ld-proba/cart/artwork` für die Position `state: reuse` mit `reuse`, zeigt der Baustein in Warenkorb und Checkout statt Pflichtfrage und Ablagefläche nur den Hinweis „Druckdaten aus Bestellung {Nr.} werden übernommen ({Datei})“ (`role="status"`); die Bestellsperre lässt die Position frei. Ein „doch neue Daten liefern“ sieht der Vertrag nicht vor. Bei `reuse` null alles wie bisher; war die Position als Nachbestellung mit `ldPartnerportalReorder.artwork = reuse` angelegt (Twig-Option `reorder`), steht der `reminder` des Backends als Erklärung über der Pflichtfrage. Konfigurator und Link-Seite ignorieren `reuse` | Q49 |

## Stufe 2 – Konfigurator, Aufteilung, Kontur
| Schritt | Inhalt | Anforderungen |
|---|---|---|
| F5 | Upload im Mensura-Konfigurator (optionaler Block, Twig-Block von Mensura), Sollwerte aus der Konfiguration, Schnellprüfung erneut bei Änderung (`/ld-proba/quick-check`, entprellt), `uploadIds` mit „In den Warenkorb“ | V1, S2 |
| F6 | Vorschau: PDF über pdf.js, JPG/PNG direkt, sonst Platzhalter mit Maßen. Linien für Endformat, Beschnitt, Sicherheitsabstand; Ereignis `ldProba:preview` für die Teilungsvorschau von Mensura; auf `ldMensura:previewRequest` { productId } sendet der Konfigurator-Baustein den letzten Stand erneut (vorerst Seite 1, später je Motiv) | V2 |
| F7 | Aufteilung mehrseitiger Daten: Vorschlag bestätigen (`even`) oder Stückzahl je Seite eintragen (`manual`), Summe live geprüft. Bei Unstimmigkeit zu Farbigkeit/Seiten (`mode: ask`) die Frage mit Antwortknöpfen stellen | M1–M5 |
| F8 | Schneidlinie: bei `cutContour.status = choose` Auswahl der gefundenen Volltonfarben (mit Farbmuster und Vorschau), bei `missing` Hinweis mit Anleitung | S7, V3 |
| F20 | Konturen zählen (Vertrag 0.8, Mensura I8 b): Ergebnis `contours` aus dem Upload als Ereignis `ldProba:analysis` {productId, lineItemId, uploadId, contours} im Konfigurator und Warenkorb; Antwort auf `ldMensura:analysisRequest` {productId} wie beim previewRequest; Hinweise `hole.*` in der Prüfliste (Texte vom Backend), bei mehreren Motiven darunter „Bohrungen je Motiv“ aus `contours.hole.pages` (abweichende Motive markiert); Warenkorb nimmt `contours` der Position. Modul `analysis.js`, Testbetrieb: Dateiname mit „bohr“ | I8 b |
| F20a | Bohrbild-Soll vor der Bestellung (Vertrag 0.8.3): Konfigurator merkt `detail.holes` aus `ldMensura:configurationChange` und schickt es als `target.holes` an `/ld-proba/quick-check` (erster Upload und Neuprüfung; Änderung nur am Bohrbild prüft ebenfalls neu; ältere Mensura ohne Feld wie bisher). Warenkorb (unabhängig von Mensura): Baustein mit Position prüft eine angehängte Datei beim Laden einmal mit `options.target` nach (ohne Ansage), nach dem Anhängen aus dem Konfigurator ebenso mit der neuen `lineItemId` – so erscheint `hole.count_mismatch` aus `ldMensura.holes`. Testbetrieb: festes Bohrbild (`countSource` fixed/manual) gegen `contours.hole.pages` | I8 b |

## Stufe 7 – Vertrag 0.9 (Dateinamen, Versionen, mehrere Dateien)
| Schritt | Inhalt | Entscheidungen |
|---|---|---|
| F21 | Mehrere Dateien je Position (`parts.js`): bis `options.maxFiles` (fehlt = 1, dann alles wie bisher), Teile a, b … in Listenreihenfolge mit „Datei A · Seiten 1–3“, sortieren (↑/↓) und entfernen, Seiten fortlaufend; mehr als ein Teil nur PDF (`partsPdfOnly`), zu viele → Hinweis `error.tooMany`. `files.size_mismatch` am Teil (lokal wie PartsCheck, Wortlaut aus der Antwort des Backends hat Vorrang). Neuprüfung mit allen `uploadIds`; Seitenfrage und Aufteilung einmal je Position aus den Gesamtseiten (Hauptsitzung 2026-12-07): Aufteilung je `uploadId` + Seite des Teils, Antwort `{ uploadId: Teil a, key, answer }`, Bestätigungen je Datei; die Bestellsperre liest die Gesamtfrage bei `parts` nur an Teil a (`uploads` mit `parts[0].uploadId`); nach Umsortieren oder Entfernen wird die Antwort verworfen, wenn Teil a wechselt. Warenkorb ordnet nach `items[].parts`. Testbetrieb: Dateiname mit „a5“ = anderes Endformat | p25-1 a |
| F22 | attach-Wege mit `uploadIds[]` (Link, Konto „neue Daten“, Freigabe „Ändern“; `fileFields` in link.js), eine Datei weiter mit `uploadId` | p25-1 a |
| F23 | Kundenkonto: Grundnummer `baseNumber`, Teile der aktuellen Datei, Versionsliste neueste zuerst (Kunden-Dateiname, Datum, Herkunft, Stand, Freigabe, Freigabe-PDF); `internalName` nie im Shop | p24-1 b |
| F24 | Konfigurator: `detail.print` aus `ldMensura:configurationChange` als `target.print` (Änderung prüft neu); Seiten/Weiß leitet das Backend ab, die Farbigkeit ist nur Rückfall (`sidesOf` wie PrintSpec) | m25-1 a |

## Kompakte Zeile im Warenkorb (Wunsch Benutzer 25.12.)
Warenkorb und Bestellbestätigung zeigen je Position eine Zeile (`compact.js`): Vorschau, Name, Ergebnis in einem Wort,
„Vorschau“ (Fenster) und „Ersetzen“ (die alte Datei bleibt, bis die neue vollständig da ist). Ohne Datei „Noch keine
Druckdatei“ bzw. auf der Bestätigungsseite der Hinweis mit „Jetzt hochladen“ / „Später schicken“; der Kasten öffnet erst
nach Klick. Offene Punkte stehen aufgeklappt unter der Zeile, alles andere unter „Details“. Der Mini-Warenkorb zeigt nur
„Datei vorhanden“ / „Datei fehlt noch“. Läuft beim „In den Warenkorb“ der Upload noch, merkt sich der Konfigurator die
Position und hängt die Datei nach dem Ende an (vorher ging sie verloren).

## „Konfiguration ändern“ (mit Mensura, 25.12.)
Mensura ersetzt die Position unter derselben ID. `configurationChange`/`previewRequest` tragen dann `editLineItemId`:
Proba zeigt im Kalkulator die Dateien der Position (kein neuer Upload, bei jeder Änderung sofort geprüft mit
`persist: false`, also ohne zu speichern; kein Löschen). Server-Ereignis `ld_mensura.line_item.replaced` (getLineItemId,
getSalesChannelContext) → neue Schnellprüfung; eine Bestätigung gilt nur beim selben Hinweis weiter.
`ldMensura:cartAdded` mit `mode: 'update'`: PATCH nur, wenn eine andere Datei gewählt wurde (`detail.waitUntil`).

## Später
- Partnerportal: Status „Warten auf Druckdaten“ mit Upload, Kundenfreigabe von Hinweisen und Korrekturabzügen (Übernahme offener Daten) – mit dem Partnerportal abstimmen
- Kundenkonto: Druckdaten je Bestellung, neue Daten senden, Datentausch anfragen (U8, U9) – Stufe 6, **Vertrag Store-API 0.7 freigegeben** (2026-12-01, Q35–Q40), Umsetzung offen
- Kontur als Linie in der Vorschau (V4) – nach der Tiefenprüfung (Stufe 4)

## Prüfen
- Jeder Schritt im Shop getestet (Desktop und Handy-Breite), Beispielfälle aus `contract/fixtures/` einzeln durchspielen.
- `tests/Frontend/`: Unit-Tests mit `node --test tests/Frontend/` im Container (Aufteilung, Größengrenze,
  Teilstück-Logik, Link- und Freigabeseite, Snippets).

## Konfiguration aus dem Kalkulator (N27)

`main.js` merkt sich die letzte Meldung `ldMensura:configurationChange` je Produkt, der nachgeladene Upload-Baustein holt
sie beim Start nach. Ändert sich die Konfiguration während eines Uploads, wird danach einmal nachgeprüft. Ohne bekannte
Konfiguration zeigt die Datei „Format noch nicht geprüft“ statt „Alles in Ordnung“. Im Warenkorb prüft der Baustein jede
Datei gegen die Position nach.
