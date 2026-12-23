# Proba – Konzept

Proba übernimmt alles rund um die **Druckdaten**: Upload (schon im Konfigurator), Schnellprüfung direkt nach dem
Upload, automatische Tiefenprüfung, manuelle Prüfung im Arbeitsplatz, Fehlermeldungen, Korrekturabzug,
Kundenfreigabe, Freigabe an die Produktion (Opus) bzw. **Bereitstellung an die Lieferanten** und das Druckdaten-Archiv. Proba ist eigenständig lauffähig; im
Zusammenspiel meldet es Ordo, Opus und dem Partnerportal den Stand je Position.

Stand: 2026-11-29 · Status: Konzept, Gerüst angelegt · Gesamtablauf: `sw6-ordo/docs/KONZEPT.md` ·
Prüfregeln: [PRUEFREGELN.md](PRUEFREGELN.md) · Schnittstellen: [INTEGRATION.md](INTEGRATION.md) ·
Vertrag Frontend: [contract/](contract/)

**Ziel:** möglichst viel automatisch prüfen und dem Kunden sofort sagen, was fehlt. Der Mitarbeiter bearbeitet nur
noch, was die Automatik nicht sicher entscheiden kann.

## 1. Ablauf

```
 Konfigurator / Warenkorb / Kundenkonto / Link aus Mail / Partnerportal / Mitarbeiter
        │
        ▼
 Lieferweg je Position ──┬─ Upload ──► Schnellprüfung (sofort, im Shop sichtbar)
                         ├─ später  ──► täglich Erinnerung, Liefertermin verschiebt sich; nach 3 → Kundenservice (Ordo)
                         └─ anderer Weg (WeTransfer, Mail, …) ──► Mitarbeiter ordnet Eingang zu
        │
        ▼ (nach der Bestellung)
 Tiefenprüfung (asynchron, je Prüfoption) ──┬─ alles ok ─────────────────┐
                                            ├─ Warnung / nicht prüfbar ──► Arbeitsplatz (manuell)
                                            └─ Fehler ──► Fehlermeldung an Kunden ──► neuer Upload ↺
                                                                          │
                       (Korrekturabzug nötig?) ──► Kunde gibt frei / lehnt ab ◄┘
        │
        ▼
 Druckfreigabe (automatisch oder Mitarbeiter) ──► Freigabe an Produktion (Opus) ──► gesperrt (Archiv)
```

## 2. Anforderungen

Nummeriert, damit Sitzungen, Commits und Fragen darauf verweisen können. Bereich: **F** = Frontend,
**P** = Prüfung (Backend), **A** = Arbeitsplatz, **X** = andere Plugins.

### 2.1 Upload und Lieferweg (Kunde)

| Nr. | Anforderung | Bereich |
|---|---|---|
| U1 | Upload **im Konfigurator** (optional, vor dem Warenkorb) und **im Warenkorb/Checkout** je Position. Später auch im Kundenkonto, über den Link aus einer Proba-Mail und im Partnerportal | F, P |
| U2 | Formate: **PDF (bevorzugt), JPG, TIFF, PNG, EPS, PSD, AI**. Erkennung am Dateiinhalt, nicht an der Endung | F, P |
| U3 | Mehrere Dateien je Position möglich (z. B. ein PDF je Motiv). Jede Datei ist eine **Version**; alte Versionen bleiben erhalten | P |
| U4 | **Lieferweg je Position** ist eine bewusste Wahl des Kunden: `upload` (Datei hochgeladen), `later` (lade ich später hoch), `external` (kommt per WeTransfer, Mail oder anderem Dienst; Dienst und Hinweis angeben). So wissen wir, dass Daten auf anderem Weg kommen. **Die Wahl ist Pflicht**, bestellen geht erst danach; „später“ ist erlaubt (Q1) | F, P |
| U5 | Hinweis auf den anderen Weg, wenn der Kunde nicht hochladen will oder die Datei zu groß ist (über der Grenze automatisch vorgeschlagen), mit Mailadresse (Standard `daten@lohndruckerei.eu`, einstellbar) und Bestellnummer/Referenz zum Angeben | F |
| U6 | **Erinnerung**, wenn der Upload fehlt: im Warenkorb und auf der Bestellbestätigungsseite (Hinweis je Position) sowie nach der Bestellung **täglich per Mail**; nach **drei Erinnerungen** bekommt der Kundenservice in Ordo eine Aufgabe, den Kunden zu kontaktieren. Kein automatisches Storno. Siehe 3.9 | F, P, X |
| U7 | Große Dateien bis **2 GB**: Upload in **Teilstücken** mit Fortschrittsanzeige, Abbrechen und Wiederaufnehmen (Q4) | F, P |
| U10 | **Liefertermin** hängt bei „später“ und „anderer Weg“ vom Dateneingang ab: Der Kunde sieht beim Bestellen „Liefertermin gilt ab Eingang der Druckdaten“; kommen die Daten, wird der Termin neu berechnet und in Ordo, Partnerportal und Bestellung aktualisiert (3.9) | F, P, X |
| U8 | **Neue Daten senden**, solange die Position nicht an die Produktion übergeben ist. Die neue Version ersetzt die alte sofort; Prüfaufgaben zur alten Version werden geschlossen, der Arbeitsplatz zeigt nur die aktuelle (siehe 3.3) | F, P, A |
| U9 | Ist die Position schon in der Produktion: Kunde kann nur einen **Datentausch anfragen**; Mitarbeiter klärt mit Opus (siehe 3.4) | F, A, X |

### 2.2 Schnellprüfung direkt nach dem Upload

Läuft sofort (Ziel unter 3 Sekunden) und zeigt dem Kunden ein Ergebnis je Prüfpunkt (`ok`, `warning`, `error`,
`not_checked`) mit verständlichem Text und Vorschlag. Details: [PRUEFREGELN.md](PRUEFREGELN.md) Abschnitt 2.

