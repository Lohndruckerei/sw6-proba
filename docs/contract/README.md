# Vertrag Prüfung ↔ Frontend und Arbeitsplatz (Proba)

Das Backend (Sitzung „Proba Prüfung“) und das Frontend (Sitzung „Proba Frontend“, später auch das Partnerportal)
reden **nur** über die hier beschriebene Store-API und das Payload `ldProba` miteinander. Solange beide Seiten diesen
Vertrag erfüllen, können sie unabhängig entwickelt werden. Vertragsänderungen gehen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann wird umgesetzt. Nur erweitern, nie brechen.

Stand: 2026-11-30 · Store-API **0.4.1** (Aufteilung bei 4/4 je Motiv über die Vorderseiten; Ersatzfarbe der Volltonfarben): 0.2 für Stufe 1–2 und 0.3 (Link „Neue Daten hochladen“, eine Datei je Position,
ZIP in `formats`) sind umgesetzt; 0.4 ergänzt `distribution`/`answers` beim `attach` und den Sicherheitsabstand `safetyMm`. · Admin-API **0.1** für
Stufe 3 (Arbeitsplatz: Eingang, Warteschlange, Akte, Checkliste, Fehlermeldung, Datei zuordnen) ist umgesetzt;
**0.2** (Stufe 5, Übergabe): approve, release, resend, Akte mit `destination` und `handovers` (Umsetzung Prüfung auf
`pruefung/uebergabe`, Arbeitsplatz offen).
Store-API **0.5.1 (freigegeben 2026-11-30, noch nicht umgesetzt; 0.5.1 klärt `acknowledgements` beim Ablehnen mit neuer Datei)**: Korrekturabzug zur Druckfreigabe über einen Link ohne Login
(K2, Stufe 5), siehe Abschnitt „Druckfreigabe“ unten. Store-API **0.7 (freigegeben 2026-12-01, noch nicht umgesetzt)**:
Druckdaten im Kundenkonto (U8, U9, Stufe 6), siehe Abschnitt „Kundenkonto“ unten.

**Entwurf 2026-12-06: Store-API 0.9 / Admin-API 0.13 / Übergabe 1.8** – Dateinamen nach dem gemeinsamen Nummernschema
(`270001 - 1-2`, `_a`, `FG_`), Versionsliste im Kundenkonto (`versions[]`), mehrere Dateien je Position (zusammengeführt,
`parts`), Zeitpunkte je Version für Auswertungen, Mensura-Feld `print`. Beispielfall
`fixtures/account/versionen-mehrere-dateien.json`. Umgesetzt seit 2026-12-08 (main c922df4).

**Entwurf 2026-12-20: Store-API 0.9.4** (Benutzer, Testtag) – `suggestion` am Prüfpunkt `format.size` und DOM-Ereignis `ldProba:adoptFormat` (Endformat aus Datei übernehmen), siehe store-api.yaml 0.9.4; wartet auf Zustimmung Mensura und Freigabe.

**Entwurf 2026-12-20: Store-API 0.9.6** (Benutzer „Ja, vor dem Test“, F1) – Upload-Antwort `cutLines`: Linien der Schneidlinienfarbe für die Vorschau (mm, Ursprung links oben am Endformat), siehe store-api.yaml 0.9.6; wartet auf Freigabe.

**Entwurf 2026-12-21 (2): Store-API 0.9.9** (Volltest 2, V-5, Entscheidung des Benutzers „Feld jetzt bauen“, nur ergänzend). Neue Route `POST /ld-proba/account/line-item/{orderLineItemId}/reply` (Body `text`, `currentVersionId`; Antwort wie `attach` der neue Stand der Position) und Fehlercode `PROBA__NO_QUESTION_OPEN` (409). Der Kunde antwortet auf eine Rückfrage (`nextAction: answer`) im Konto; die Akte geht zurück in die Prüfung, `contactEmail` bleibt als Ausweg. Im Portal gilt dieselbe Route über dessen Präfix (Recht zum Hochladen); neue Felder gibt es nicht. Betroffen: Partnerportal (optional, Antwortfeld), Theme nicht.

