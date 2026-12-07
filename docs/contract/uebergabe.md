# Übergabe an Produktion und Lieferanten (Stufe 5) – 1.8

Stand: 2026-11-30 · **Freigegeben** (Benutzer, 2026-11-30), noch nicht umgesetzt. Q19–Q32 entschieden (Abschnitt 8);
abgestimmt mit LieferLotse, Ordo (sw6-ordo 92a3df8, be4ce13) und Opus (sw6-opus 7d10a60), Abschnitt 9. Die Teile in den
anderen Plugins setzen diese nach Freigabe in ihrer eigenen Sitzung um. Grundlage: KONZEPT 2.8, 3.7,
K3/W4, L1–L8, Q3, Q7, Q14, Q15; INTEGRATION.md Abschnitte 4 (Opus), 5 (Ordo), 6 (LieferLotse).
Nur erweitern, nie brechen; jedes Plugin bleibt allein lauffähig. Fehlt ein Partner, gilt der jeweils beschriebene Rückfall.

## 1. Ablauf

```
 manual_review / in_work ──(Mitarbeiter: Freigeben)──┐
 Kein Datencheck + alles ok (K3, schon umgesetzt) ────┴─► approved
                                                            │  Ziel bestimmen (2.)
                                                            ▼
                         „An Produktion übergeben“ / „An Lieferant übergeben“ (Klick, Q7/Q15)
                                                            │  Paket bilden (4.)
                    ┌───────────────────────────────────────┴──────────────────────────┐
                    ▼                                                                  ▼
   Opus: proba.artwork.released (target opus)                 Lieferant: über den LieferLotse (5.)
   Opus legt den Job an                                        Mail mit Download-Link / SFTP / Portal
                    └───────────────────────────────────────┬──────────────────────────┘
                                                            ▼
                                     released · Protokoll in ld_proba_handover
```

Neue Daten nach `released`: Datentausch nach Abschnitt 5.1 (1.6).

## 2. Ziel je Position (intern oder Lieferant)

Entschieden (Q19): **Jedes Material hat mehrere mögliche Lieferanten, einer davon ist Standard.** Die interne
Produktion ist dabei ein eigener Lieferant mit dem Namen **„INTERN“** (Opus ist nur das Plugin zur
Produktionssteuerung, kein Lieferant). Weicht ein Auftrag vom Standard ab, wählt der Mitarbeiter **in Ordo** einen
anderen Lieferanten aus der Liste und startet damit die Umleitung. Proba wählt selbst nicht, sondern übernimmt das Ziel.

| Quelle | Regel |
|---|---|
| **LieferLotse** (Pflege, Vorschlag LieferLotse) | neue Tabelle `ld_supplier_material` (`supplier_id`, `material_id` = Mensura-ID ohne Fremdschlüssel, `is_default`, `priority`, `active`), höchstens ein Standard je Material, Reiter „Materialien“ am Lieferanten. Lesend `Lohndruckerei\LieferLotse\Service\Resolver\MaterialSupplierProvider::forMaterial($materialId, $ctx): {materialId, defaultSupplierId: ?string, suppliers[{id, supplierNumber, name, internal, isDefault, priority, code}]}` (immer ein Array, nie null; unbekanntes Material = leere `suppliers`) und `forMaterials()`; nur aktive, Standard zuerst; `defaultSupplierId` null = kein Standard gepflegt (kein stilles Ausweichen). Änderungen nur über DAL-Ereignisse `ld_supplier_material.written/.deleted`, kein eigenes Ereignis. Neues Feld `ld_supplier.internal`; fester Datensatz „INTERN“ (`LdLieferLotse::INTERNAL_SUPPLIER_ID`, nicht löschbar). **Entscheiden nur am Feld `internal`, nicht an der ID.** An interne Lieferanten sendet der LieferLotse nie (`TransportResult::failure`) |
| **Ordo** (Auftragsverteilung, Umleitung, Vorschlag Ordo, sw6-ordo 92a3df8) | `Lohndruckerei\Ordo\Service\PositionTargetProvider::forLineItem($lineItemId, $ctx): ?{supplierId, supplierName, internal, redirected, source, locked}` und `forOrder()`. `null` = keine Akte oder Ziel noch offen → **Proba bietet keine Übergabe an**. `locked` = beim Lieferanten bestellt oder Produktion gestartet, Umleiten nur noch mit Storno. Ereignis `ordo.position.target_changed` (lineItemId, orderId, previousSupplierId, supplierId, internal, reason, actor) ist für Proba Anlass zum Neulesen; nach schon erfolgter Übergabe sperrt Proba den alten Link (L6) und bietet die Übergabe neu an |
| **Proba** | fragt Ordo lose ab (Dienst vorhanden?), ohne Ordo den Standard-Lieferanten aus dem LieferLotse, ohne beides „intern“. `target` der Übergabe ist `opus`, wenn der Lieferant intern ist, sonst `supplier` |
| Mitarbeiter in Proba | sieht das Ziel in der Akte; ändern nur über Ordo (Umleitung). Ohne Ordo darf er es in Proba wählen (protokolliert) |

