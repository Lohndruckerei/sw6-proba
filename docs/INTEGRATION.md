# Schnittstellen

Die Schnittstellen der Familie Ordo/Proba/Opus zu Mensura, LieferLotse und Vectura sowie die belegten
Namen und Migrationsbereiche stehen zentral in `../sw6-ordo/docs/INTEGRATION.md`. Hier steht, was Proba selbst
anbietet und von den anderen braucht. Alles ist lose gekoppelt: IDs ohne Fremdschlüssel, Events, Payload.
Jedes Plugin läuft auch allein. Fehlt ein Partner, blendet Proba die Funktion aus.

Stand: 2026-11-29 · Entwurf. Was andere Plugins ändern müssen, wird dort abgestimmt und erst dann umgesetzt.

## 1. Proba bietet an

| Was | Form | Für |
|---|---|---|
| Status je Position | Service `ArtworkStatusProvider::forOrder($orderId)` / `forLineItem($id)` → Status (KONZEPT 3.3), aktuelle Version, Checkliste kurz, offene Aktion für den Kunden | Ordo, Partnerportal, Opus |
| Ereignisse | Flow/Events `proba.artwork.uploaded`, `.quick_checked`, `.checked`, `.rejected`, `.question`, `.approval_requested`, `.awaiting`, `.received`, `.reminded`, `.reminders_exhausted`, `.approved`, `.released`, `.handover_sent`, `.handover_failed`, `.handover_downloaded`, `.exchange_requested`, `.exchange_decided`, `.superseded` | alle, Mails |
| Store-API | `docs/contract/store-api.yaml` (Upload, Schnellprüfung, Lieferweg, Aufteilung, Konturfarbe, Status) | Storefront, Partnerportal |
| Datei der freigegebenen Version | Service `ArtworkFileProvider::releasedFiles($lineItemId)` (Pfad im privaten Dateisystem, Prüfsumme, Aufteilung) | Opus, LieferLotse |
| Druckdatenpaket für Lieferanten | Service `SupplierPackageProvider::forOrder($orderId, $supplierId)` (Lieferdateien, Auftragsblatt, Download-Link) und Storefront-Route `GET /ld-proba/supplier-download/{token}` (signiert, ohne Login, begrenzt gültig) | LieferLotse, Lieferanten |
| Payload `ldProba` an der Warenkorb-/Bestellposition | `{delivery, uploadIds, external, distribution, cutContourColor}` | Mensura (Verweis in `ldMensura.artwork`) |

## 2. Mensura (Konfigurator, Sollwerte)

| Thema | Vorschlag | Änderung in Mensura |
|---|---|---|
| Upload im Konfigurator (V1) | Proba hängt sich als eigener Block in die Konfigurator-Vorlage ein (Twig-Block `ld_mensura_configurator_artwork`, leer, wenn Proba fehlt) und schickt die `uploadIds` beim „In den Warenkorb“ mit | Block in `configurator.html.twig` vorsehen; Formularfeld `ldProba[...]` an die Position durchreichen |
| Vorschau / Teilung (V2) | Proba liefert Vorschaubild-URL, TrimBox/BleedBox in mm; Mensura zeichnet in F17 das Motiv als Hintergrund | JS-Ereignis `ldProba:preview` im Konfigurator empfangen |
| Sollwerte | `ConfigurationReader::fromLineItem()` bzw. Schnappschuss: Endformat (mm), Schnittart (`cutType`: rechteckig, Freiform …), Beschnitt-Soll, Motive, `perMotif`, Seiten je Motiv, Material, Teilung, max. Druckmaß, Daten-Option, Pflicht-Sichtung | Felder `cutType`, `bleedMm`, `sides`, `checkOption`, `reviewRequired` im Payload ergänzen (F16) |
| Beschnitt je Material (Q10) | Platten (Aluverbund, Hartschaum, Acrylglas …) 5 mm, Folien 2 mm, Banner/Planen 10 mm, Etiketten auf Rolle 3 mm | Feld `bleedMm` am Material (Standard 2 mm), im Payload als `bleedMm` |
| Seiten je Motiv (Q6) | aus der Option **Farbigkeit** (4/0 → 1, 4/4 → 2, auch 1/0, 1/1 …) | Optionswert bekommt `sides` (1/2), im Payload als `sides` |
| Daten-Option (Q5) | Optionsgruppe **„Daten“** mit den Werten Kein Datencheck / Mit Datencheck / Übernahme offener Daten (Preise in Mensura) | Werte bekommen einen technischen Schlüssel `checkOption` = `none` / `check` / `takeover` |
| Pflicht-Sichtung (Q17) | Produkte mit komplizierter Vorlage (Roll-up …) immer manuell prüfen | Kennzeichen `reviewRequired` je Kalkulation |
| Liefertermin ab Dateneingang (Q1) | Proba braucht den Termin bei Eingang zu einem Zeitpunkt X | Service `DeliveryDateCalculator::fromArtworkReceived($lineItemId, $receivedAt)` (Produktionszeit, Annahmeschluss); Hinweis „gilt ab Eingang der Druckdaten“ im Konfigurator/Warenkorb |
| Vor dem Warenkorb | Store-API `POST /store-api/ld-mensura/calculate` liefert dieselben Sollwerte für die Schnellprüfung im Konfigurator | nichts, nur lesen |

## 3. Partnerportal

- Liest `ArtworkStatusProvider` und setzt `printFiles`, Status `checking`/`action_required` und `todo[].type = approval`
  daraus (bisher Fallback aus `ldMensura.artwork`).