**Entwurf 2026-12-21: Store-API 0.9.8 / Admin-API 0.14.2** (Gesamttest 20.12., G-24/G-25, nur ergänzend). Store-API: `PATCH …/cart/line-item/{id}/artwork` nimmt in `acknowledgements` auch den Schlüssel `format.size` an (der Kunde hat „Angegebenes Format beibehalten“ gewählt); Proba hält das als Kundenbestätigung fest und zeigt es in der Akte. Admin-API: `approval` der Akte trägt zusätzlich `comment` (Wunschtext bzw. Anmerkung des Kunden) und `decidedBy` (Name), damit der Änderungswunsch auf der Karte Korrekturabzug steht.

**Entwurf 2026-12-20: Store-API 0.9.7 / Admin-API 0.14.1** (Prüftest) – dritter Knopf „hochskalieren“, `image.resolution` bei PDF, Standardnamen der Schneidlinie, `cut.count` bei Fläche; Akte `checkProfile`; siehe store-api.yaml 0.9.7, admin-api.yaml 0.14.1; wartet auf Freigabe.

**Entwurf 2026-12-20: Store-API 0.9.5** (Benutzer, Vorschlag F2) – `POST /ld-proba/template` liefert die Druckvorlage als PDF (Endformat, Beschnitt, Sicherheitsrand, CutContour bei Kontur), siehe store-api.yaml 0.9.5; wartet auf Freigabe.

**Nachtrag 2026-12-08: Store-API 0.9.1** (p32-1 a) – Fehlerliste um `PROBA__ARTWORK_NOT_REQUIRED` ergänzt (422 beim
Anhängen an eine Position ohne Druck, `state: not_required`); kein neues Verhalten.

**Nachtrag 2026-12-09: Store-API 0.9.2** (Benutzer, Partnerportal Stufe 4c) – Kollegen im Firmenkonto: Bestellungen des
Firmenkontos zählen für Liste, Druckdaten, Upload-Start, `attach` und Datei ansehen als eigene, wenn das Portal aktiv ist
(Dienst `ld_partnerportal.customer_scope`). Freigaben über die Store-API bleiben beim Besteller. Ohne Portal unverändert.

## Übergabe an Produktion und Lieferanten (Stufe 5)
**1.4, freigegeben 2026-11-30, noch nicht umgesetzt**: [uebergabe.md](uebergabe.md) – Freigeben, Übergeben, Ziel aus
Ordo bzw. LieferLotse (Lieferant „INTERN“), Paket mit Auftragsblatt und Download-Link, Wege über Opus und LieferLotse,
Ordo Archiv, Datenmodell `ld_proba_handover`, Ereignisse, Entscheidungen Q19–Q32. Die Admin-API-Routen daraus kommen
mit der Umsetzung als admin-api 0.2.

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
| `fixtures/admin/` | Zähler, Liste „Prüfung“, Akte vor/nach Mitarbeiter-Korrektur, Fehlermeldung, Textbausteine, Konflikt (veraltete Version), Akte mit Tiefenprüfung (`artwork-deep-check.json`, 0.8: Schrift nicht eingebettet, kein Ausgabeprofil, Gesamtfarbauftrag noch offen), Nachbestellung mit übernommenen Druckdaten (`artwork-reuse.json`, 0.10: `reuse` mit geändertem Material, Version mit Quelle `reorder`, Protokoll `artwork.reused`), Rückmeldung aus der Produktion (`artwork-production-return.json`, 0.11: `productionReturn` aus Opus „Laminieren“, Status zurück auf `manual_review`, Protokoll `artwork.production_returned`) |