| Nr. | Anforderung | Bereich |
|---|---|---|
| S1 | Dateityp und Lesbarkeit (beschädigt, passwortgeschützt) | P |
| S2 | **Format** gegen das im Konfigurator gewählte Endformat (Breite × Höhe, auch gedreht), Seitenverhältnis | P, F |
| S3 | **Beschnitt je Material** (Q10): Platten (Aluverbund, Hartschaum, Acrylglas …) 5 mm, Folien 2 mm, Banner und Planen 10 mm, Etiketten auf Rolle 3 mm – aus TrimBox/BleedBox bzw. Dokumentgröße. Produkte mit komplizierter Vorlage (z. B. Roll-ups) gehen **immer** in die manuelle Prüfung | P |
| S4 | **Farbsystem** CMYK oder RGB. RGB ist kein Fehler, aber der Kunde muss den Hinweis „Farben können abweichen“ **ausdrücklich freigeben** (Q9) | P, F |
| S5 | **Auflösung** bei Bilddaten im Endformat (effektive dpi). Unter 72 dpi bei richtigem Format: Hinweis, den der Kunde **ausdrücklich freigeben** muss (Q9) | P, F |
| S9 | **Kundenfreigabe von Hinweisen**: Hinweise mit Freigabepflicht (RGB, geringe Auflösung, später weitere) bestätigt der Kunde je Datei („Ich habe den Hinweis gelesen und möchte so drucken“). Gespeichert mit Zeitpunkt, Wortlaut und Version. Ohne Bestätigung kein Bestellen bzw. keine Freigabe | F, P |
| S6 | **Seiten / Motive**: Seitenzahl gegen Stückzahl und Motive, Vorschlag zur Aufteilung (siehe 2.3) | P, F |
| S7 | **Schmuckfarben finden**: Liste der Volltonfarben im PDF. Bei **Freiformschnitt ohne Volltonfarbe** sofort Hinweis an den Kunden; bei Volltonfarben ohne passenden Namen fragt der Shop, welche davon die Schneidkontur ist (siehe 2.4) | P, F |
| S8 | Ergebnis der Schnellprüfung wird gespeichert und im Arbeitsplatz angezeigt (positive Punkte als erledigt in der Checkliste) | P, A |

### 2.3 Mehrseitige Daten und Aufteilung auf die Stückzahl

| Nr. | Anforderung | Bereich |
|---|---|---|
| M1 | Seiten (über alle Dateien einer Position) gegen bestellte Stückzahl prüfen. Mensura liefert `motifs` und `perMotif` | P |
| M2 | Gleichmäßig teilbar: Vorschlag „3 Seiten × 10 Stück = 30“ zum Bestätigen | F |
| M3 | Nicht teilbar oder abweichend: Kunde verteilt selbst je Seite („Seite 1: 10, Seite 2: 19, Seite 3: 1“); Summe muss die Stückzahl ergeben, sonst Hinweis | F |
| M4 | Die Aufteilung wird je Version gespeichert (`distribution`) und geht an Arbeitsplatz und Produktion | P |
| M5 | **Doppelseitiger Druck** (Q6): Die Mensura-Option **Farbigkeit** (z. B. 4/0, 4/4) bestimmt die Seiten je Motiv. Erwartet werden Motive × Seiten je Motiv; zusammen mit Stück je Motiv und den gelieferten Seiten prüft Proba die Daten. Bei Unstimmigkeit warnt oder fragt Proba (z. B. „4/4 gewählt, aber nur 1 Seite geliefert – Rückseite leer lassen oder Datei ergänzen?“) | P, F |

### 2.4 Vorschau im Konfigurator und Schneidkontur

| Nr. | Anforderung | Bereich |
|---|---|---|
| V1 | Optionaler Upload schon in der **Kalkulationsmaske**: Format und Beschnitt werden kurz geprüft, das Motiv erscheint als **Vorschau** im Konfigurator | F, X (Mensura) |
| V2 | Vorschau mit Endformat, Beschnitt und Sicherheitsabstand als Linien; dieselbe Vorschau als Hintergrund der **Teilungsvorschau** (Mensura F17) | F, X |
| V3 | **Schneidkontur**: Volltonfarben im PDF auswerten. Name passt zu bekannten Bezeichnungen (`CutContour`, `Kontur`, `Schnitt`, `Stanze`, …) → als Kontur übernehmen; sonst wählt der Kunde aus den gefundenen Farben („Welche Farbe ist Ihre Schneidlinie?“) | P, F |
| V4 | Kontur in der Vorschau als Linie darstellen, damit der Kunde das Endergebnis sieht (Stufe 3: braucht Ghostscript-Auszug der Sonderfarbe) | P, F |
| V5 | Konturen ohne Volltonfarbe (Kunde hält sich nicht an Vorgaben): Linien heuristisch suchen (dünne, geschlossene Pfade ohne Füllung) und dem Kunden als Vorschlag zeigen – Stufe 4, Machbarkeit offen | P |

### 2.5 Tiefenprüfung, Prüfoptionen und Checkliste

| Nr. | Anforderung | Bereich |
|---|---|---|
| T1 | Tiefenprüfung asynchron nach der Bestellung (Message Queue), austauschbares Werkzeug (`PreflightEngineInterface`, E3) | P |
| T2 | Die **Mensura-Option „Daten“** (Kein Datencheck / Mit Datencheck / Übernahme offener Daten, siehe 3.8) bestimmt Ablauf und Regeln: Schmuckfarben, eingebettetes Farbprofil, Konturlinien, Mindest-Strichstärke, Stegbreiten, Winkel, Schriften, Transparenzen, Gesamtfarbauftrag … | P |
| T3 | Regeln sind **anpassbar** (Prüfprofil je Kalkulation/Material: Regel an/aus, Grenzwert, Schwere). Welche Regeln es gibt, wird mit der Werkzeugwahl ermittelt (PRUEFREGELN.md Abschnitt 3) | P, A |
| T4 | Kann die Automatik eine Regel nicht prüfen oder findet sie Fehler/Warnungen, geht die Position in den Arbeitsplatz (manuelle Bearbeitung) | P, A |
| T5 | **Checkliste** je Version: jede Regel mit Ergebnis und Herkunft (automatisch / Mitarbeiter, wer, wann). Der Mitarbeiter hakt offene Punkte ab | P, A |

### 2.6 Arbeitsplatz Datenprüfung (Mitarbeiter)

Proba hat **eine eigene Arbeitsoberfläche wie Ordo**: einen Vollbild-Arbeitsplatz in der Shopware-Administration,
mit eigener Route ohne Shopware-Menü, auf Wunsch als eigenes Browserfenster. Er ist nicht in Ordo eingebettet. Ordo
verlinkt nur dorthin (Knopf „In Proba öffnen“). Umsetzung siehe 3.6.

