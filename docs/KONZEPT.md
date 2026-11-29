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
                         ├─ später  ──► Erinnerungen (2 und 5 Werktage)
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
| U4 | **Lieferweg je Position** ist eine bewusste Wahl des Kunden: `upload` (Datei hochgeladen), `later` (lade ich später hoch), `external` (kommt per WeTransfer, Mail oder anderem Dienst; Dienst und Hinweis angeben). So wissen wir, dass Daten auf anderem Weg kommen | F, P |
| U5 | Hinweis auf den anderen Weg, wenn der Kunde nicht hochladen will oder die Datei zu groß ist (über der Grenze automatisch vorgeschlagen), mit Mailadresse und Bestellnummer/Referenz zum Angeben | F |
| U6 | **Erinnerung**, wenn der Upload fehlt: im Warenkorb und auf der Bestellbestätigungsseite (Hinweis je Position) sowie nach der Bestellung per Mail (2 und 5 Werktage, E7; kein automatisches Storno) | F, P |
| U7 | Große Dateien: Upload in **Teilstücken** mit Fortschrittsanzeige, Abbrechen und Wiederaufnehmen | F, P |
| U8 | **Neue Daten senden**, solange die Position nicht an die Produktion übergeben ist. Die neue Version ersetzt die alte sofort; Prüfaufgaben zur alten Version werden geschlossen, der Arbeitsplatz zeigt nur die aktuelle (siehe 3.3) | F, P, A |
| U9 | Ist die Position schon in der Produktion: Kunde kann nur einen **Datentausch anfragen**; Mitarbeiter klärt mit Opus (siehe 3.4) | F, A, X |

### 2.2 Schnellprüfung direkt nach dem Upload

Läuft sofort (Ziel unter 3 Sekunden) und zeigt dem Kunden ein Ergebnis je Prüfpunkt (`ok`, `warning`, `error`,
`not_checked`) mit verständlichem Text und Vorschlag. Details: [PRUEFREGELN.md](PRUEFREGELN.md) Abschnitt 2.

| Nr. | Anforderung | Bereich |
|---|---|---|
| S1 | Dateityp und Lesbarkeit (beschädigt, passwortgeschützt) | P |
| S2 | **Format** gegen das im Konfigurator gewählte Endformat (Breite × Höhe, auch gedreht), Seitenverhältnis | P, F |
| S3 | **Beschnitt** (z. B. 2 mm umlaufend, je Kalkulation einstellbar) – aus TrimBox/BleedBox bzw. Dokumentgröße | P |
| S4 | **Farbsystem** CMYK oder RGB (RGB = Hinweis, kein Fehler, wenn das Prüfprofil es erlaubt) | P |
| S5 | **Auflösung** bei Bilddaten im Endformat (effektive dpi) | P |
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
| M5 | Offen: doppelseitiger Druck (Vorder-/Rückseite = 2 Seiten je Motiv), siehe Frage Q6 | – |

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
| T2 | **Prüfoptionen** (z. B. Datencheck Basis / Profi, gewählt im Konfigurator als Mensura-Option) bestimmen, welche Regeln laufen: Schmuckfarben, eingebettetes Farbprofil, Konturlinien, Mindest-Strichstärke, Stegbreiten, Winkel, Schriften, Transparenzen, Gesamtfarbauftrag … | P |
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
| K3 | **Automatische Freigabe**, wenn alle Prüfungen ok sind und kein Korrekturabzug verlangt ist; dann Weitergabe an die Produktion (oder Warten auf Mitarbeiter, siehe Frage Q7) | P |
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
| `missing` | noch keine Daten, Lieferweg „später“ | Daten fehlen |
| `external_pending` | Daten kommen auf anderem Weg | Daten angekündigt |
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

### 3.4 Datentausch während der Produktion (Vorschlag, offen: Q3)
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
- Die PitStop-Prüfprofile (`.ppp`) der Lohndruckerei sind die fachliche Vorlage für die Regeln in
  [PRUEFREGELN.md](PRUEFREGELN.md). Kommt später PitStop Server, laufen dieselben Profile automatisch.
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
- Benutzer mit nur Proba-Rechten leitet die Administration von jeder anderen Seite auf den Arbeitsplatz
  (Workspace-Guard wie Ordo); Daten schützt der Server.
- Bedienregeln wie Ordo (`sw6-ordo/docs/KONZEPT.md` Abschnitt 7): Aufgabenliste statt Menüs, eine Hauptaktion je
  Ansicht, Erklärkarte je Bereich, Hilfetext mit Praxisbeispiel, Bestätigung bzw. „Rückgängig“, nie nur Farbe.
- Vorschlag (Q13): Vollbild-Rahmen und Workspace-Guard nicht zweimal bauen, sondern aus Ordo in `ld-admin-design`
  übernehmen, damit Ordo, Proba und Opus denselben Rahmen nutzen.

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