| Datei | Inhalt |
|---|---|
| `store-api.yaml` | OpenAPI-Beschreibung der Routen |
| `schema/options.schema.json` | Einstellungen: Formate, Größen, andere Lieferwege, Konturnamen |
| `schema/upload.schema.json` | Upload mit Schnellprüfung (Seiten, Boxen, Farbraum, Volltonfarben, Kontur, Vorschau, Aufteilungsvorschlag) |
| `schema/quick-check.schema.json` | Schnellprüfung mehrerer Uploads gegen neue Sollwerte (Konfigurator) |
| `schema/line-item-artwork.schema.json` | Payload `ldProba` einer Position (Lieferweg, Uploads, externer Weg, Aufteilung, Konturfarbe) |
| `schema/cart-artwork.schema.json` | Stand aller Warenkorbpositionen, `canOrder` |
| `schema/artwork-link.schema.json` | Link „Neue Daten hochladen“ aus der Fehlermeldung (0.3) |
| `schema/account-artwork.schema.json` | Druckdaten im Kundenkonto: je Position Status, nächste Aktion, Nachricht, aktuelle Datei, Datentausch; Kurzstand je Bestellung (0.7) |
| `schema/approval.schema.json` | Korrekturabzug zur Druckfreigabe: Version, Vorschau, was gedruckt wird, Hinweise, Wortlaut, Entscheidung (0.5); `customerName` zum Vorbelegen des Namens (0.5.2 Entwurf) |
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
| `fixtures/upload/pdf-bohrungen-4.json` | ab 0.8: PDF mit Volltonfarbe „Bohrung“, 4 Bohrungen Ø 5 mm gezählt (`contours.hole`) |
| `fixtures/upload/jpg-aufloesung-gering.json` | Banner-Foto mit 30 dpi und RGB: Hinweise mit Kundenfreigabe; 10 mm Beschnitt wird ergänzt |
| `fixtures/upload/pdf-4-4-nur-vorderseite.json` | Flyer 4/4 gewählt, aber nur 1 Seite → Frage an den Kunden (`mode: ask`) |
| `fixtures/upload/zip-uebernahme-offener-daten.json` | „Übernahme offener Daten“: ZIP ohne Vorprüfung |
| `fixtures/upload/eps-ohne-vorschau.json` | EPS: nur Kopfdaten prüfbar, keine Vorschau (`not_checked`) |
| `fixtures/quick-check/format-geaendert.json` | Kunde ändert nach dem Upload das Format im Konfigurator |
| `fixtures/cart/zwei-positionen-eine-offen.json` | Warenkorb: eine Position fertig, eine ohne Lieferweg (`canOrder: false`), Zubehör ohne Druck |
| `fixtures/link/fehlermeldung-offen.json` | Link aus der Fehlermeldung: Beschnitt fehlt, Upload möglich (0.3) |
| `fixtures/link/datentausch.json` | Link nach der Übergabe (`exchange: true`): neue Datei wird zur Anfrage zum Datentausch (0.6); aus dem Shop-Test, anonymisiert |
| `fixtures/account/bestellung-gemischt.json` | Kundenkonto, eine Bestellung mit sechs Positionen: Daten fehlen, Fehlermeldung, Freigabe offen, in Prüfung, übergeben mit abgelehntem Datentausch, Rückfrage (0.7) |
| `fixtures/account/uebersicht.json` | Kundenkonto, Kurzstand für die Bestellübersicht (0.7) |
| `fixtures/account/attach-datentausch.json` | Kundenkonto, neue Datei nach der Übergabe → offene Anfrage zum Datentausch (0.7) |
| `fixtures/cart/hinweis-freigabe-offen-und-spaeter.json` | Hinweis zur Auflösung noch nicht bestätigt (`canOrder: false`), zweite Position „später“ mit Liefertermin-Hinweis |
| `fixtures/approval/offen.json` | Korrekturabzug V2 nach „Übernahme offener Daten“ (Flyer 4/4, PDF), Freigabe möglich; Vorschau nur im Browser über pdf.js (`server: false`) (0.5) |
| `fixtures/approval/offen-mit-hinweis.json` | Korrekturabzug auf Kundenwunsch, Banner-JPG mit 30 dpi und RGB: zwei Hinweise müssen mit bestätigt werden; Vorschau direkt im Browser (0.5) |
| `fixtures/approval/freigegeben.json` | schon freigegeben (Seite zeigt Ergebnis) (0.5) |
| `fixtures/approval/abgelehnt-mit-neuen-daten.json` | abgelehnt, neue Datei mitgeschickt (0.5) |
| `fixtures/approval/abgelaufen.json` | Link abgelaufen (Seite zeigt Kontakt) (0.5) |
| `fixtures/approval/ueberholt.json` | neuerer Korrekturabzug vorhanden (0.5) |