| Nr. | Anforderung | Bereich |
|---|---|---|
| W1 | Komplette Übersicht: **Dateneingang** (neue Uploads, angekündigte externe Lieferungen), **Prüfung** (Warteschlange), **Ausgang** (Fehlermeldungen, Korrekturabzüge, wartet auf Kunden), **Freigabe**, **Archiv** | A |
| W2 | Akte je Position: Kunde, Bestellung, Konfiguration (Sollwerte), alle Versionen, Vorschau, Prüfbericht, Checkliste, **Kommunikation** mit dem Kunden (Mails, Antworten, Notizen) | A |
| W3 | Aktionen: Freigeben, Fehlermeldung senden (Textbausteine + Freitext, Link für neue Daten), Korrekturabzug senden, Datei selbst hochladen/ersetzen (Eingang per Mail/WeTransfer zuordnen), Notiz | A |
| W4 | **Freigabe an die Produktion (Opus)** durch den Proba-Mitarbeiter; danach gesperrt | A, X |
| W5 | Arbeitet nie mit veralteten Daten: kommt eine neue Version, wird die geöffnete Akte markiert und Aktionen auf die alte Version sind gesperrt | A, P |

### 2.7 Kundenkommunikation und Freigabe

| Nr. | Anforderung | Bereich |
|---|---|---|
| K1 | Fehlermeldung an den Kunden mit Knopf **„Neue Daten hochladen“** (signierter Link, ohne Login, begrenzt gültig); der neue Upload landet als neue Version direkt in Proba | P, F, A |
| K2 | **Druckfreigabe-Mail** (Korrekturabzug) mit Knöpfen „Freigeben“ und „Änderung / neue Daten“; Freigabe mit Zeitpunkt, Version, IP und Wortlaut gespeichert (Haftung) | P, F |
| K3 | **Automatische Freigabe** bei „Kein Datencheck“, wenn Format und Beschnitt ok sind und kein Korrekturabzug verlangt ist. Die **Übergabe** an Opus bzw. Lieferant macht ein Mitarbeiter mit einem Klick (Q7, Q15); später je Option bzw. Lieferant automatisch einschaltbar. Bei „Mit Datencheck“ und „Übernahme offener Daten“ gibt immer ein Mitarbeiter frei | P, A |
| K4 | Alle Mails als Shopware-Mail-Templates und Flow-Ereignisse `proba.artwork.*` (anpassbar ohne Code) | P |

### 2.8 Bereitstellung an Lieferanten

Positionen, die ein Lieferant fertigt (Lieferant aus Mensura bzw. LieferLotse), bekommen ihre Druckdaten **aus Proba**.
Proba stellt das Paket zusammen, den Versand übernimmt der LieferLotse über die Schnittstelle des Lieferanten
(Zweck `artwork_out`). Details: 3.7.

| Nr. | Anforderung | Bereich |
|---|---|---|
| L1 | Nach der Druckfreigabe stellt Proba ein **Druckdatenpaket** je Lieferant und Bestellung zusammen: Dateien der freigegebenen Version, einheitlich benannt, plus **Auftragsblatt** (PDF: Bestellung, Position, Konfiguration, Stückzahl, Aufteilung je Seite, Konturfarbe, Vorschau, Prüfergebnis) | P |
| L2 | Übergabe auf dem Weg, den der Lieferant hat: **Mail mit Download-Link** (keine großen Anhänge), **FTP/SFTP** in seinen Ordner, **manuell** in sein Upload-Portal (Mitarbeiter lädt hoch, hakt ab) | P, X (LieferLotse) |
| L3 | Auslösen durch den Proba-Mitarbeiter („An Lieferant übergeben“) oder automatisch bei Freigabe, wenn die Lieferantenbestellung schon gesendet ist (Frage Q15) | A, P |
| L4 | **Protokoll** je Übergabe: wann, an wen, welcher Weg, welche Version, Ergebnis; bei Links zusätzlich, wann der Lieferant abgerufen hat | P, A |
| L5 | **Download-Link für Lieferanten**: signiert, ohne Login, begrenzt gültig (Vorschlag 14 Tage), einzeln oder als ZIP; wird bei neuer Version ungültig | P |
| L6 | **Datentausch nach Übergabe**: neue Version → Mitarbeiter klärt mit dem Lieferanten (Mail „Achtung, neue Druckdaten – bitte alte nicht verwenden“), alter Link wird gesperrt, Übergabe erneut | A, P |
| L7 | **Vorgaben je Lieferant** (Dateibenennung, PDF/X, mit/ohne Beschnitt, Kontur als eigene Datei oder eigene Ebene, ein PDF je Motiv oder mehrseitig) – Pflege im Lieferanten (LieferLotse) oder in Proba (Frage Q14) | P, X |
| L8 | Arbeitsplatz: Bereich `freigabe` zeigt je Position das Ziel (Opus oder Lieferant) mit Stand der Übergabe; Fehler (z. B. SFTP nicht erreichbar) als Aufgabe | A |

### 2.9 Andere Plugins

| Nr. | Anforderung | Bereich |
|---|---|---|
| X1 | **Partnerportal**: Kunde sieht Dateien, Prüfstatus und Checkliste, gibt frei, sendet neue Daten; Status: in Prüfung, neue Daten nötig, Rückfrage, Freigabe offen, freigegeben, in Produktion | X |
| X2 | **Opus**: Übergabe freigegebener Daten an die Produktion; Datentausch während der Produktion (Anhalten bis Klärung oder Rückfrage) | X |
| X3 | **Ordo**: Status je Position über `ArtworkStatusProvider`; Ordo-Bereich „Datenprüfung“ verlinkt in den Proba-Arbeitsplatz (keine eigene Prüfoberfläche in Ordo) | X |
| X4 | **Mensura**: Upload und Vorschau im Konfigurator, Sollwerte (Format, Beschnitt, Schnittart, Motive, Teilung, Prüfoption) | X |
| X5 | **LieferLotse**: Versand der Druckdatenpakete über die Lieferanten-Schnittstelle `artwork_out`, Lieferant je Position (2.8) | X |

## 3. Vorschläge zum Aufbau

### 3.1 Upload vor der Bestellung
- Ein Upload gehört zuerst zum **Kontext** (Context-Token bzw. Kunde) und noch keiner Bestellung: Tabelle
  `ld_proba_upload` mit Datei, Schnellprüfung und Ablaufdatum (nicht bestellte Uploads nach 30 Tagen löschen).
- Die Warenkorbposition bekommt einen eigenen Payload-Schlüssel **`ldProba`** (funktioniert auch ohne Mensura):
  `{ "delivery": "upload|later|external", "uploadIds": [...], "external": {...}, "distribution": [...], "cutContourColor": "…" }`.
  Mensura spiegelt nur einen Verweis in seinen reservierten Schlüssel `ldMensura.artwork`.