## 3. Admin-API (Erweiterung admin-api.yaml auf 0.2)

| Route | Recht | Wirkung |
|---|---|---|
| `POST /_action/ld-proba/artwork/{id}/approve` `{versionId, note?}` | `ld_proba.editor` | `manual_review`/`in_work` → `approved`; prüft: keine offenen Fehler in der Checkliste (sonst 409 `PROBA__CHECKLIST_OPEN` mit den Punkten); Ereignis `proba.artwork.approved` (`automatic: false`) |
| `POST /_action/ld-proba/artwork/{id}/release` `{versionId, interfaceId?}` (Ziel kommt aus 2.; `target`/`supplierId` nur ohne Ordo) | `ld_proba.release` | `approved` → `released`; 409, wenn kein Ziel feststeht; bildet das Paket, übergibt (4./5.), legt `ld_proba_handover` an; Ereignis `proba.artwork.released` |
| `POST /_action/ld-proba/handover/{id}/resend` | `ld_proba.release` | erneut senden (z. B. nach SFTP-Fehler) |
| Akte (`GET …/artwork/{id}`) | `ld_proba.viewer` | neu: `target` (Vorschlag aus 2.), `handovers[]` (Ziel, Lieferant, Weg, Version, Status, gesendet/abgerufen am, Download-Link, Fehler), `allowedActions` um `approve`, `release`, `resend` |
| Liste `freigabe` | `ld_proba.viewer` | zusätzlich Ziel und Übergabe-Status; Fehler (z. B. SFTP nicht erreichbar) als `urgency`/`nextAction` (L8) |

## 4. Paket (L1, L5)

- **Dateien** der freigegebenen Version, einheitlich benannt. **Ab 1.8 (Entwurf, p24-2 a, p25-2 c, Nummernschema
  Stand 2):** `<Grundnummer>.<Endung>`, z. B. `270001 - 1.pdf` (Grundnummer = Bestellnummer + „ - “ + Position, Ordo F27).
  Version und Präfix stehen nicht im Übergabenamen, die Version steht im Auftragsblatt. Bei einer aus mehreren Dateien
  zusammengeführten Version je Lieferant einstellbar (Proba-Einstellung „Übergabe als Einzeldateien“, Liste der
  Lieferanten; Vorgabe zusammengeführt): `merged` = ein PDF `270001 - 1.pdf`, `parts` = `270001 - 1_a.pdf`,
  `270001 - 1_b.pdf` …
  Bis 1.7: `{Bestellnummer}_{Position}_{Motiv}_{Stück}x_{Breite}x{Höhe}.{Endung}`. Mehrseitige PDF bleibt eine Datei;
  Aufteilung und Antworten (z. B. Rückseite gleich) stehen im Auftragsblatt.
- **Auftragsblatt** (Q23) als **eigener Shopware-Dokumenttyp** „Auftragsblatt Druckdaten“ (technisch z. B.
  `ld_proba_job_sheet`) mit Twig-Vorlage, die sich anpassen lässt (Theme bzw. Dokument-Einstellungen in der
  Administration). Ein PDF je Übergabe, erscheint auch bei den Dokumenten der Bestellung. Inhalt: Bestellung, Position,
  Konfiguration, Stückzahl, Aufteilung je Seite, Antworten, Konturfarbe, Vorschau (wenn vorhanden),
  Prüfergebnis/Checkliste, Kundenfreigaben.