## Kundenkonto (Store-API 0.7, freigegeben 2026-12-01, Umsetzung offen)

Im Shopware-Konto sieht der angemeldete Kunde zu jeder Bestellung den Stand seiner Druckdaten, kann neue Daten senden
(U8) oder nach der Übergabe einen Datentausch anfragen (U9) und einen offenen Korrekturabzug freigeben. Die Routen
`/ld-proba/account/…` gibt es wie alle anderen als Storefront-Route (Sitzung) und als Store-API (Partnerportal, mit
Kontext-Token des Kunden).

| Route | Inhalt |
|---|---|
| `GET /ld-proba/account/artwork?orderIds[]=…` | Kurzstand je Bestellung für die Bestellübersicht (Zahl offener Positionen, dringendste Aktion) |
| `GET /ld-proba/account/order/{orderId}/artwork` | je Position: Status, nächste Aktion, offene Nachricht, aktuelle Datei, Datentausch, Sollwerte |
| `GET …/line-item/{orderLineItemId}/file` | aktuelle Datei herunterladen bzw. Vorschau |
| `POST …/line-item/{orderLineItemId}/attach` | neue Daten (Upload mit Target `orderLineItemId`) bzw. Anfrage zum Datentausch |
| `GET …/line-item/{orderLineItemId}/approval` (+ `/file`, `/decide`) | offener Korrekturabzug und Entscheidung wie über den Mail-Link |

Was dafür zu bauen ist:
- **Prüfung**: Routen (nur eigene Bestellungen, angemeldet), `ArtworkAccountService` (Stand je Bestellung aus
  `ArtworkStatusProvider`), Target `orderLineItemId`, attach über denselben Weg wie `artwork-link/attach` mit
  `currentVersionId` (409 `PROBA__VERSION_OUTDATED`), Freigabe über `ApprovalService::decideForLineItem()` (Quelle
  Kundenkonto, Mail-Link danach `decided`). Uploads aus dem Konto als Quelle `customer`, im Protokoll channel
  `account` („Kunde im Konto“). Nur Kundensicht: keine EK/Marge, keine internen Notizen, keine Checkliste, keine
  Tiefenprüfung, Mitarbeiter nur mit Vornamen.
- **Frontend**: Kennzeichnung in der Bestellübersicht des Kontos („Druckdaten fehlen“, „Freigabe offen“), Abschnitt
  „Druckdaten“ in den Bestelldetails je Position, Upload-Baustein mit Ziel `orderLineItemId`, Freigabe wie die
  Freigabeseite (Komponenten der Seite wiederverwendet). Einbau über Twig-Blöcke der Shopware-Kontoseiten.
- **Arbeitsplatz**: nichts Neues; Quelle „Kundenkonto“ im Protokoll anzeigen.

Neue Daten im Konto je Status (feste Tabelle, auch in `store-api.yaml`):

| Status | `canUpload` | `exchange` | `uploadBlockedReason` | `nextAction` |
|---|---|---|---|---|
| `missing`, `external_pending`, `customer_action` | true | false | – | `upload` |
| `question` | true | false | – | `answer` (Antwort per Mail an `contactEmail`, Q38) |
| `checking`, `manual_review` | true | false | – | – |
| `approved` | true (Freigabe verfällt, neue Prüfung) | false | – | – |
| `released`, `exchange_requested` | true (Anfrage zum Datentausch) | true | – | – |
| `in_work` | false | false | `in_work` | – |
| `awaiting_approval` | false (neue Datei nur über „Ändern“ in der Freigabe) | false | `awaiting_approval` | `approve` |
| `cancelled` (Position storniert, ab 0.9.3) | false | false | `order_closed` | – |
| Bestellung storniert oder abgeschlossen | false | – | `order_closed` | – |