- Im Konfigurator schickt das Frontend die `uploadIds` mit „In den Warenkorb“; im Warenkorb setzt es sie über die
  Store-API (`PATCH …/line-item/{id}`).
- Beim Abschluss der Bestellung legt Proba je Position `ld_proba_artwork` an und übernimmt die Uploads als Versionen.

### 3.2 Schnellprüfung ohne Server-Werkzeuge
Im Container gibt es weder Ghostscript noch qpdf noch ImageMagick (nur PHP `gd` und `exif`, Upload-Grenze 100 MB).
Vorschlag: Die Schnellprüfung läuft in **reinem PHP** und liest nur Kopfdaten:
- PDF/AI: Seitenzahl, MediaBox/TrimBox/BleedBox, Farbräume und Volltonfarben (`/Separation`, `/DeviceN`) aus den
  Seitenressourcen (Composer-Bibliothek, z. B. `smalot/pdfparser`, oder ein kleiner eigener Leser)
- JPG/TIFF/PNG/PSD: Pixelmaße, Farbmodus, Auflösung aus den Dateiköpfen; EPS: `%%HiResBoundingBox`
- **Vorschau im Browser**: PDF über pdf.js, JPG/PNG direkt. TIFF, PSD, EPS und AI bekommen eine Vorschau über
  die Server-Werkzeuge (Ghostscript/ImageMagick); fehlen sie, Platzhalter mit Maßen.
- Sind die freien Werkzeuge installiert, nutzt die Schnellprüfung sie zusätzlich (genauer, z. B. EPS/AI über
  Ghostscript); der PHP-Weg bleibt als Rückfall, damit Proba auch ohne sie läuft.

### 3.3 Status und Versionen

| Status `ld_proba_artwork` | Bedeutung | Partnerportal |
|---|---|---|
| `missing` | noch keine Daten, Lieferweg „später“ (Ordo: „Warten auf Druckdaten“) | Warten auf Druckdaten (mit Upload-Knopf) |
| `external_pending` | Daten kommen auf anderem Weg (Ordo: „Warten auf Druckdaten“) | Warten auf Druckdaten |
| `in_work` | „Übernahme offener Daten“: Mitarbeiter bearbeitet | Daten in Bearbeitung |
| `checking` | Upload da, Prüfung läuft | in Prüfung |
| `manual_review` | Warnung oder nicht prüfbar, liegt im Arbeitsplatz | in Prüfung |
| `customer_action` | Fehlermeldung gesendet, neue Daten nötig | neue Daten nötig |
| `question` | Rückfrage an den Kunden (ohne neue Daten) | Rückfrage |
| `awaiting_approval` | Korrekturabzug gesendet | Freigabe offen |
| `approved` | druckfertig freigegeben | freigegeben |
| `released` | an die Produktion (Opus) bzw. an den Lieferanten übergeben, Datentausch nur über Klärung | in Produktion |
| `exchange_requested` | Datentausch während der Produktion angefragt | Rückfrage |

- Jede Version hat einen eigenen Status: `current`, `superseded` (ersetzt), `rejected`. Nur `current` lässt sich
  prüfen, freigeben oder übergeben. Der Server prüft das bei jeder Aktion (Version-ID mitsenden), nicht nur die Oberfläche.
- Jede Status- und Datenänderung wird protokolliert (wer/Automatik, wann, Grund).

### 3.4 Datentausch während der Produktion (entschieden: automatisch anhalten, Q3)
Ist die Position `released`, nimmt der Shop keine Datei direkt an, sondern eine **Anfrage mit Datei**. Proba setzt
`exchange_requested` und sendet `proba.artwork.exchange_requested`; Opus hält den Auftrag an („Klärung Datentausch“),
bis der Proba-Mitarbeiter entscheidet: übernehmen (neue Version, Opus bekommt sie) oder ablehnen (Kunde bekommt Antwort).

Bei Lieferanten gilt dasselbe: Nach der Übergabe nimmt Proba neue Daten nur als Anfrage an; der Mitarbeiter klärt
mit dem Lieferanten und übergibt neu (L6).

### 3.5 Prüfwerkzeug und Kosten (E3)

| Weg | Kosten | Bewertung |
|---|---|---|
| **Freie Werkzeuge** (Ghostscript, qpdf, pdfcpu, ImageMagick) im eigenen Container/Server | keine Lizenz, Aufwand für Regeln | **entschieden für den Start**; reicht für Format, Boxen, Farbräume, Volltonfarben, Auflösung, Vorschauen, Auszug der Konturfarbe |
| **callas pdfToolbox Server/CLI** (läuft bei uns, kein Cloud-Dienst) | rund 5.000 € einmalig plus rund 800 €/Jahr Wartung (Herstellerangabe April 2026 bzw. Händler, vor Kauf anfragen) | Branchenstandard: fertige Prüfprofile (PDF/X), Korrekturen (Beschnitt erzeugen, Farbkonvertierung), Strichstärken, Schriften. Später über `PreflightEngineInterface` einsetzbar |
| **Enfocus PitStop Server** | nur über Händler, Preis auf Anfrage (Abo) | ähnlich callas; nutzt **dieselben Prüfprofile wie PitStop Pro**, das wir schon haben. Damit naheliegender Ausbau statt callas (Frage Q12) |
| allgemeine Cloud-PDF-APIs | wenige Cent je Datei | prüfen keine Druckvorstufe (Beschnitt, Farbräume, PDF/X) – ungeeignet |

**Vorhanden: PitStop Pro (Acrobat-Plugin).** Es ist ein Desktop-Werkzeug und lässt sich nicht vom Server aus
steuern, gehört also nicht in die automatische Prüfung. Proba bindet es in die **manuelle Bearbeitung** ein:
- Der Arbeitsplatz bietet „Datei herunterladen / in PitStop bearbeiten“. Der Mitarbeiter korrigiert in Acrobat
  (Beschnitt, Farbraum, Kontur) und lädt das Ergebnis als **neue Version (Mitarbeiter-Korrektur)** hoch. Die alte
  Version bleibt erhalten, die Checkliste vermerkt „korrigiert in PitStop“.
- **Später (Q12):** Die PitStop-Prüfprofile (`.ppp`) der Lohndruckerei als Vorlage für die Regeln in
  [PRUEFREGELN.md](PRUEFREGELN.md); mit PitStop Server liefen dieselben Profile automatisch.
- Später möglich: Proba legt Dateien in einen Austauschordner, den der Mitarbeiter in Acrobat mit einer
  PitStop-Aktionsliste abarbeitet (halbautomatisch).