- **Ablage** im privaten Dateisystem `ld-proba/handover/{handoverId}/`, damit jederzeit erneut gesendet werden kann.
  Das langfristige **Archiv** übernimmt Ordo („Ordo Archiv“, Q21); Proba meldet die Dateien dorthin.
- **Download-Link** für Lieferanten: signiert, ohne Login, einzeln oder als ZIP. Die **Gültigkeit ist einstellbar**
  (Plugin-Einstellung, getrennt für Lieferanten-Links und Kunden-Links; Vorgabe 14 Tage wie Q24); der Mitarbeiter kann
  verlängern bzw. neu senden;
  Storefront-Route `GET /ld-proba/supplier-download/{token}` (und `/{token}/{datei}`); jeder Abruf wird protokolliert
  (`proba.artwork.handover_downloaded`). Neue Version oder Datentausch sperrt den alten Link (L6).

### 4.1 Auftragsblatt technisch (1.5, umgesetzt fbca565, Zuschnitt vom Benutzer freigegeben)

- **Dokumenttyp** `ld_proba_job_sheet` („Auftragsblatt Druckdaten“ / „Job sheet artwork“), eigener Nummernkreis
  `document_ld_proba_job_sheet` (Vorgabe `AB-{n}`), Grundeinstellungen unter Einstellungen → Dokumente (Dateipräfix
  `auftragsblatt_`, Logo und Absender wie bei den Shopware-Dokumenten). Vorlage
  `@LdProba/documents/job_sheet.html.twig` auf Basis von `@Framework/documents/base.html.twig`, in Blöcke geteilt
  (`ld_proba_job_sheet_*`), im Theme überschreibbar. Das Dokument erscheint bei den Dokumenten der Bestellung.
- **Erzeugt** bei jeder Übergabe (`release`, ein PDF je Übergabe) über den Shopware-`DocumentGenerator` mit
  `config.ldProba.handoverId`. Erneutes Senden nutzt dasselbe Blatt. Schlägt das Erzeugen fehl, läuft die Übergabe
  ohne Blatt weiter (`handovers[].jobSheet.error`, Protokoll `handover.job_sheet_failed`).
- **Inhalt**: Bestellung (Nummer, Datum, Kunde), Position (Nummer, Bezeichnung, Stückzahl), Konfiguration (Sollwerte
  und Optionen aus dem Mensura-Schnappschuss), Version und Dateiname, Seiten mit Endformat und Beschnitt, Aufteilung je
  Seite, Antworten (z. B. Rückseite gleich), Konturfarbe, Prüfergebnis (Checkliste der Version mit Ergebnis und wer
  abgehakt hat), Kundenfreigaben (Regel, Wortlaut, Zeitpunkt, Quelle), Ziel. Vorschau erst, wenn es Vorschaubilder vom
  Server gibt. **Nur bei Lieferanten** zusätzlich Liefertermin (Lieferung der Bestellung `shippingDateLatest`, sonst
  `deliveryDate` aus dem Mensura-Schnappschuss) und Versandart (Versandart der Lieferung; Vectura lose, nur was an der
  Bestellung steht). Bei intern keine Station und Maschine (Opus-Laufzettel, Q30).
- **Im Paket** als eigener Eintrag in `ld_proba_handover.files` mit `kind: job_sheet` (Name
  ab 1.8 `<Grundnummer>_Auftragsblatt.pdf`, z. B. `270001 - 1_Auftragsblatt.pdf`; bis 1.7
  `{Bestellnummer}_{Position}_auftragsblatt.pdf`), damit auch im Lieferanten-Download (einzeln und im ZIP), in den
  Dateien für `SupplierArtworkService::send`, im Ereignis `proba.artwork.released` (`files[]`, dort ebenfalls mit
  `kind`) und in `ArtworkFileProvider::releasedFiles()`. Druckdateien haben `kind: artwork`.
