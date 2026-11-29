# Proba – Prüfregeln

Katalog aller Prüfungen. Jede Regel hat einen festen Schlüssel (`format.size`, …). Unter diesem Schlüssel stehen
das Ergebnis in Schnellprüfung, Prüfbericht und Checkliste, die Einstellung im Prüfprofil und der Text für den Kunden.
Der Katalog wächst. Neue Regeln kommen hinzu, bestehende Schlüssel werden nie umbenannt.

## 1. Grundsätze
- **Ergebnis je Regel:** `ok`, `warning` (geht, aber Hinweis), `error` (so nicht druckbar), `not_checked`
  (Werkzeug kann es nicht prüfen → Mitarbeiter), `skipped` (im Prüfprofil aus).
- **Prüfprofil** (`ld_proba_check_profile`) je Kalkulation, Material oder Prüfoption: Regel an/aus, Grenzwerte,
  Schwere (`warning` oder `error`). Ein Standardprofil gilt, wenn nichts zugeordnet ist.
- **Sollwerte** kommen aus der Konfiguration der Position (Mensura-Schnappschuss): Endformat, Schnittart, Motive,
  Stückzahl, Teilung, Material. Ohne Mensura nur die Regeln, die keine Sollwerte brauchen.
- **Kundentexte** sind kurz, freundlich und sagen, was zu tun ist („Bitte legen Sie 2 mm Beschnitt an jeder Seite an.“).
  Technische Werte stehen daneben für den Mitarbeiter.

## 2. Schnellprüfung (sofort nach dem Upload)

Reines PHP, nur Kopfdaten. Sind die freien Werkzeuge installiert, werden sie genutzt, sonst der PHP-Weg.

| Schlüssel | Prüft | Standard | Werkzeug ohne/mit Server-Tools |
|---|---|---|---|
| `file.type` | Dateityp am Inhalt (PDF, JPG, TIFF, PNG, EPS, PSD, AI) | error, wenn unbekannt | PHP |
| `file.readable` | beschädigt, passwortgeschützt, leer | error | PHP / qpdf |
| `file.size` | Dateigröße unter der Grenze (Q4, Vorschlag 500 MB) | error → Hinweis anderer Weg | PHP |
| `format.size` | Endformat (Breite × Höhe, auch gedreht) aus TrimBox bzw. Dokument minus Beschnitt | Toleranz ±1 mm → sonst error | PHP |
| `format.ratio` | Seitenverhältnis passt (für skalierbare Daten, z. B. Plakat 1:10 angelegt) | warning „wird skaliert“ | PHP |
| `bleed.present` | Beschnitt je Seite ≥ Soll (Standard 2 mm, je Kalkulation) | error | PHP |
| `color.space` | CMYK / RGB / Graustufen / gemischt | RGB = warning (Q9) | PHP (Kopf), Ghostscript genauer |
| `image.resolution` | effektive Auflösung im Endformat | < 150 dpi warning, < 72 dpi error (je Material) | PHP |
| `pages.count` | Seitenzahl gegen Motive/Stückzahl, Vorschlag für die Aufteilung | warning, wenn Aufteilung nötig | PHP |
| `spot.colors` | Liste der Volltonfarben (Name, Seiten) | Info | PHP (`/Separation`, `/DeviceN`) |
| `cut.contour` | bei Freiformschnitt: Konturfarbe vorhanden und erkannt | fehlt = error, unklar = Kunde wählt | PHP |

**Konturfarbe erkennen** (`cut.contour`): Volltonfarben-Namen ohne Groß-/Kleinschreibung und Leerzeichen
vergleichen mit der Liste `cutcontour, cutcontur, contour, kontur, konturschnitt, schnitt, schneidlinie, stanze,
stanzkontur, cut, thru-cut, cutline, plotter, perfcut, kisscut`. Die Liste ist im Prüfprofil erweiterbar.
- genau ein Treffer → übernommen (`ok`)
- mehrere Treffer oder nur fremde Volltonfarben → Kunde wählt (`warning`, Auswahl im Frontend)
- keine Volltonfarbe → `error`: „Für den Konturschnitt brauchen wir eine Schneidlinie als Volltonfarbe …“