### 3.6 Arbeitsoberfläche (wie Ordo)
- **Vollbild-Arbeitsplatz** `#/proba/<bereich>` (Shopware-`coreRoute`, ohne Menü), Bereiche:
  `eingang` (neue Uploads, angekündigte externe Lieferungen, zuzuordnende Dateien), `pruefung` (Warteschlange
  manuelle Prüfung), `ausgang` (Fehlermeldungen, Rückfragen, Korrekturabzüge – wartet auf Kunden), `freigabe`
  (druckfertig, an Produktion übergeben, Datentausch-Anfragen), `archiv` (Suche über alle Versionen).
  Akte unter `#/proba/<bereich>/akte/<artworkId>`. Knopf „Arbeitsplatz öffnen“ im Proba-Modul öffnet ein eigenes Fenster.
- Kopfzeile mit Zählern je Bereich und Ampel (Termin aus Ordo/Mensura, wenn vorhanden); älteste/dringendste zuerst.
- **Rechte** `ld_proba.viewer` (lesen), `ld_proba.editor` (prüfen, Fehlermeldung, Korrekturabzug, Datei zuordnen),
  `ld_proba.release` (an Produktion freigeben, Datentausch entscheiden), `ld_proba.admin` (Prüfprofile,
  Textbausteine, Einstellungen). Rollenvorschlag „Proba – Datenprüfung“ (viewer + editor + release) legt die
  Migration an, wenn der Name fehlt.
  `ld_proba.setup_view` (Einrichtung ansehen) vergibt Ordo an jede Rolle mit Arbeitsplatz, nur als Schlüssel; die
  Leserechte dahinter ergänzt Proba selbst beim Speichern der Rolle, bei eigenem Installieren/Aktualisieren/Aktivieren und per Migration (auch für Rollen mit
  `ld_proba.admin`; nur hinzufügen, Ordo-Vertrag 5.29.2 Punkt 6).
- Benutzer mit nur Proba-Rechten leitet die Administration von jeder anderen Seite auf den Arbeitsplatz
  (Workspace-Guard wie Ordo); Daten schützt der Server.
- Bedienregeln wie Ordo (`sw6-ordo/docs/KONZEPT.md` Abschnitt 7): Aufgabenliste statt Menüs, eine Hauptaktion je
  Ansicht, Erklärkarte je Bereich, Hilfetext mit Praxisbeispiel, Bestätigung bzw. „Rückgängig“, nie nur Farbe.
- **Entschieden (Q13):** Vollbild-Rahmen und Workspace-Guard werden nicht zweimal gebaut, sondern aus Ordo in
  `ld-admin-design` übernommen; Ordo, Proba und Opus nutzen denselben Rahmen. Reihenfolge: zuerst im
  ld-admin-design (mit der Ordo-Sitzung abstimmen), dann nutzt Proba ihn.

### 3.7 Bereitstellung an Lieferanten
- **Ziel je Position** ermittelt Proba lose: Lieferant aus `ld_mensura_order_line_item.supplierId` bzw. aus der
  LieferLotse-Lieferantenbestellung; ohne Lieferant → interne Produktion (Opus).
- **Paket**: Proba erzeugt aus der freigegebenen Version die Lieferdateien (Benennung nach Vorlage, z. B.
  `{bestellnummer}_{position}_{motiv}_{stueck}x_{breite}x{hoehe}.pdf`) und das Auftragsblatt. Gespeichert im privaten
  Dateisystem, damit es jederzeit erneut gesendet werden kann.
- **Versand über den LieferLotse**: Proba ruft dessen Schnittstelle mit Zweck `artwork_out` auf (Mail mit Vorlage
  `ld_supplier_artwork` und Download-Link, FTP/SFTP in `lieferlotse/{nummer}/outbox` bzw. den Ordner des Lieferanten,
  manuell im Portal). Proba sendet nichts selbst an Lieferanten, Zugangsdaten bleiben im LieferLotse.
- **Ohne LieferLotse** (Proba allein): Der Mitarbeiter lädt das Paket herunter oder kopiert den Download-Link und
  schickt ihn selbst.
- Ergebnis und Abruf werden protokolliert; Fehler landen als Aufgabe im Arbeitsplatz (Bereich `freigabe`).

### 3.8 Mensura-Option „Daten“ steuert den Ablauf (Q5, Q11)

| Wert | Schnellprüfung (Shop) | Tiefenprüfung | Mitarbeiter | Freigabe |
|---|---|---|---|---|
| **Kein Datencheck** | Format, Beschnitt, Seiten/Motive; Hinweise mit Kundenfreigabe (RGB, Auflösung) | – | nur bei Fehlern, nicht prüfbaren Daten oder Produkten mit Pflicht-Sichtung (z. B. Roll-up) | automatisch bei ok; Übergabe per Klick |
| **Mit Datencheck** | wie oben | alle Regeln des Profils (Farbprofil, Farbsystem, Konturlinien, Schmuckfarben …), so weit automatisch möglich | **immer**: sichtet Daten und Prüfergebnis, hakt die Checkliste ab | immer durch Mitarbeiter, ggf. Korrekturabzug an den Kunden |
| **Übernahme offener Daten** (Gestaltungs-/Korrekturservice) | keine Vorprüfung, nur Upload (offene Daten, Schriften, Bilder; auch ZIP) | – | **bearbeitet** die Daten (Status `in_work`), erzeugt das Druck-PDF als neue Version | Korrekturabzug an den Kunden durch Proba- **oder** Ordo-Mitarbeiter; Kunde gibt im Shop-Link oder Partnerportal frei |

- Die Option ist eine Mensura-Optionsgruppe (Preis dort). Proba liest den Wert aus der Konfiguration
  (`checkOption`: `none`, `check`, `takeover`) und ordnet je Wert ein Prüfprofil zu.
- Bei „Übernahme offener Daten“ sind zusätzlich **ZIP** und offene Formate (z. B. INDD, IDML, AI mit Verknüpfungen)
  erlaubt, ohne Schnellprüfung.

### 3.9 Fehlende Daten: Liefertermin und Erinnerungen (Q1)
- Lieferweg „später“ oder „anderer Weg“: Der Kunde kann bestellen. Im Checkout und in der Bestellbestätigung steht
  „Der Liefertermin gilt ab Eingang der Druckdaten“ mit dem Termin bei Eingang heute.
- Proba meldet `proba.artwork.awaiting` → Ordo setzt die Position auf **„Warten auf Druckdaten“**; das Partnerportal
  zeigt den Status mit Knopf „Druckdaten hochladen“.