- **Akte** (Admin-API 0.3): `handovers[].jobSheet` {documentId, documentNumber, deepLinkCode, fileName, error} und
  `handovers[].files[].kind`.

## 5. Wege der Übergabe

### Opus (interne Produktion, X2)
Entschieden (Benutzer, 2026-11-30, Q28–Q31):
- **Auslöser (Q28)**: das Ereignis `proba.artwork.released` mit `artwork.target = opus` (Lieferant mit `internal`),
  `artwork.artworkId`, `artwork.versionId`, `artwork.versionNumber`,
  `artwork.files[] = {name, archiveFileId (nullable), path (privates Dateisystem, Rückfall), sha256, pageCount,
  distribution, answers, preview {path, archiveFileId?}}`, dazu Bestellung, Position und Auftragsblatt. Dieselben Felder
  liefert `ArtworkFileProvider::releasedFiles($lineItemId)`. Opus hört darauf und ruft `JobService::createForLineItem()`
  (idempotent je Position; hat Ordo den Job am Freigabe-Tor schon angelegt, wird nur die Version übernommen).
- **Station „Datenprüfung“ in Opus (Q32)**: wird bei `released` mit `target = opus` **automatisch erledigt**
  (Herkunft integration, Akteur Proba, protokolliert); sie bleibt in der Route sichtbar. Geprüft wird nur in Proba.
- **Dateien (Q29)**: Opus speichert nur Verweise (archiveFileId, sha256, Name) und liest **aus dem Ordo Archiv**
  (`ArchiveProvider::stream()`). Ohne Ordo oder solange das Einliefern noch aussteht, liest Opus über
  `ArtworkFileProvider`/Proba-Pfad. Liefert `stream()` null (gelöscht), zeigt Opus „Datei gelöscht“.
- **Auftragsblatt und Laufzettel (Q30)**: Für **interne** Aufträge druckt **Opus seinen eigenen Laufzettel** (PDF mit QR)
  mit Station, Maschine und Route aus seiner Planung, Termin und Express aus Bestellung bzw. Position. Das
  Proba-Auftragsblatt hängt als Anhang dran (Druckdaten, Aufteilung, Konturfarbe, Prüfergebnis, Kundenfreigaben). Für
  **Lieferanten** enthält das Proba-Auftragsblatt zusätzlich **Liefertermin** und **Versandart** (lose aus Bestellung,
  Mensura, Vectura). Nichts doppelt.
  Station und Maschine stehen **nur auf dem Opus-Laufzettel**, nicht im Proba-Auftragsblatt (Benutzer, bestätigt in
  Opus „Stand Proba gilt“, sw6-opus 256e7f5; die Ergänzung 1.1 mit `JobPlanProvider`/`opus.job.planned` ist
  gestrichen). Bei neuer Version (`proba.artwork.superseded` bzw. neuer Übergabe) übernimmt Opus die Version am
  bestehenden Job (idempotent, protokolliert).
- **Datentausch (Q31)**: bis zum Produktionsstart ersetzt Proba die Datei (neue Version, `proba.artwork.superseded`,
  neue Übergabe). Ab **`opus.job.started`** (neu in Opus: erster Schritt nach der Datenprüfung gestartet) nur noch über
  die Klärung (Q3): `proba.artwork.exchange_requested` → Opus setzt den laufenden bzw. nächsten Schritt auf blocked
  („Klärung Datentausch“); `proba.artwork.exchange_decided` `accepted` → Opus übernimmt die neue Version und gibt frei,
  `declined` → nur Freigabe.
- **Lesen in Proba**: `JobStatusProvider::forOrder($orderId)` und neu `forLineItem($lineItemId): ?{jobId, jobNumber,
  status, started, currentStation, startedAt}` (Opus).

### 5.1 Datentausch nach der Übergabe (1.6, umgesetzt ba4493a, Opus f68f0b1; Zuschnitt vom Benutzer entschieden; Q3, Q31, L6)