Fehlercodes: 401 ohne Anmeldung, 404 `PROBA__ORDER_NOT_FOUND` (fremd, unbekannt, Gast), 404 `PROBA__LINE_ITEM_NOT_FOUND`
(Position unbekannt oder ohne Druck), 409 `PROBA__UPLOAD_NOT_ALLOWED` (mit `uploadBlockedReason`), 409
`PROBA__VERSION_OUTDATED`, 404 `PROBA__APPROVAL_NOT_OPEN`; bei der Freigabe dieselben Codes wie über den Mail-Link.

Fragen zum Entwurf (ab Q35). **Entschieden am 2026-12-01** (Benutzer, Prüfung einverstanden): alle wie vorgeschlagen.

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q35 | Gastbestellungen | Gäste haben kein Konto: für sie bleiben die Links aus den Mails (Fehlermeldung, Erinnerung, Druckfreigabe) |
| Q36 | Welche Bestellungen zeigen Druckdaten? | alle Bestellungen des Kunden; neue Daten nur, solange die Bestellung nicht storniert oder abgeschlossen ist (sonst `canUpload: false`) |
| Q37 | Freigabe im Konto | eigene Routen je Position (der Mail-Link ist nur als Hash gespeichert); eine Entscheidung im Konto entscheidet auch den Mail-Link |
| Q38 | Rückfrage im Konto beantworten | vorerst nicht: Text und Kontakt anzeigen, Antwort per Mail; eigene Route später, wenn der Arbeitsplatz Antworten zeigt |
| Q39 | Reihenfolge der dringendsten Aktion in der Übersicht | Freigabe vor Daten hochladen vor Rückfrage, weil eine offene Freigabe den Druck am längsten aufhält |
| Q40 | Datei im Konto herunterladen | ja, die aktuelle Version der eigenen Position (auch von uns bearbeitete); ältere Versionen nicht |

## Druckfreigabe (Store-API 0.5, freigegeben 2026-11-30, Umsetzung offen)

Ablauf: Mitarbeiter sendet den Korrekturabzug (Arbeitsplatz, oder Ordo-Kundenservice bei „Übernahme offener Daten“,
`ApprovalService::request()`) → Status `awaiting_approval`, Mail mit Link `/ld-proba/freigabe/{token}` → Kunde sieht
die Seite (`GET /ld-proba/approval/{token}`) → **Freigeben** (Häkchen zu Hinweisen, Wortlaut bestätigen) oder
**Ändern** (Kommentar und/oder neue Datei) über `POST …/decide`. Gespeichert wird in `ld_proba_approval` (Zeitpunkt,
Version, IP, Wortlaut, Name, Kommentar). Je Position ist höchstens ein Korrekturabzug offen; ein neuer Abzug oder neue
Daten auf anderem Weg machen den älteren Link `superseded`. Neue Daten beim „Ändern“ werden wie beim `attach` nach K3
eingeordnet (`approved`, `manual_review` oder `in_work`).

Was dafür zu bauen ist:
- **Prüfung**: `ld_proba_approval` (Token-Hash, gültig bis, Ergebnis …), `ApprovalService::request()/decide()`,
  Store- und Storefront-Routen, Seitenroute `frontend.ld-proba.approval.page` (wie `neue-daten`), Mail-Vorlage
  „Druckfreigabe“, Ereignisse `proba.artwork.approval_requested`, `.approved`, neu `.approval_declined`.
- **Arbeitsplatz**: Aktion „Korrekturabzug senden“ (Admin-API, eigener Entwurf), Anzeige der Entscheidung in der Akte.
- **Frontend**: Freigabeseite (eigenes JS-Plugin, Vorschau und Upload wie Link-Seite).

Fragen zum Entwurf (Nummern ab Q24, weil der Entwurf `contract/uebergabe` Q19–Q23 belegt):