- Kommen die Daten (Upload, Portal, Link oder vom Mitarbeiter zugeordneter Eingang), meldet Proba
  `proba.artwork.received` mit Zeitpunkt. Der Liefertermin wird ab diesem Zeitpunkt neu berechnet (Produktionszeit
  aus Mensura, Annahmeschluss), in Ordo, Bestellung und Partnerportal aktualisiert, und der Kunde bekommt den neuen Termin.
- **Erinnerung täglich** (Mail mit Upload-Link). Nach der **dritten** Erinnerung meldet Proba
  `proba.artwork.reminders_exhausted` → Ordo legt für den Kundenservice die Aufgabe „Kunden wegen Druckdaten
  kontaktieren“ an. Proba erinnert danach nicht mehr automatisch; der Kundenservice kann die Erinnerungen in Proba neu starten. Erinnert wird **nur an Werktagen** (Mo–Fr, Feiertage nach Shop-Einstellung) (Q16).

## 4. Datenmodell (Entwurf)

| Entity | Inhalt |
|---|---|
| `ld_proba_upload` | Upload vor der Bestellung: Kontext/Kunde, Datei, Prüfsumme, Größe, Typ, Schnellprüfung (JSON), Vorschau, gültig bis |
| `ld_proba_artwork` | je Bestellposition: Status (3.3), Lieferweg, externer Dienst/Hinweis, Daten-Option (`none`/`check`/`takeover`), aktuelle Version, Prüfprofil, Schneidkonturfarbe, Daten eingegangen am, Anzahl Erinnerungen, letzte Erinnerung |
| `ld_proba_artwork_file` | Version: Datei (privat bzw. extern), Prüfsumme, hochgeladen von (Kunde/Mitarbeiter/Link), Versionstatus, Schnellprüfung, Prüfbericht (JSON), Seiten, Aufteilung, Vorschaubilder |
| `ld_proba_acknowledgement` | Kundenfreigabe von Hinweisen (S9): Version, Regel, Wortlaut, Zeitpunkt, IP, Quelle (Shop, Link, Portal) |
| `ld_proba_check_item` | Checkliste je Version: Regel, Ergebnis, Wert, automatisch/manuell, wer, wann |
| `ld_proba_check_profile` | Prüfregeln je Kalkulation/Material/Daten-Option: Regel an/aus, Grenzwert, Schwere, **Beschnitt (mm)**, **immer manuell prüfen**, Konturnamen; Zuordnung über Kalkulations-/Material-ID (Q17, Q18) |
| `ld_proba_approval` | Korrekturabzug: Token, gültig bis, Ergebnis, Zeitpunkt, IP, Wortlaut, Kommentar |
| `ld_proba_handover` | Übergabe je Position und Version: Ziel (`opus`/`supplier`), Lieferant-ID, Weg, Dateien (Paket), Link-Token und gültig bis, Ergebnis, gesendet/abgerufen am, ersetzt durch |
| `ld_proba_message` | Kommunikation je Position: Richtung, Art (Fehlermeldung, Rückfrage, Freigabe, Notiz), Text, Mail-Bezug |
| `ld_proba_message_block` | Textbausteine für Fehlermeldungen (übersetzbar) |
| `ld_proba_log` | Protokoll aller Änderungen |

## 5. Fahrplan

| Stufe | Inhalt | Bereiche |
|---|---|---|
| 1 | Docker-Image mit freien Werkzeugen (Hauptsitzung, Ordner `docker/`), Datenmodell, Upload in Teilstücken, Lieferweg, **Schnellprüfung in PHP**, Upload im Warenkorb/Checkout, Erinnerung im Checkout | P, F |
| 2 | Upload und Vorschau im Konfigurator (pdf.js), Aufteilung mehrseitiger PDFs, Auswahl der Konturfarbe | F, P, Mensura |
| 3 | Arbeitsplatz: Eingang, Warteschlange, Akte, Checkliste, Fehlermeldung mit Link, Datei zuordnen | A, P |
| 4 | Tiefenprüfung je Prüfoption, Vorschauen für TIFF/PSD/EPS/AI, Kontur in der Vorschau | P |
| 5 | Korrekturabzug und Freigabe-Link, automatische Freigabe, Freigabe an Opus, **Bereitstellung an Lieferanten** (Paket, Auftragsblatt, Versand über LieferLotse, Download-Link), Datentausch in Produktion | P, A, F, Opus, LieferLotse |
| 6 | Partnerportal-Anbindung, Kundenkonto, Erinnerungsmails, Archiv extern (E4) | X, F, P |
| 7 | Heuristische Konturerkennung, ggf. PitStop Server oder callas pdfToolbox | P |

## 6. Entscheidungen (Details: `sw6-ordo/docs/KONZEPT.md` Abschnitt 11)

- Prüfwerkzeug: Open Source zuerst, manuelle Prüfung und Freigabe immer möglich; `PreflightEngineInterface`
  so schneiden, dass callas pdfToolbox später eingesetzt werden kann (E3).
- **Werkzeuge: erst freie Werkzeuge** (Ghostscript, qpdf, pdfcpu, ImageMagick) im Docker-Image und auf dem
  Produktionsserver; bis sie installiert sind, Schnellprüfung in reinem PHP. Kommerzielle Server-Werkzeuge erst
  später (Q12). PitStop Pro bleibt Werkzeug der manuellen Korrektur (2026-11-29, ersetzt Frage Q2).
- Formate: PDF bevorzugt, zusätzlich JPG, PNG, TIFF (E15), **erweitert um EPS, PSD, AI** (2026-11-29).
- Korrekturabzug: auf Kundenwunsch oder wenn die Datenprüfung es verlangt (E11).
- Fristen: **täglich** erinnern, nach drei Erinnerungen übernimmt der Kundenservice über Ordo; kein automatisches Storno (ersetzt E7, 2026-11-29).
- Archiv: Netzlaufwerk wie heute (E4).