| Fall | Weg |
|---|---|
| **Intern (Opus), Job noch nicht gestartet** (`JobStatusProvider::forLineItem()` → `started: false`) | **direkt ersetzen** (Q31): neue Version wird aktuell, bisherige `superseded`, Einordnung wie jede neue Version (K3), alle Übergaben der Position `superseded` (Links gesperrt); Ereignisse `proba.artwork.superseded`, `.status_changed`; danach freigeben und per Klick neu übergeben (`released` an denselben Job, Opus übernimmt die Version) |
| **Intern ab Produktionsstart** (`started: true`), **ohne Opus** (Dienst fehlt, Stand unbekannt) und **bei Lieferanten immer** (Benutzer) | **Anfrage**: neue Version mit Status `requested` (die aktuelle bleibt bis zur Entscheidung), Position `released` → `exchange_requested`, Ereignis `proba.artwork.exchange_requested` {versionId, versionNumber, currentVersionId, source, note, target, supplierId, supplierName}. Opus hält den laufenden bzw. nächsten Schritt an („Klärung Datentausch“). Eine weitere Anfrage ersetzt eine noch offene (die ältere wird `rejected`) |

- **Auslöser** (Benutzer): Upload des Mitarbeiters im Arbeitsplatz (bisherige Route Mitarbeiter-Upload) und ein noch
  gültiger Link „Neue Daten hochladen“ (Store-API 0.6: `artwork-link.exchange = true`, der Upload wird zur Anfrage statt
  `PROBA__LINK_NOT_POSSIBLE`). Kundenkonto und Partnerportal folgen mit Stufe 6.
- **Entscheiden** (`ld_proba.release`, Admin-API 0.6 `POST /_action/ld-proba/artwork/{id}/exchange/decide`):
  - `accept` (Benutzer: **neu prüfen, dann übergeben**): angefragte Version wird aktuell, bisherige `superseded`,
    Einordnung wie jede neue Version (K3; bei Mit Datencheck `manual_review`), alle Übergaben der Position
    `superseded` (alte Links gesperrt, L6). Danach freigeben und per Klick neu übergeben; bei Lieferanten sendet der
    LieferLotse die neue Version. Proba ruft dafür `send(…, replacesPrevious: true)` auf (sw6-lieferlotse 0.15.0,
    bd848cd): Betreff beginnt mit „NEUE DRUCKDATEN – “, roter Hinweis „bisherige Druckdaten nicht verwenden, alte Links
    gesperrt“ in der Mail bzw. in der Link-Liste bei FTP/SFTP und Portal; `details.replacesPrevious` kommt zurück.
    Gilt für jede Übergabe an denselben Lieferanten nach einer früheren Übergabe einer anderen Version.
  - `decline`: angefragte Version `rejected`, zurück auf `released`, optional Nachricht an den Kunden.
  - Ereignis `proba.artwork.exchange_decided` {decision: accepted | declined, versionId, versionNumber, previousVersionId,
    target, supplierId}.
- **Für Opus (abgestimmt, sw6-opus a396f04)**: Bei `accepted` bleibt der Job angehalten (Grund „Neue Daten in Prüfung“),
  bis das nächste `proba.artwork.released` mit dieser `versionId` kommt; erst dann übernimmt Opus die Version und gibt
  frei (ersetzt das sofortige Übernehmen aus 5.). `declined` → Job freigeben. Ereignisse mit `target` ≠ opus ignoriert
  Opus. Kommt nach `accepted` kein `released`, bleibt der Job sichtbar angehalten; abgebrochen wird dann über Opus bzw. Ordo.
- **Protokoll**: `exchange.requested`, `exchange.replaced` (direkt ersetzt), `exchange.accepted`, `exchange.declined`.