## 4. Datenmodell (Entwurf)

| Entity | Inhalt |
|---|---|
| `ld_proba_upload` | Upload vor der Bestellung: Kontext/Kunde, Datei, Prüfsumme, Größe, Typ, Schnellprüfung (JSON), Vorschau, gültig bis |
| `ld_proba_artwork` | je Bestellposition: Status (3.3), Lieferweg, externer Dienst/Hinweis, aktuelle Version, Prüfprofil, Schneidkonturfarbe |
| `ld_proba_artwork_file` | Version: Datei (privat bzw. extern), Prüfsumme, hochgeladen von (Kunde/Mitarbeiter/Link), Versionstatus, Schnellprüfung, Prüfbericht (JSON), Seiten, Aufteilung, Vorschaubilder |
| `ld_proba_check_item` | Checkliste je Version: Regel, Ergebnis, Wert, automatisch/manuell, wer, wann |
| `ld_proba_check_profile` | Prüfregeln je Kalkulation/Material/Prüfoption: Regel an/aus, Grenzwert, Schwere |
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
- Fristen: Erinnerungen nach 2 und 5 Werktagen, kein automatisches Storno (E7).
- Archiv: Netzlaufwerk wie heute (E4).

## 7. Offene Fragen

Bis zur Antwort gilt der **Vorschlag** (fett), damit die Arbeit weitergehen kann.

| Nr. | Frage | Vorschlag |
|---|---|---|
| Q1 | Darf ohne gewählten Lieferweg bestellt werden? | **Pflichtwahl je Position** (Upload / später / anderer Weg); „später“ löst die Erinnerungen aus |
| Q3 | Datentausch während der Produktion: Opus automatisch anhalten oder nur Rückfrage? | **Automatisch anhalten** bis zur Klärung durch den Proba-Mitarbeiter |
| Q4 | Höchste Dateigröße beim direkten Upload? | **500 MB** in Teilstücken; darüber Hinweis auf den anderen Weg |
| Q5 | Welche Prüfoptionen gibt es für den Kunden, und kosten sie extra (Mensura-Optionsgruppe)? | **Datencheck Basis** (inklusive: Schnellprüfung + Format/Beschnitt/Farbraum/Auflösung) und **Datencheck Profi** (Aufpreis: alle Regeln + Korrekturabzug) |
| Q6 | Doppelseitiger Druck: wie zählen Seiten (Vorder-/Rückseite)? | **Mensura liefert „Seiten je Motiv“** (1 oder 2); Proba teilt die Seitenzahl dadurch |
| Q7 | Automatische Freigabe bei „alles ok“ direkt an die Produktion oder immer Mitarbeiter-Klick? | **Automatisch freigeben, Übergabe an Opus durch Mitarbeiter** (kurze Kontrolle), später pro Prüfprofil einstellbar |
| Q8 | Welche Mailadresse und welche Dienste beim „anderen Weg“ (WeTransfer, Mail, Dropbox, …)? | **druckdaten@…** (Adresse festlegen) und Auswahl WeTransfer / Mail / Link (Dropbox, Google Drive) / Sonstiges |
| Q9 | RGB-Daten: Hinweis, Warnung oder automatische Umwandlung? | **Hinweis an den Kunden** („Farben können abweichen“), Umwandlung erst mit Server-Werkzeugen und nur nach Prüfprofil |
| Q10 | Beschnitt: überall 2 mm oder je Material/Kalkulation unterschiedlich? | **Je Kalkulation einstellbar**, Standard 2 mm |
| Q11 | Gestaltungs-/Korrekturservice durch die Lohndruckerei (kostenpflichtige Option)? | offen |
| Q13 | Vollbild-Rahmen und Workspace-Guard aus Ordo ins gemeinsame `ld-admin-design` verschieben (für Ordo, Proba, Opus)? | **Ja**, Abstimmung mit der Ordo-Sitzung; bis dahin baut Proba nach demselben Muster |
| Q14 | Vorgaben je Lieferant (Dateibenennung, PDF/X, Beschnitt, Kontur separat, ein PDF je Motiv): wo pflegen? Habt ihr heute schon solche Vorgaben je Lieferant? | **Im LieferLotse** am Lieferanten (Stammdaten) bzw. an der Schnittstelle `artwork_out`; Proba liest sie. Standard: ein PDF je Motiv, mit Beschnitt, Kontur in derselben Datei |
| Q15 | Druckdaten an Lieferanten automatisch bei Freigabe senden oder immer per Mitarbeiter-Klick? | **Mitarbeiter-Klick** zum Start; automatisch später je Lieferant einschaltbar |
| Q12 | Späterer automatischer Ausbau: PitStop Server (gleiche Profile wie PitStop Pro) statt callas? Welche PitStop-Profile nutzt ihr heute? | **PitStop Server prüfen** (Angebot beim Händler), Profile als Vorlage für die Regeln exportieren |