### Entscheidungen vom 2026-11-29 (Fragenrunden)

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q1 | Bestellen ohne gewählten Lieferweg? | **Pflichtwahl** je Position; „später“ erlaubt. Liefertermin gilt ab Dateneingang, Ordo-Status „Warten auf Druckdaten“ (auch im Partnerportal, dort mit Upload), tägliche Erinnerung, nach drei Erinnerungen Kundenservice über Ordo (3.9) |
| Q2 | Werkzeuge | **freie Werkzeuge zuerst** (siehe oben) |
| Q3 | Datentausch in der Produktion | **Opus automatisch anhalten** bis zur Klärung; beim Lieferanten klärt der Mitarbeiter |
| Q4 | Dateigröße | **2 GB** im direkten Upload (Teilstücke) |
| Q5 | Prüfoptionen | Mensura-Option **„Daten“**: Kein Datencheck / Mit Datencheck / Übernahme offener Daten (3.8) |
| Q6 | Doppelseitig | Option **Farbigkeit** (4/0, 4/4) bestimmt die Seiten je Motiv; mit Motiven, Stück je Motiv und gelieferten Seiten prüfen, bei Unstimmigkeit warnen oder fragen (M5) |
| Q7 | Freigabe bei „alles ok“ | **automatisch freigeben, Übergabe per Klick**; später einstellbar |
| Q8 | Anderer Weg | **daten@lohndruckerei.eu**, einstellbar; WeTransfer / E-Mail / Download-Link / Sonstiges |
| Q9 | RGB | **Hinweis**, Kunde muss ihn **freigeben**; ebenso bei Auflösung unter 72 dpi bei richtigem Format (S9) |
| Q10 | Beschnitt | **je Material**: Platten 5 mm, Folien 2 mm, Banner/Planen 10 mm, Etiketten auf Rolle 3 mm; komplizierte Vorlagen (Roll-ups …) immer manuell |
| Q11 | Gestaltungs-/Korrekturservice | **ja**, das ist die Option „Übernahme offener Daten“ |
| Q12 | PitStop-Profile / PitStop Server | **später** |
| Q13 | Vollbild-Rahmen | **ins ld-admin-design** (gemeinsam für Ordo, Proba, Opus) |
| Q14 | Vorgaben je Lieferant | **im LieferLotse** |
| Q15 | Druckdaten an Lieferanten | **per Klick**, später automatisch je Lieferant |
| Q16 | Erinnerungen | **nur Werktage**; nach der Übergabe an den Kundenservice keine automatischen Erinnerungen mehr, der Kundenservice kann sie neu starten |
| Q17 | Pflicht-Sichtung (Roll-up u. Ä.) | **im Proba-Prüfprofil** („immer manuell prüfen“) |
| Q18 | Beschnitt je Material | **im Proba-Prüfprofil** (ohne Angabe 2 mm) |

### Entscheidungen vom 2026-11-30

Druckfreigabe des Korrekturabzugs (Store-API 0.5.1, `docs/contract/README.md` „Druckfreigabe“):

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q24 | Gültigkeit des Freigabe-Links | **14 Tage** (einstellbar, siehe Q21); Erinnerung wie bei fehlenden Daten (täglich, Werktage, Q16); Mitarbeiter kann neu senden. **Zuschnitt** (Benutzer, 2026-11-30): nach der dritten Erinnerung an den Kundenservice über Ordo; läuft der Link ab, Ereignis und Aufgabe im Arbeitsplatz, Status bleibt `awaiting_approval`; eigene Ereignisse `proba.artwork.approval_reminded`, `.approval_reminders_exhausted`, `.approval_expired` (`docs/contract/README.md` „Erinnerung an offene Druckfreigaben“) |
| Q25 | Status nach „Ändern“ | nur **mit Kommentar**; zurück nach `manual_review`, bei „Übernahme offener Daten“ nach `in_work`; Ereignis `proba.artwork.approval_declined` |
| Q26 | Name des Freigebenden | **optional**, vorbelegt mit dem Namen aus der Bestellung; Zeitpunkt, IP und Version sind der Nachweis |
| Q27 | Teilfreigabe einzelner Seiten | **nein**, immer der ganze Korrekturabzug |

Übergabe an Produktion und Lieferanten (`docs/contract/uebergabe.md` 1.0, freigegeben, Abschnitt 8; abgestimmt mit
Ordo, LieferLotse und Opus):

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q19 | Ziel je Position | je Material **mehrere Lieferanten mit einem Standard**, gepflegt im **LieferLotse**; interne Produktion ist der Lieferant **„INTERN“**; Umleitung wählt der Mitarbeiter **in Ordo**, Proba übernimmt das Ziel |
| Q20 | Rechte | **zwei Rechte**: Freigeben `ld_proba.editor`, Übergeben `ld_proba.release` |
| Q21 | Gültigkeit der Links, Archiv | Dauer **einstellbar** (Lieferant und Kunde getrennt, Vorgabe 14 Tage); Druckdaten-**Archiv als Modul „Ordo Archiv“** in Ordo, für Ordo, Proba, Opus und die Leitung **immer** zugänglich (ersetzt E4 „Netzlaufwerk“ als Ablageort, sobald umgesetzt) |
| Q22 | Automatische Übergabe | **erst per Klick**, später optional automatisch |
| Q23 | Auftragsblatt | **Shopware-Dokument**, vom Benutzer anpassbar |
| — | Weg zum Lieferanten | **wählbar**: Schnittstelle `artwork_out` im LieferLotse (Link, FTP/SFTP, Portal …), je Schnittstelle Dateien oder nur Link |
| — | Aufbewahrung im Archiv | in Ordo frei einstellbar je Art, auch unbegrenzt, ab Auftragsabschluss, Aufträge ausnehmbar |
| Q28 | Auslöser für die interne Produktion | Ereignis `proba.artwork.released` |
| Q29 | Woher liest Opus die Dateien? | aus dem **Ordo Archiv**, ohne Ordo aus Proba |
| Q30 | Auftragsblatt bzw. Laufzettel | **intern: Laufzettel aus Opus** (Station, Maschine, Route), Proba-Auftragsblatt als Anhang; **Lieferant: Proba-Auftragsblatt mit Liefertermin und Versandart**; im Fuß des Blatts steht keine eigene Bankverbindung, weil es an Lieferanten geht (W-13, 23.12.) |
| Q31 | Datentausch nur über Klärung | **ab Produktionsstart** (`opus.job.started`) |
| Q32 | Station „Datenprüfung“ in Opus | bei Übergabe aus Proba **automatisch erledigt** |
| Q33 | Material ohne Lieferanten im LieferLotse | **keine Übergabe**, auch nicht an INTERN; Hinweis „Lieferanten am Material im LieferLotse pflegen“ (Admin-API 0.2 `destination.reason = no_supplier`) |
| Q34 | Kundenservice-Fälle, solange Ordo keine Aufgabenliste hat | **Proba zeigt sie selbst**: nach drei Erinnerungen (fehlende Daten, Druckfreigabe) und bei abgelaufenem Freigabe-Link ganz oben in Eingang bzw. Ausgang (urgency `customer_service`) mit eigenem Zähler und Ampel; erledigt bei Dateneingang, Freigabe, Neustart der Erinnerungen oder neuem Link (Admin-API 0.5). Später nicht doppelt als Ordo-Aufgabe |
| Q35 | Kundenkonto für Gäste | **nein**, Gäste nur über die Mail-Links (Store-API 0.7, `docs/contract/README.md` „Kundenkonto“) |
| Q36 | Welche Bestellungen im Konto | **alle**; Upload nur, solange die Bestellung nicht storniert oder abgeschlossen ist |
| Q37 | Freigabe im Konto | über `decideForLineItem`; der Mail-Link steht danach auf „entschieden“ |
| Q38 | Rückfrage im Konto beantworten | **ja, seit 21.12.** (Benutzer: „Feld jetzt bauen“): Antwortfeld im Konto, Store-API 0.9.9 `POST …/account/line-item/{id}/reply`; Akte zurück in die Prüfung; E-Mail an daten@ bleibt Ausweg |
| Q39 | Dringendste Aktion je Position | Freigabe vor Upload vor Rückfrage |
| Q40 | Dateien zum Herunterladen | **nur die aktuelle** Datei |