### Lieferant über den LieferLotse (X5, Zweck `artwork_out`)
| Fall | Vorschlag | Änderung im LieferLotse |
|---|---|---|
| Lieferantenbestellung **noch nicht** gesendet | **1.7 (umgesetzt a4ef194, Benutzer 2026-12-01)**: Proba hört lose auf `Lohndruckerei\LieferLotse\Event\SupplierOrderBuiltEvent` (kommt auch bei der Vorschau `lieferlotse:order:preview`). Für jede Position (`getItems()[].getOrderLineItemId()`), die **schon per Klick an diesen Lieferanten übergeben** ist (gültige Übergabe, Link aktiv), hängt Proba je Datei `addArtworkFile(name, url)` an: Druckdateien und Auftragsblatt, `url` = Lieferanten-Download-Link der Übergabe. Proba legt dabei **keine** neue Übergabe an (Q22 bleibt: Übergabe per Klick). Für Positionen mit Druckdaten, die noch **nicht** übergeben sind, ergänzt Proba die Hinweise der Bestellung (`setNotes`) um „Druckdaten für Position {Nr.} ({Bezeichnung}) folgen separat.“; nach der Übergabe schickt der LieferLotse sie nach (Zeile unten). Beim wirklichen Senden (`lieferlotse.supplier_order.sent`, `getSupplierOrderData().artworkFiles`) vermerkt Proba an den betroffenen Übergaben `orderAttachment` {supplierOrderNumber, sentAt} und protokolliert `handover.order_attached`; Akte `handovers[].orderAttachment` (Admin-API 0.7) | keine (besteht) |
| Lieferantenbestellung **schon** gesendet (Daten kamen später) | Proba ruft `SupplierArtworkService::send($supplierId, $orderId, $files[{name, path?, url?, sha256?}], ?$interfaceId, $ctx, ?$reference = handoverId, bool $replacesPrevious = false)` → `TransportResult {success, message, details{channel, interfaceId, remotePaths[]/messageId, reference, replacesPrevious, manualTask?}}`. `path` relativ zum privaten Dateisystem, `url` = Proba-Download-Link | **umgesetzt** (0.14.0, `replacesPrevious` seit 0.15.0 bd848cd): eigenes `ArtworkTransportInterface` neben dem bestehenden; Mailvorlage technisch `ld_supplier_artwork` (Variable `supplierOrder.artworkReplacesPrevious`); Ereignisse `lieferlotse.artwork.sent` / `.failed` mit files, channel, reference |
| ohne LieferLotse | Mitarbeiter lädt das Paket herunter oder kopiert den Download-Link | – |

**Weg wählbar** (Benutzer, 2026-11-30): Wie die Daten zum Lieferanten kommen, ist vielfältig (Link per Mail, FTP/SFTP,
direkter Upload ins Portal des Lieferanten …). Der Weg ist die **Schnittstelle** mit Zweck `artwork_out` im
LieferLotse; je Lieferant können mehrere angelegt sein. Ohne Angabe nimmt der LieferLotse die erste aktive nach Name,
der Mitarbeiter kann bei der Übergabe eine andere wählen (`interfaceId`; die Admin-API von Proba bietet dafür die
Schnittstellen des Lieferanten an). Je Schnittstelle ist einstellbar, ob Dateien übertragen werden oder nur der Link
(z. B. SFTP „nur Link“). Ohne Schnittstelle meldet der LieferLotse `failure`, Proba fällt auf „manuell“ zurück
(Paket herunterladen, Link kopieren).

Technisch (**umgesetzt** in sw6-lieferlotse 0.14.0, 7ffef2f):
- Dienst `Lohndruckerei\LieferLotse\Service\Artwork\SupplierArtworkService` (public; in Proba lose einbinden,
  `on-invalid="null"`).
- Feld `ld_supplier_interface.artwork_mode` = `files` | `link` (Vorgabe: email → link, ftp/sftp → files,
  portal_manual → link), nur für Zweck `artwork_out`, in der Schnittstellen-Maske wählbar.
- Lesend `interfacesFor($supplierId, $ctx): list<{id, name, transport, artworkMode, active, isDefault}>` (nur
  `artwork_out`, aktive zuerst, dann nach Name). Ohne `interfaceId` gilt die **erste aktive nach Name** (Schnittstellen
  haben keine Position). Proba bietet diese Liste in der Admin-API bei `release` an.