**Entschieden am 2026-11-30** (Benutzer, Prüfung einverstanden): alle vier wie vorgeschlagen.

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q24 | Gültigkeit des Freigabe-Links | 14 Tage wie K1; Erinnerung wie bei fehlenden Daten (täglich, Werktage, Q16); Mitarbeiter kann neu senden |
| Q25 | Status nach „Ändern“ nur mit Kommentar | zurück in den Arbeitsplatz: `manual_review`, bei „Übernahme offener Daten“ `in_work`; neues Ereignis `proba.artwork.approval_declined` |
| Q26 | Name des Freigebenden | optional, vorbelegt mit dem Namen aus der Bestellung; Zeitpunkt, IP und Version reichen für den Nachweis |
| Q27 | Teilfreigabe einzelner Seiten | nein, der Korrekturabzug wird immer als Ganzes freigegeben oder abgelehnt |

## Erinnerung an offene Druckfreigaben (Entwurf 2026-11-30, Q24, Zuschnitt vom Benutzer entschieden)

Wie bei fehlenden Daten (KONZEPT 3.9, Q16): **täglich, nur an Werktagen ab 8 Uhr**, Feiertage aus der Einstellung
`holidays`; Teil der stündlichen Aufgabe `proba.artwork_reminder` bzw. `bin/console proba:reminder:run`.

- **Wer**: jeder offene Korrekturabzug (`ld_proba_approval` ohne Entscheidung, nicht überholt, Position in
  `awaiting_approval`, Version noch aktuell, Link noch gültig), frühestens am Werktag nach dem Senden, höchstens
  einmal am Tag.
- **Link**: Die Erinnerung enthält **denselben Link** wie die erste Mail (Token zusätzlich verschlüsselt gespeichert,
  wie bei der Übergabe); gültig bis `expiresAt` (Einstellung `customerLinkDays`). Neu senden = der Mitarbeiter sendet
  den Korrekturabzug erneut (`ApprovalService::request()`, der ältere Link wird `superseded`, die Zählung beginnt neu).
- **Nach der dritten Erinnerung** (Benutzer): keine weiteren; Ereignis `proba.artwork.approval_reminders_exhausted` →
  Ordo legt für den Kundenservice die Aufgabe „Kunden wegen Druckfreigabe kontaktieren“ an. Der Kundenservice kann die
  Erinnerungen neu starten (`ApprovalReminderService::restart($artworkId)`, public, lose aus Ordo).
- **Link abgelaufen** (Benutzer): Status bleibt `awaiting_approval`; einmalig Ereignis `proba.artwork.approval_expired`;
  im Arbeitsplatz ist die Position dringend mit nächster Aktion „Korrekturabzug neu senden“.
- **Ereignisse** (eigene, Benutzer; Flow-Ereignisse mit Bestellung, Empfänger Kunde):
  - `proba.artwork.approval_reminded`: `artwork` {id, status, lineItemId, lineItemLabel, versionNumber, reminderNumber,
    maxReminders (3), approvalUrl, approvalExpiresAt, message}
  - `proba.artwork.approval_reminders_exhausted`: dieselben Felder (für Ordo: Aufgabe an den Kundenservice)
  - `proba.artwork.approval_expired`: {id, status, lineItemId, lineItemLabel, versionNumber, approvalExpiresAt}
- **Admin-API 0.4** (Akte): `approval` = aktueller bzw. letzter Korrekturabzug {id, state (open, approved, rejected,
  expired, superseded), versionId, versionNumber, sentAt, expiresAt, reminderCount, lastReminderAt,
  remindersStoppedAt, decidedAt} oder null. Routen für den Arbeitsplatz: `POST /_action/ld-proba/artwork/{id}/approval`
  {versionId, text?} (Korrekturabzug senden bzw. neu senden, `ld_proba.editor`, Dienst `ApprovalService::request()`)
  und `POST /_action/ld-proba/artwork/{id}/approval/reminders/restart` (`ld_proba.editor`).
  `allowedActions` um `approval_request` und `approval_reminders_restart`.
