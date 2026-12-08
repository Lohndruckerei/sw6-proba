# Proba – Prüfregeln

Katalog aller Prüfungen. Jede Regel hat einen festen Schlüssel (`format.size`, …). Unter diesem Schlüssel stehen
das Ergebnis in Schnellprüfung, Prüfbericht und Checkliste, die Einstellung im Prüfprofil und der Text für den Kunden.
Der Katalog wächst. Neue Regeln kommen hinzu, bestehende Schlüssel werden nie umbenannt.

## 1. Grundsätze
- **Ergebnis je Regel:** `ok`, `warning` (geht, aber Hinweis), `error` (so nicht druckbar), `not_checked`
  (Werkzeug kann es nicht prüfen → Mitarbeiter), `skipped` (im Prüfprofil aus).
- **Kundenfreigabe:** Ein `warning` kann `customerApproval: true` tragen (Standard bei `color.space` = RGB und bei
  `image.resolution` unter 72 dpi). Der Kunde muss den Hinweis ausdrücklich bestätigen (KONZEPT S9), sonst kein
  Bestellen bzw. keine Freigabe.
- **Prüfprofil** (`ld_proba_check_profile`) je Kalkulation, Material oder Daten-Option (`none`, `check`, `takeover`, KONZEPT 3.8). Hier stehen **alle Druckdaten-Vorgaben** an einer Stelle: Beschnitt (mm), „immer manuell prüfen“, Mindestauflösung, Konturnamen …. Zuordnung über die IDs von Kalkulation und Material aus der Mensura-Konfiguration (ohne Fremdschlüssel). Das spezifischere Profil gewinnt (Kalkulation + Material vor Material vor Standard): Regel an/aus, Grenzwerte,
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
| `file.size` | Dateigröße unter der Grenze (2 GB, einstellbar) | error → Hinweis anderer Weg | PHP |
| `format.size` | Endformat (Breite × Höhe, auch gedreht) aus TrimBox bzw. Dokument minus Beschnitt | Toleranz ±1 mm → sonst error | PHP |
| `format.ratio` | Seitenverhältnis passt (für skalierbare Daten, z. B. Plakat 1:10 angelegt) | warning „wird skaliert“ | PHP |
| `bleed.present` | Beschnitt je Seite ≥ Soll **je Material**: Platten 5 mm, Folien 2 mm, Banner/Planen 10 mm, Etiketten auf Rolle 3 mm (gepflegt im **Proba-Prüfprofil** je Material, ohne Angabe 2 mm) | error | PHP |
| `color.space` | CMYK / RGB / Graustufen / gemischt | RGB = warning **mit Kundenfreigabe** | PHP (Kopf), Ghostscript genauer |
| `image.resolution` | effektive Auflösung im Endformat | < 150 dpi warning; < 72 dpi bei richtigem Format warning **mit Kundenfreigabe**; Grenzen je Material | PHP |
| `pages.count` | Seiten gegen Motive × Seiten je Motiv (aus **Farbigkeit**: 4/0 = 1, 4/4 = 2) und Stück je Motiv; Vorschlag für die Aufteilung | warning bzw. Frage bei Unstimmigkeit | PHP |
| `pages.sides` | doppelseitig gewählt, aber Seitenzahl ungerade bzw. passt nicht (z. B. 4/4, 1 Seite geliefert) | warning mit Frage: Rückseite leer lassen / gleiche Rückseite für alle / Datei ergänzen. Bei mehreren Teilen zählen die Gesamtseiten aller Teile (p25-1 a; Vorder- und Rückseite als zwei Teile = keine Frage); die Frage steht an Teil a, die Antwort zählt nur dort (`uploadIds[0]`, an einem anderen Teil 422 bzw. nicht angerechnet); gesperrt wird nur bei offener Gesamtfrage. Auch die Ergebnisse `pages.*` gelten bei Teilen über die Gesamtseiten und stehen nur an Teil a (Warenkorb und Version) | PHP |
| `review.required` | Produkt verlangt immer manuelle Sichtung (z. B. Roll-up; Kennzeichen „immer manuell prüfen“ im **Proba-Prüfprofil**) | Info → Arbeitsplatz | – |
| `spot.colors` | Liste der Volltonfarben (Name, Seiten) | Info | PHP (`/Separation`, `/DeviceN`) |
| `cut.contour` | bei Freiformschnitt: Konturfarbe vorhanden und erkannt | fehlt = error, unklar = Kunde wählt | PHP |
| `hole.contour` | Bohrkontur (ab Vertrag 0.8, Mensura I8 b, nur Platten): Volltonfarbe „Bohrung“ gefunden, geschlossene Konturen je Stück gezählt (`contours.hole`). Die Zahl aus der Datei gilt (i8-5 a) | ok mit Anzahl; fehlt bei „frei nach Bohrkontur“ = error (Datei oder Anzahl nötig) | PHP (Inhaltsstrom) |
| `hole.open` | Linienstücke der Bohrfarbe, die sich nicht schließen (Toleranz 0,1 mm) | warning, count = null | PHP |
| `hole.filled` | Bohrfarbe als Fläche statt Linie | warning | PHP |
| `hole.not_round` | Bohrkontur nicht rund (Breite/Höhe > 0,2 mm verschieden) | warning | PHP |
| `hole.min_diameter` | Bohrung kleiner als der Mindestdurchmesser (4 mm, im Prüfprofil; Benutzer i8-1) | error | PHP |
| `hole.diameter_mismatch` | Durchmesser weicht vom gewählten bzw. angegebenen freien Durchmesser ab (± 0,5 mm, Benutzer i8-8) | warning | PHP |
| `hole.count_mismatch` | Anzahl aus der Datei ≠ `holes.count` der Konfiguration (z. B. „4 Ecken“, Datei hat 6); ab 0.8.2 je Motiv geprüft (ein Motiv weicht ab → Hinweis) | warning; nach der Bestellung geht die Position mit diesem Hinweis an die Freigabe (Korrekturabzug, i8-5 a) | PHP |
| `hole.count_differs` | Motive mit unterschiedlicher Bohrungszahl | Info (ab 0.8.2, Benutzer i8-10 a): je Motiv gezählt, Preis = Σ je Motiv × Stück; `count` = höchste Zahl nur zur Anzeige | PHP |
| `hole.cyan_unnamed` | Linien in 100 % Cyan ohne Bohr-Namen: Ersatz mit Hinweis (Benutzer i8-7), zählt nicht automatisch | Info | PHP |
| `cut.count` | Anzahl der Schneidkonturen (`contours.cut`): Hinweis für die Produktion, später auch für den Preis je Kontur (Benutzer i8-9 „A und B“) | Info | PHP |
| `files.size_mismatch` | Mehrere Dateien einer Position (Teile a, b …, ab 0.9) mit unterschiedlichem Endformat (TrimBox, Toleranz wie `size.mismatch`) | error (p25-1 a: alle Teile gleiches Format) | PHP |
| `files.parts_pdf_only` | Mehr als eine Datei, aber nicht alle PDF | error, 422 `PROBA__PARTS_PDF_ONLY` beim Anhängen | PHP |
| `white.missing` | Weiß partiell bestellt (`ldMensura.print.white = partial`, ab 0.9), aber keine Volltonfarbe „Weiss“/„White“ (Namensliste im Prüfprofil) im Datenstand | error vor der Bestellung als Hinweis, nach der Bestellung an die Prüfung | PHP |