- `send($supplierId, $orderId, $files, ?$interfaceId, $ctx, ?$reference)`: `path` relativ zu
  `shopware.filesystem.private` (kein `..`), `url` nur http(s). Modus `link` braucht `url`, Modus `files` braucht
  `path`. `details` immer mit `channel`, `interfaceId`, `artworkMode`, `reference`; dazu E-Mail: `recipients`,
  `subject`, `files`, bei Anhängen `bytes` (**höchstens 20 MB**, sonst `failure` mit Hinweis auf „nur Link“);
  FTP/SFTP: `remotePaths` (Upload als `.part`); Portal: `manual`, `manualTask = upload_artwork`, `portalUrl`, `files`.
- `failure` ohne Versand: interner oder inaktiver Lieferant, inaktive oder fremde Schnittstelle, keine Schnittstelle
  `artwork_out`, Bestellung unbekannt. Proba zeigt den Text in der Akte und bietet „manuell“ an.
- Flow-Ereignisse `lieferlotse.artwork.sent` / `.failed` mit `supplierOrder.artwork` (files, interfaceName, success,
  message, details mit `reference` = handoverId). Fehlt die Bestellung, gibt es kein Ereignis, Proba wertet dann das
  Ergebnis von `send()` aus.

Proba sendet nie selbst an Lieferanten; Zugangsdaten bleiben im LieferLotse.

### Archiv (Ordo Archiv, Q21, Vorschlag Ordo)
- Proba **liefert bei `released` ein**: freigegebene Datei(en) und Auftragsblatt über
  `Lohndruckerei\Ordo\Archive\ArchiveService::store($file{orderId, lineItemId, source: proba, kind: artwork|job_sheet|proof, version, name, sha256, mimeType}, $stream, $ctx): archiveFileId`.
  Ordo kopiert den Inhalt, prüft sha256 und gibt bei gleicher Position, Art und sha256 dieselbe ID zurück. Bei einem
  Fehler kommt eine Exception: Proba protokolliert, versucht es später erneut, die Übergabe läuft trotzdem. Die
  `archiveFileId` steht in `ld_proba_handover.files`.
- Lesen: `ArchiveProvider::forLineItem()/forOrder()` und `stream($archiveFileId)` (für Opus und erneutes Senden).
  Download für Mitarbeiter in Ordo (`GET /api/_action/ld-ordo/archive/{id}/download`, Recht `ld_ordo.archive`); die
  Proba-Akte verlinkt dorthin. Ohne Ordo bleiben die Dateien nur in Probas privatem Dateisystem.
- Links für Lieferanten und Kunden bleiben bei Proba. Aufbewahrungsdauer und Ablageort stellt der Benutzer in Ordo ein.
- **Löschregel** (Ordo, sw6-ordo be4ce13, KONZEPT 8a): Dauer je Art einstellbar, auch unbegrenzt, ab Abschluss des
  Auftrags; einzelne Aufträge lassen sich ausnehmen. Gelöschte Einträge bleiben in `ArchiveProvider::forLineItem()` mit
  `deletedAt`, `stream()` liefert dafür null. Auf `ordo.archive.deleted` (archiveFileId, lineItemId) entfernt Proba den
  Verweis in `ld_proba_handover.files` bzw. zeigt ihn in der Akte als gelöscht. Probas eigenes Übergabe-Verzeichnis ist
  davon nicht betroffen.

## 6. Datenmodell `ld_proba_handover` (KONZEPT 4)

`artwork_id`, `artwork_file_id` (Version), `target` (`opus`/`supplier`), `supplier_id` (lose), `channel`
(`event`/`order_attachment`/`mail`/`sftp`/`portal`/`manual`), `files` (JSON: Name, Pfad, sha256), `link_token_hash`,
`link_expires_at`, `status` (`prepared`, `sent`, `failed`, `downloaded`, `superseded`), `result` (JSON aus
`TransportResult`), `sent_at`, `downloaded_at`, `superseded_by_id`, `user_id`, Zeitstempel. Jede Änderung zusätzlich im
Protokoll `ld_proba_log`.

## 7. Ereignisse (Flow Builder, lose für andere Plugins)

`proba.artwork.released` (Ziel, Lieferant, Dateien, Download-Link) · `proba.artwork.handover_sent` ·
`proba.artwork.handover_failed` (Fehlertext; Aufgabe im Arbeitsplatz, L8) · `proba.artwork.handover_downloaded`.