### Entscheidungen vom 2026-12-03 (Fragenkatalog)

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q41 | Übergabe-Ziel bei Testpositionen (F10) | **fest INTERN**, gesetzt von **Ordo** bei der Zuteilung (Quelle `manual`, Grund „Testposition“); Testposition = Kunden-Mail auf `@example.com` oder `@example.test`; Proba übernimmt das Ziel unverändert |
| Q42 | MIME-Typ fehlender Uploads | **Proba leitet ihn ab**, aus der erkannten Dateiart (Tabelle wie `HandoverService::MIME`), beim Upload und beim Ausliefern |
| Q43 | Server-Vorschaubilder mit Ghostscript (F6) | **nein**: Vorschau wird im Browser erzeugt und in reduzierter Auflösung dargestellt, damit große Dateien keine Probleme machen; **keine** dauerhaft gespeicherten Vorschaubilder auf dem Server |
| Q44 | Store-API-Routen für Partnerportal und Konto (F7) | **Proba liefert die Routen**, das Partnerportal nutzt sie mit |
| Q45 | Hinweis in der Bestellübersicht ohne Handlungsbedarf (F5) | **ja**, nach der Rückfrage (3. Runde): Die Übersicht zeigt den Proba-Stand auch ohne Handlungsbedarf, **sichtbar, nicht grau** (Store-API 0.7.1 `summary.status`). Vorläufig mit den Proba-Ständen; der Benutzer wünscht ein **übergreifendes Statusmodell** (Ordo/Proba/Opus/Versand, für Kunde, Partnerportal, Ordo und Chefansicht, kundensichtbar und intern, editierbar, per Event oder manuell). Den Vorschlag macht **Ordo**; Proba liefert seine Stände und Events zu und passt die Anzeige danach an |
| Q46 | Fehlerformat `meta.parameters` | beim nächsten Vertragsschritt **vereinheitlichen** (`{}` statt `[]`) |
| — | Arbeitsplatz B8 | Sitzung „Proba Arbeitsplatz“ erst **nach** dem Übergabe-Ziel (Q41) und dem Übergabe-Test |
| — | Kundenkonto im Browser (F8) | vom Benutzer durchgeklickt, **erledigt** |
| Q47 | Kundenservice-Fälle (Q34) doppelt, seit Ordo eine Aufgabenliste hat | **mit Ordo blendet Proba die eigene Kundenservice-Ampel aus** (Ordo-Aufgabe bei `reminders_exhausted`/`approval_reminders_exhausted`); abgelaufene Freigabe-Links bleiben in Proba, weil Ordo dafür keine Aufgabe anlegt; ohne Ordo bleibt sie wie in Q34; danach B9 Prüfprofile |
| Q48 | `manualItems` im Prüfprofil (feste Punkte der Checkliste, vgl. Q17) | **ja** (3. Runde): Der Kern baut daraus Checklisten-Punkte (`manual.<Hash>`, immer vom Mitarbeiter abzuhaken, nur intern), danach werden sie im Arbeitsplatz pflegbar |
| — | Kasse „Kommt auf anderem Weg“ | Mensura prüft beim nächsten Shop-Test mit gewähltem Dienst nach; Proba behebt es, falls es ein Fehler ist |
| Q49 | Druckdaten beim Nachbestellen (Partnerportal `reorder.placed`, Wahl `reuse`/`new`) | **a** (4. Runde): Proba übernimmt die zuletzt freigegebene Version; gleiches Format/Material → direkt `approved`, sonst `manual_review`. Die alte Datei hängt **mit Dateinamen** an der neuen Position, sichtbar für Kunde und Mitarbeiter; deutlicher Hinweis „Nachbestellung, Druckdaten übernommen aus Bestellung …“ in Proba (Akte, Listen, Kundenkonto) und Ordo; Ereignis `proba.artwork.reused` für alle Arbeitsplätze (mit Ordo abgestimmt). Die Übergabe an die Produktion bleibt ein Klick des Mitarbeiters, nichts geht unbemerkt weiter |
| Q50 | Zurück zur Prüfung aus der Produktion (Opus 0.8 „Umleiten“, `toDataCheck`) | **a** (2026-12-04): Meldet Opus „Daten fehlerhaft“, setzt Proba die übergebene Position auf `manual_review` (nur bei aktueller Version, je Meldung einmal), zeigt „Zurück aus der Produktion (Station): Grund“ in Akte und Listen und protokolliert. Der Kunde erfährt nichts automatisch; der Mitarbeiter entscheidet (Fehlermeldung, selbst korrigieren, wieder freigeben) |
| Q51 | Zahlungstor bei Vorkasse (Ordo E30, Benutzer ordo-14 a, 2026-12-05) | Prüfung erst nach Zahlungseingang oder Freigabe der ganzen Bestellung in Ordo. Kennzeichen `paymentHold` statt eigenem Status, Position nur im Eingang; Schnellprüfung und Upload laufen weiter; Rücknahme nur ohne begonnene Prüfung (Admin-API 0.12, INTEGRATION.md 5.) |
| — | Offene feste Checklisten-Punkte beim Freigeben | **nur auffallen lassen** (wie heute, „Checkliste: 1 offen“), keine Sperre |
| — | Bestellübersicht im Kundenkonto (F5) | vom Benutzer angesehen, **erledigt** |

## 7. Offene Fragen

| Nr. | Frage | Vorschlag |
|---|---|---|


Neue Fragen bekommen fortlaufende Nummern ab Q49.