**Konturfarbe erkennen** (`cut.contour`): Volltonfarben-Namen ohne Groß-/Kleinschreibung und Leerzeichen
vergleichen mit der Liste `cutcontour, cutcontur, contour, kontur, konturschnitt, schnitt, schneidlinie, stanze,
stanzkontur, cut, thru-cut, cutline, plotter, perfcut, kisscut`. Die Liste ist im Prüfprofil erweiterbar.
- genau ein Treffer → übernommen (`ok`)
- mehrere Treffer oder nur fremde Volltonfarben → Kunde wählt (`warning`, Auswahl im Frontend)
- keine Volltonfarbe → `error`: „Für den Konturschnitt brauchen wir eine Schneidlinie als Volltonfarbe …“

**Konturen zählen** (`contours`, ab Vertrag 0.8, Mensura I8 b): nur PDF. Proba liest die Inhaltsströme (auch
Form-XObjects, mit q/Q/cm), verfolgt die Strichfarbe (CS/SCN mit der Separation) und die Pfade (m l c v y h re) bis
zum Malbefehl. Gezählt wird jeder geschlossene Unterpfad, der nur gestrichelt bzw. gezogen wird (S, s); ein Kreis aus
mehreren Bézier-Segmenten ist eine Kontur. Offene Stücke werden über ihre Endpunkte (Toleranz 0,1 mm) zusammengesetzt;
was offen bleibt, gibt `hole.open`. Füllung (f, F, B, b) gibt `hole.filled`. Durchmesser = Mittel aus Breite und Höhe
der Kontur in mm. Bohrfarbe nach Namen `bohrung, bohrloch, drill, hole, lochung` (Benutzer i8-7, erweiterbar im Prüfprofil);
100 % Cyan als Ersatzfarbe ist nur Ersatz mit Hinweis. Mindestdurchmesser 4 mm, Toleranz ± 0,5 mm (Prüfprofil). Bei 4/4
zählen nur die Vorderseiten. Ab 0.8.2 je Motiv (i8-10 a): `pages[]` listet jede Seite mit `{page, motif, count}`, Motiv
nach der Reihenfolge der Seiten (1/1 bzw. 4/0: Seite = Motiv; 4/4: Seiten 1/2 = Motiv 1, Rückseite `motif` null), auch mit
count 0; `hole.count_mismatch` vergleicht jedes Motiv mit dem festen Bohrbild (Text nennt die abweichenden Motive), nach der
Bestellung ebenso aus dem Payload (`ContourCheck::motifCounts`, ohne `motif` die Reihenfolge, ohne `pages` die Zahl `count`). Dieselbe Zählung für die Schneidlinie (`contours.cut`): Hinweis für die Produktion, später auch für den Preis.
Umsetzung (Kern, `ContourScanner` und `ContourCheck`): Einstellungen im Prüfprofil unter `rules` – zusätzliche Namen
der Bohrfarbe in `rules['hole.contour'].names` (ergänzen die Vorgabe), Mindestdurchmesser in
`rules['hole.min_diameter'].threshold` (Vorgabe 4), Toleranz in `rules['hole.diameter_mismatch'].threshold` (Vorgabe 0,5);
je Regel `enabled` und `severity` wie bei den übrigen Regeln. Vergleich im Warenkorb mit `ldMensura.holes` (kein
Anzahlvergleich bei `countSource` file/pending), im Konfigurator mit `configuration.holes` (keiner bei `source` auto).
Die Bohrfarbe gilt nie als Schneidlinie. Grenzen für die Atom-CPU: 6 s und 3 Mio. Operatoren je Datei, danach
`contours` null und `hole.contour` not_checked; 100 % Cyan wird nach 2 s nicht mehr verfolgt (nur Hinweis).
Nach der Bestellung: Weichen Anzahl oder Durchmesser von `ldMensura.holes` ab, geht die Position zur Sichtung
(`manual_review`, Checklisten-Punkt `hole.proof`: Korrekturabzug zur Freigabe senden).

