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

## Stufe 1 – Warenkorb und Checkout
| Schritt | Inhalt | Anforderungen |
|---|---|---|
| F1 | Upload-Baustein: Ziehen & Ablegen oder Datei wählen, mehrere Dateien, erlaubte Formate aus `/ld-proba/options`, Teilstück-Upload mit Fortschritt, Abbrechen, Wiederaufnehmen | U1, U2, U3, U7 |
| F2 | Ergebnis der Schnellprüfung je Datei: Ampel je Prüfpunkt mit Text und „Was tun?“, Datei entfernen/ersetzen | S1–S5, S8 |
| F3 | Lieferweg je Position: „Jetzt hochladen“ / „Später hochladen“ / „Kommt auf anderem Weg“ (Dienst wählen, Hinweis mit Mailadresse und Bestellnummer). Über der Größengrenze wird der andere Weg automatisch vorgeschlagen | U4, U5 |
| F4 | Warenkorb und Bestellbestätigung: Stand je Position aus `/ld-proba/cart/artwork`, Erinnerung bei fehlender Wahl, „Zahlungspflichtig bestellen“ gesperrt, solange `canOrder: false` (mit Sprung zur Position) | U6, Q1 |

## Stufe 2 – Konfigurator, Aufteilung, Kontur
| Schritt | Inhalt | Anforderungen |
|---|---|---|
| F5 | Upload im Mensura-Konfigurator (optionaler Block, Twig-Block von Mensura), Sollwerte aus der Konfiguration, Schnellprüfung erneut bei Änderung (`/ld-proba/quick-check`, entprellt), `uploadIds` mit „In den Warenkorb“ | V1, S2 |
| F6 | Vorschau: PDF über pdf.js, JPG/PNG direkt, sonst Platzhalter mit Maßen. Linien für Endformat, Beschnitt, Sicherheitsabstand; Ereignis `ldProba:preview` für die Teilungsvorschau von Mensura | V2 |
| F7 | Aufteilung mehrseitiger Daten: Vorschlag bestätigen (`even`) oder Stückzahl je Seite eintragen (`manual`), Summe live geprüft | M1–M4 |
| F8 | Schneidlinie: bei `cutContour.status = choose` Auswahl der gefundenen Volltonfarben (mit Farbmuster und Vorschau), bei `missing` Hinweis mit Anleitung | S7, V3 |

## Später
- Kundenkonto: Druckdaten je Bestellung, neue Daten senden, Datentausch anfragen (U8, U9) – Stufe 6
- Link-Seite aus Fehlermeldung (ohne Login) und Korrekturabzug Freigeben/Ablehnen (K1, K2) – Stufe 5
- Kontur als Linie in der Vorschau (V4) – nach der Tiefenprüfung (Stufe 4)

## Prüfen
- Jeder Schritt im Shop getestet (Desktop und Handy-Breite), Beispielfälle aus `contract/fixtures/` einzeln durchspielen.
- `tests/Frontend/`: Unit-Tests für Aufteilung, Größengrenze, Teilstück-Logik (Jest im Storefront-Build).