- **„Warten auf Druckdaten“** (Proba `missing`/`external_pending`) wird dem Kunden angezeigt, mit Knopf
  „Druckdaten hochladen“ (Upload direkt im Portal, gleiche Store-API wie im Shop) und dem Liefertermin „ab Dateneingang“.
- **Übernahme offener Daten**: Den Korrekturabzug des Mitarbeiters sieht der Kunde im Portal als Freigabe-Aufgabe.
- **Kundenfreigabe von Hinweisen** (RGB, geringe Auflösung) auch im Portal möglich.
- Freigaben über die geplanten Routen `POST /approvals/{id}/decide` (store-api.md Stufe 2). Proba stellt dafür
  `ApprovalService::decide()` bereit.
- Neue Daten aus dem Portal: dieselbe Proba-Store-API wie im Shop (Upload + `attach` an eine Bestellposition).
- Anzeige: Dateien mit Version, Vorschau, Checkliste in Kundensprache, Kommunikation (Fehlermeldungen, Rückfragen).

## 4. Opus (Produktion)

| Thema | Vorschlag |
|---|---|
| Übergabe | Proba-Mitarbeiter klickt „An Produktion freigeben“ → Status `released`, Event `proba.artwork.released` mit Position, Version, Dateien. Opus legt den Job an bzw. gibt die Station „Datenprüfung“ frei |
| Datentausch (Q3) | `proba.artwork.exchange_requested` → Opus hält den Job an („Klärung Datentausch“). `proba.artwork.exchange_decided` (`accepted`/`declined`) → Opus übernimmt die neue Version oder läuft weiter |
| Rückmeldung | Opus meldet `opus.job.started` (ab dann kein direkter Tausch mehr), Proba liest `JobStatusProvider` |

## 5. Ordo
- Ordo-Status `artwork_check` liest `ArtworkStatusProvider`; Proba-Ereignisse bewegen den Ordo-Status.
- **Neuer Ordo-Status „Warten auf Druckdaten“** (Q1): bei `proba.artwork.awaiting`; verlassen bei `proba.artwork.received`.
  Der Liefertermin der Position wird dann aus dem Dateneingang neu berechnet (Mensura) und in Ordo aktualisiert.
- **Kundenservice-Aufgabe** bei `proba.artwork.reminders_exhausted` (nach drei täglichen Erinnerungen): „Kunden wegen
  Druckdaten kontaktieren“, mit Sprung in die Proba-Akte. Ordo kann die Erinnerungen in Proba neu starten.
- **Übernahme offener Daten**: Auch Ordo-Mitarbeiter (Kundenservice) dürfen den Korrekturabzug an den Kunden senden
  (Proba-Service `ApprovalService::request()`, Recht `ld_proba.editor` oder `ld_ordo.service`).
- Arbeitsplatz Datenprüfung: **eigener Proba-Vollbild-Arbeitsplatz** `#/proba/<bereich>` (KONZEPT 3.6). Der
  Ordo-Bereich „Datenprüfung“ (`ld_ordo.artwork`) zeigt nur die Liste mit Status und verlinkt jede Position in die
  Proba-Akte (`#/proba/pruefung/akte/<artworkId>`). In Ordo abstimmen: dort ist bisher eine eigene Prüf-Warteschlange vorgesehen.
- Rechte: Rollenvorschlag „Ordo – Datenprüfung“ sollte die Proba-Rechte `ld_proba.viewer/editor/release` enthalten,
  wenn Proba installiert ist.

## 6. LieferLotse (Bereitstellung an Lieferanten, KONZEPT 2.8 und 3.7)

Vorhanden im LieferLotse:
- Schnittstellen-Zweck `artwork_out` mit Transporten E-Mail, FTP/SFTP und „manuell im Portal“
- Mail-Typ `ld_supplier_artwork` (Variable `supplierOrder.artworkFiles[]` mit `name`, `url`)
- `SupplierOrder::addArtworkFile($name, $url)` und `SupplierOrderBuiltEvent`
- Austauschordner `lieferlotse/{nummer}/outbox`, Website-Typ `artwork_upload` (Upload-Portal des Lieferanten)

| Thema | Vorschlag | Änderung im LieferLotse (abstimmen) |
|---|---|---|
| Versand anstoßen | Proba ruft einen Dienst mit Lieferant, Bestellung, Dateien (Name, Pfad im privaten Dateisystem, Download-URL) und Auftragsblatt auf; der LieferLotse wählt die aktive Schnittstelle `artwork_out` des Lieferanten und sendet | neuer Service `SupplierArtworkService::send(supplierId, orderId, files, ?interfaceId)` mit `TransportResult`; bisher geht `send()` nur über eine `SupplierOrder` |
| Mail | Download-Link statt Anhang (große Dateien) | Vorlage `ld_supplier_artwork` nutzt `artworkFiles[].url` schon |
| FTP/SFTP | Dateien direkt in den Zielordner des Lieferanten | `RemoteFileTransport` für Dateien statt Bestelldatei öffnen |
| Ergebnis | Proba hört auf ein Ereignis (`lieferlotse.artwork.sent` / `.failed`) und protokolliert in `ld_proba_handover` | Ereignisse ergänzen |
| Vorgaben je Lieferant (Q14) | Benennung, PDF/X, Beschnitt, Kontur separat, Aufteilung in Dateien | Felder am Lieferanten bzw. an der Schnittstelle `artwork_out` (`config`) |
| Bestellung mit Druckdaten | Ist die Position bei Bestellversand schon freigegeben, hängt Proba die Links über `SupplierOrderBuiltEvent` gleich an die Bestellung (`addArtworkFile`) | nichts, besteht |