## 3. Tiefenprüfung (nach der Bestellung, bei „Mit Datencheck“)

Asynchron mit freien Werkzeugen. Welche Regel mit welchem Werkzeug geht, wird mit der Umsetzung (Stufe 4)
bestätigt. Was nicht geht, bleibt `not_checked` und landet in der Checkliste des Mitarbeiters.

| Schlüssel | Prüft | Kein Datencheck | Mit Datencheck | Werkzeug (Annahme) |
|---|---|---|---|---|
| alle Regeln aus 2 | (mit genaueren Werten) | Schnellprüfung (Format, Beschnitt, Seiten) | ✔ | Ghostscript, qpdf |
| `color.profile` | eingebettetes Ausgabe-/Farbprofil (OutputIntent, ICC) | – | ✔ | qpdf / pdfcpu |
| `color.total_ink` | Gesamtfarbauftrag (Hinweis ab 300 %, Fehler ab 340 %, 3.1) | – | ✔ | Ghostscript (`pamcmyk32`) |
| `spot.unexpected` | Volltonfarben, die nicht gedruckt werden sollen (außer Kontur/Weiß/Lack) | – | ✔ | PHP / qpdf |
| `spot.white` | Weiß als Volltonfarbe bei Weißdruck vorhanden | – | ✔ | PHP |
| `cut.contour.overprint` | Kontur auf Überdrucken gestellt | – | ✔ | qpdf (Inhaltsstrom) |
| `cut.contour.closed` | Kontur geschlossen, keine Doppellinien | – | ✔ | Ghostscript-Auszug + Bildanalyse (Machbarkeit offen) |
| `fonts.embedded` | alle Schriften eingebettet oder in Pfade umgewandelt | – | ✔ | pdffonts / qpdf |
| `lines.min_width` | Mindest-Strichstärke (z. B. 0,25 pt) | – | ✔ | Inhaltsstrom-Analyse (aufwendig) |
| `geometry.web_width` | Mindest-Stegbreite zwischen Konturen | – | ✔ | Bildanalyse (Machbarkeit offen) |
| `geometry.angle` | spitze Winkel in der Kontur unter Grenzwert | – | ✔ | Pfadanalyse (Machbarkeit offen) |
| `geometry.max_size` | Übermaß gegen max. Druckmaß / Teilung (Mensura F16) | – | ✔ | PHP |
| `transparency` | Transparenzen, Überdrucken (nur Hinweis) | – | ✔ | qpdf |
| `safety.margin` | Text/Logos im Sicherheitsabstand zum Schnitt | – | ✔ | Ghostscript-Rendering + Bildanalyse |