## 3. Tiefenprüfung (nach der Bestellung, je Prüfoption)

Asynchron mit freien Werkzeugen. Welche Regel mit welchem Werkzeug geht, wird mit der Umsetzung (Stufe 4)
bestätigt. Was nicht geht, bleibt `not_checked` und landet in der Checkliste des Mitarbeiters.

| Schlüssel | Prüft | Basis | Profi | Werkzeug (Annahme) |
|---|---|---|---|---|
| alle Regeln aus 2 | (mit genaueren Werten) | ✔ | ✔ | Ghostscript, qpdf |
| `color.profile` | eingebettetes Ausgabe-/Farbprofil (OutputIntent, ICC) | – | ✔ | qpdf / pdfcpu |
| `color.total_ink` | Gesamtfarbauftrag (z. B. max. 300 %) | – | ✔ | Ghostscript (`inkcov`/`tiffsep`) |
| `spot.unexpected` | Volltonfarben, die nicht gedruckt werden sollen (außer Kontur/Weiß/Lack) | ✔ | ✔ | PHP / qpdf |
| `spot.white` | Weiß als Volltonfarbe bei Weißdruck vorhanden | ✔ | ✔ | PHP |
| `cut.contour.overprint` | Kontur auf Überdrucken gestellt | – | ✔ | qpdf (Inhaltsstrom) |
| `cut.contour.closed` | Kontur geschlossen, keine Doppellinien | – | ✔ | Ghostscript-Auszug + Bildanalyse (Machbarkeit offen) |
| `fonts.embedded` | alle Schriften eingebettet oder in Pfade umgewandelt | ✔ | ✔ | pdffonts / qpdf |
| `lines.min_width` | Mindest-Strichstärke (z. B. 0,25 pt) | – | ✔ | Inhaltsstrom-Analyse (aufwendig) |
| `geometry.web_width` | Mindest-Stegbreite zwischen Konturen | – | ✔ | Bildanalyse (Machbarkeit offen) |
| `geometry.angle` | spitze Winkel in der Kontur unter Grenzwert | – | ✔ | Pfadanalyse (Machbarkeit offen) |
| `geometry.max_size` | Übermaß gegen max. Druckmaß / Teilung (Mensura F16) | ✔ | ✔ | PHP |
| `transparency` | Transparenzen, Überdrucken (nur Hinweis) | – | ✔ | qpdf |
| `safety.margin` | Text/Logos im Sicherheitsabstand zum Schnitt | – | ✔ | Ghostscript-Rendering + Bildanalyse |

Basis/Profi entspricht dem Vorschlag zu Frage Q5. Die echten Prüfoptionen werden in Mensura als Optionsgruppe
angelegt, Proba ordnet ihnen je ein Prüfprofil zu.

## 4. Checkliste im Arbeitsplatz
- Je Version alle Regeln des Profils mit Ergebnis, Wert, Herkunft (Schnellprüfung, Tiefenprüfung, Mitarbeiter)
  und Zeitpunkt.
- Positive Ergebnisse der Schnellprüfung sind schon abgehakt. Der Mitarbeiter sieht nur die offenen Punkte zuerst.
- Manuelle Punkte (z. B. „Motiv entspricht Bestellung“, „Rechtschreibung grob geprüft“) kommen aus dem Profil und
  werden immer vom Mitarbeiter abgehakt.
- Korrektur in PitStop Pro: neue Version „Mitarbeiter-Korrektur“, Checkliste wird für die neue Version neu
  berechnet, erledigte manuelle Punkte werden übernommen, wenn der Mitarbeiter es bestätigt.

## 5. Noch zu ermitteln
- Welche Regeln die PitStop-Profile der Lohndruckerei heute prüfen → als Vorlage übernehmen (Q12).
- Grenzwerte je Material (Auflösung, Strichstärke, Stegbreite, Winkel) von Produktion und Lieferanten erfragen.
- Machbarkeit Kontur-, Steg- und Winkelprüfung mit freien Werkzeugen (Prototyp in Stufe 4 bzw. 7).