Ab 1.8 (Nummernschema Stand 2) tragen alle Ereignisse mit Dateien neben `fileName` die getrennten Felder
`{internalName, baseNumber, kind: "FG" | null, version, part: "a" | null}`, `files[]` in `proba.artwork.released`
zusätzlich `part`; dazu `baseNumber` und `fileMode` (merged|parts|null) am Ereignis. Niemand muss Namen zerlegen.
Bei `fileMode = parts` kommen alle Teile (`_a`, `_b` …) samt Auftragsblatt **immer zusammen in einem**
`proba.artwork.released` (`files[]` vollständig), nie als einzelne Ereignisse; eine Übergabe ist ein Paket.

## 8. Entscheidungen (Benutzer, 2026-11-30)

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q19 | Woher kommt das Ziel (intern/Lieferant)? | **Je Material mehrere Lieferanten mit einem Standard**, gepflegt im **LieferLotse**; interne Produktion ist der Lieferant **„INTERN“**. Umleitung auf einen anderen Lieferanten wählt der Mitarbeiter **in Ordo**; Proba übernimmt das Ziel (2.) |
| Q20 | Wer darf freigeben, wer übergeben? | **zwei Rechte**: Freigeben `ld_proba.editor`, Übergeben `ld_proba.release` |
| Q21 | Gültigkeit des Download-Links | **einstellbar** (Lieferant und Kunde getrennt, Vorgabe 14 Tage). Druckdaten-**Archiv** (Webserver, lokaler Server oder andere Ablage) als eigenes Modul **„Ordo Archiv“** in Ordo; Mitarbeiter von Ordo, Proba, Opus und die Leitung haben **immer** Zugriff und können herunterladen; das Archiv ist auch für Proba und Opus zugänglich |
| Q22 | Automatische Übergabe | **erst per Klick**, später optional automatisch (je Lieferant bzw. Daten-Option) |
| Q23 | Auftragsblatt | **Shopware-Dokument**, vom Benutzer anpassbar (4.) |
| Q28 | Auslöser für die interne Produktion | Ereignis **`proba.artwork.released`** (5. Opus) |
| Q29 | Woher liest Opus die Dateien? | aus dem **Ordo Archiv**, ohne Ordo aus Proba |
| Q30 | Auftragsblatt zusätzlich | **intern: Opus-Laufzettel** (Station, Maschine, Route, Termin, Express) mit Proba-Auftragsblatt als Anhang; **Lieferant: Proba-Auftragsblatt mit Liefertermin und Versandart** |
| Q31 | Datentausch nur über Klärung | **ab Produktionsstart** (`opus.job.started`), vorher ersetzt Proba die Datei |
| Q32 | Station „Datenprüfung“ in Opus | bei Übergabe aus Proba **automatisch erledigt** (protokolliert), bleibt sichtbar |

## 9. Offene Abstimmungen

| Mit | Thema | Stand |
|---|---|---|
| LieferLotse | `ld_supplier_material`, `MaterialSupplierProvider`, Lieferant „INTERN“, `SupplierArtworkService`, Weg je Schnittstelle (Dateien oder nur Link) | Vorschlag des LieferLotse eingearbeitet (2., 5.); Umsetzung nach Freigabe durch den Benutzer im LieferLotse |
| Ordo | `PositionTargetProvider`, `ordo.position.target_changed`, Ordo Archiv (`ArchiveService`/`ArchiveProvider`) | Vorschlag von Ordo eingearbeitet (sw6-ordo 92a3df8); offen beim Benutzer: Aufbewahrungsdauer und Ablageort des Archivs |
| Ordo ↔ Mensura | Woher Ordo die Material-ID einer Position nimmt | Sache von Ordo und Mensura |
| Opus | `released` als Auslöser, Lesen aus dem Archiv, eigener Laufzettel, `JobStatusProvider`/`opus.job.started` | **abgestimmt** (sw6-opus 256e7f5, INTEGRATION.md „Proba → Opus“, vom Benutzer freigegeben); Umsetzung in „Opus Produktion“ |