Die Spalten entsprechen der Mensura-Option „Daten“ (KONZEPT 3.8). Bei „Mit Datencheck“ sichtet ein Mitarbeiter
immer, auch wenn alles grün ist. Bei „Übernahme offener Daten“ läuft keine Vorprüfung; der Mitarbeiter prüft das
von ihm erzeugte Druck-PDF mit dem Profil „Mit Datencheck“, bevor der Korrekturabzug an den Kunden geht.

### 3.1 Gesamtfarbauftrag (`color.total_ink`, Entwurf, Benutzer 2026-12-01)
Wie viel Farbe an der dunkelsten Stelle übereinander liegt (C+M+Y+K in Prozent). Zu viel Farbe trocknet schlecht,
schmiert oder bricht beim Laminieren und Falzen.
- **Werkzeug**: Ghostscript rendert jede Seite grob in CMYK (Gerät `pamcmyk32`, Vorgabe 50 dpi; bei sehr großen
  Seiten weniger, damit eine Seite höchstens etwa 2000 Pixel an der langen Kante hat). Proba sucht das Pixel mit der
  höchsten Summe C+M+Y+K. Höchstens die ersten 20 Seiten; Zeitgrenze 120 s. Volltonfarben rechnet Ghostscript dabei in
  CMYK um; Kontur, Weiß und Lack zählen damit mit und sind im Ergebnis ein bekannter Fehlalarm (Hinweis im Text).
- **Grenzen im Prüfprofil** (`rules["color.total_ink"]`): `threshold` = Hinweis ab, Vorgabe **300 %**;
  `errorThreshold` = Fehler ab, Vorgabe **340 %**; `enabled` false schaltet die Regel ab (`skipped`).
- **Ergebnis** (Form der Schnellprüfung, `files[].deepCheck.results[]` und Checkliste mit origin `deep_check`):
  - bis `threshold`: `ok`, „Höchster Farbauftrag {max} % (Seite {page}), Grenze {threshold} %.“
  - über `threshold`: `warning`, „Farbauftrag bis {max} % auf Seite {pages}, empfohlen höchstens {threshold} %. Bitte
    prüfen, ob dunkle Flächen mit weniger Farbe auskommen (z. B. Tiefschwarz 60/40/40/100 = 240 %).“
  - über `errorThreshold`: `error`, gleicher Text mit „deutlich zu viel Farbe“.
  - `value` {maxPercent, page, pages[] (Seiten über threshold), resolutionDpi}, `expected` {warning, error}.
  - Ghostscript fehlt: `not_checked` „Nicht automatisch geprüft: gs ist auf dem Server nicht installiert“ (wie bisher).
  - Datei nicht lesbar bzw. Zeitgrenze: `not_checked` „Bitte von Hand sichten.“
  - nur PDF (und AI mit PDF-Inhalt); andere Typen: `not_checked`.
- **Praxisbeispiel**: Ein Plakat mit Hintergrund in „Registrierschwarz“ (100/100/100/100 = 400 %) gibt einen Fehler
  mit Seite 1; mit Tiefschwarz 60/40/40/100 (240 %) ist es `ok`.

## 4. Checkliste im Arbeitsplatz
- Je Version alle Regeln des Profils mit Ergebnis, Wert, Herkunft (Schnellprüfung, Tiefenprüfung, Mitarbeiter)
  und Zeitpunkt.
- Positive Ergebnisse der Schnellprüfung sind schon abgehakt. Der Mitarbeiter sieht nur die offenen Punkte zuerst.
- Manuelle Punkte (z. B. „Motiv entspricht Bestellung“, „Rechtschreibung grob geprüft“) kommen aus dem Profil und
  werden immer vom Mitarbeiter abgehakt.
- Korrektur in PitStop Pro: neue Version „Mitarbeiter-Korrektur“, Checkliste wird für die neue Version neu
  berechnet, erledigte manuelle Punkte werden übernommen, wenn der Mitarbeiter es bestätigt.

## 5. Noch zu ermitteln
- Später: Welche Regeln die PitStop-Profile der Lohndruckerei heute prüfen → als Vorlage übernehmen (Q12).
- Grenzwerte je Material (Auflösung, Strichstärke, Stegbreite, Winkel) von Produktion und Lieferanten erfragen.
- Machbarkeit Kontur-, Steg- und Winkelprüfung mit freien Werkzeugen (Prototyp in Stufe 4 bzw. 7).
