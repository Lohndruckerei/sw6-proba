# Schnittstellen

Die Schnittstellen der Familie Ordo/Proba/Opus zu Mensura, LieferLotse und Vectura sowie die belegten
Namen und Migrationsbereiche stehen zentral in `../sw6-ordo/docs/INTEGRATION.md`. Hier steht, was Proba selbst
anbietet und von den anderen braucht. Alles ist lose gekoppelt: IDs ohne Fremdschlüssel, Events, Payload.
Jedes Plugin läuft auch allein. Fehlt ein Partner, blendet Proba die Funktion aus.

Stand: 2026-11-30 · Entwurf. Was andere Plugins ändern müssen, wird dort abgestimmt und erst dann umgesetzt.

## 1. Proba bietet an

| Was | Form | Für |
|---|---|---|
| Status je Position | Service `ArtworkStatusProvider::forOrder($orderId)` / `forLineItem($id)` → Status (KONZEPT 3.3), aktuelle Version, Checkliste kurz, offene Aktion für den Kunden | Ordo, Partnerportal, Opus |
| Ereignisse | Flow/Events `proba.artwork.uploaded`, `.quick_checked`, `.checked`, `.rejected`, `.question`, `.approval_requested`, `.awaiting`, `.received`, `.reminded`, `.reminders_exhausted`, `.approved`, `.approval_declined` (Kunde will beim Korrekturabzug Änderungen, Q25), `.approval_reminded`, `.approval_reminders_exhausted`, `.approval_expired` (offene Druckfreigabe, Q24), `.released`, `.handover_sent`, `.handover_failed`, `.handover_downloaded`, `.exchange_requested`, `.exchange_decided`, `.superseded` | alle, Mails |
| Nachbestellung (Q49, Entwurf) | Proba hört auf `ld_partnerportal.reorder.placed` (Flow-Ereignis des Partnerportals, nach dem Namen, `getPayload()`: eventId, orderId, data {sourceOrderId, mapping {neu: alt}, artwork {neu: reuse\|new}}). Bei `reuse` und freigegebenen Daten an der alten Position (Status approved, released oder exchange_requested) kopiert Proba die aktuelle Version als Version 1 (Quelle `reorder`, gleicher Dateiname und sha256); gleiche Sollwerte → `approved`, sonst `manual_review`. Danach Flow-Ereignis `proba.artwork.reused` (`getArtwork()`: id, orderId, lineItemId, status, versionId, versionNumber, fileName, archiveFileId (vorerst null), `reuse` {sourceOrderId, sourceOrderNumber, sourceLineItemId, sourceArtworkId, sourceVersionId, sourceVersionNumber, sameTarget, changed[]}, portalEventId, actorType customer, actor, occurredAt) und `status_changed` mit reason `reorder_reused`. `proba.artwork.released` trägt `artwork.reuse` (oder null). Ohne freigegebene Daten: nichts übernommen, Position bleibt `missing`, Protokoll `artwork.reorder_without_data`. Doppelte eventId wird ignoriert | Ordo (Kennzeichen „Nachbestellung“), Opus, Partnerportal |
| Zurück aus der Produktion (Q50, Opus 0.8) | Proba hört auf `opus.step.rerouted` (nach dem Namen, `getValues()['opus']`) mit `reroute.toDataCheck` = true: nur wenn die Position `released` ist und `reroute.versionId` (null = unbekannt) noch die aktuelle Version ist, Status → `manual_review` mit reason `production_data_error` (`status_changed` wie immer), Akte `productionReturn`, Protokoll `artwork.production_returned` (wer aus `actor`, Grund aus `reroute.reason`). Sonst nur Protokoll `artwork.production_return_ignored`. Je `eventId` nur einmal. Der Kunde erfährt nichts automatisch; beim nächsten `proba.artwork.released` schließt Opus den offenen Schritt „Datenprüfung“ ab, auch bei gleicher Version | Opus (sendet), Ordo (Stand aus `status_changed`) |
| Statuswechsel (allgemein) | Flow-Ereignis `proba.artwork.status_changed` bei **jedem** echten Statuswechsel, auch ohne Kundenmail (`checking`, `manual_review`, manuelles `approved`, `released` …) und beim ersten Status nach dem Anlegen. Erst nach dem Speichern ausgelöst, zusätzlich zu den Ereignissen oben (Reihenfolge nicht garantiert). `getArtwork()`: `id`, `lineItemId`, `lineItemLabel`, `orderId`, `status`, `previousStatus` (null beim Anlegen), `reason`, `actor` (Benutzer-ID oder `system`), `actorType` (`user`/`customer`/`system`). Klasse `Core\Event\Flow\ArtworkStatusChangedEvent`, seit e26727a | Ordo (Freigabe-Tor), alle |
| Store-API | `docs/contract/store-api.yaml` (Upload, Schnellprüfung, Lieferweg, Aufteilung, Konturfarbe, Status) | Storefront, Partnerportal |
| Datei der freigegebenen Version | Service `ArtworkFileProvider::releasedFiles($lineItemId)` (Pfad im privaten Dateisystem, Prüfsumme, Aufteilung) | Opus, LieferLotse |
| Druckdatenpaket für Lieferanten | Service `SupplierPackageProvider::forOrder($orderId, $supplierId)` (Lieferdateien, Auftragsblatt, Download-Link) und Storefront-Route `GET /ld-proba/supplier-download/{token}` (signiert, ohne Login, begrenzt gültig) | LieferLotse, Lieferanten |
| Payload `ldProba` an der Warenkorb-/Bestellposition | `{delivery, uploadIds, external, distribution, cutContourColor, contours}` (`contours` ab 0.8, nur Proba schreibt) | Mensura (Verweis in `ldMensura.artwork`) |
| Dateinamen, Versionen, mehrere Dateien (Entwurf Store-API 0.9 / Admin-API 0.13 / Übergabe 1.8, Runden 24/25) | Nummernschema Stand 2 (`fragenkatalog/VORSCHLAG-NUMMERNSCHEMA.md`): Grundnummer `baseNumber` „270001 - 1“ (Regel wie Ordo F27), interner Name `[FG_]<baseNumber>[-Version][_Teil]`; Proba vergibt Version, Teil und `FG_`, Opus `ND_` und eigene Arten samt Zähler, Ordo `REKLA_` samt Zähler (`complaint.reference`, Opus übernimmt sie als `jobNumber`). Kundensicht zeigt nur `fileName` (Kundenname), dazu `versions[]` mit `internalName` für die Versionshistorie. Mehrere Dateien je Position (p25-1 a): Teile a, b … werden zu einem Datenstand zusammengeführt, `contours.hole.pages[]` fortlaufend mit `part`. Übergabe `270001 - 1.pdf` bzw. je Lieferant Teile `_a`, `_b` (p25-2 c; umgesetzt im Kern: `ld_proba_handover.file_mode`, Einstellung `LdProba.config.handoverPartsSuppliers` = Lieferanten-IDs, Vorgabe leer = merged; bei parts alle Teile samt Auftragsblatt in **einem** `proba.artwork.released`, `files[]` je Datei mit `kind` artwork\|job_sheet, `part`, `internalName`; am Ereignis `baseNumber` und `fileMode`; dieselben Felder in `releasedFiles()` und im Payload an LieferLotse). Ereignisse mit `{fileName, internalName, baseNumber, kind, version, part}`. Für spätere Auswertungen `baseNumber` an der Akte und `checkedAt`/`approvedAt`/`handedOverAt` je Version | Opus, Ordo, Partnerportal, LieferLotse, Mensura |

## 2. Mensura (Konfigurator, Sollwerte)

| Thema | Vorschlag | Änderung in Mensura |
|---|---|---|
| Upload im Konfigurator (V1) | Proba füllt den Twig-Block `ld_mensura_configurator_artwork` (leer, wenn Proba fehlt). Nach `ldMensura:cartAdded` hängt Proba die Datei selbst an die neue Position (PATCH); die Position findet Proba als letzte mit `referencedId == productId`. Kein Formularfeld `ldProba[...]` nötig | **umgesetzt** in sw6-mensura 15aa2f0 (Block nach `#lm-configurator`). `detail.lineItemId` in `cartAdded` zurückgestellt (bräuchte Vertrag und Backend in Mensura) |
| Schnellprüfung im Konfigurator | Proba hört auf `ldMensura:configurationChange` am `#lm-configurator` (bubbles, `detail {productId, configuration}`, Body wie `calculate`/`cart/add`) nach jedem frischen Berechnungsergebnis bei geänderter Konfiguration, auch bei Ergebnissen mit Fehlern; Proba vergleicht selbst und ignoriert Wiederholungen | **umgesetzt** in sw6-mensura 15aa2f0 (dort INTEGRATION.md 8) |
| Vorschau / Teilung (V2) | Proba liefert Vorschaubild-URL, TrimBox/BleedBox in mm; Mensura zeichnet in F17 das Motiv als Hintergrund | JS-Ereignis `ldProba:preview` im Konfigurator empfangen; Nachfrage `ldMensura:previewRequest` { productId } → Proba sendet den letzten `ldProba:preview` dieses Produkts erneut (ohne Datei `uploadId: null`). Vorerst Seite 1; je Motiv (`page`) später |
| Sollwerte | `ConfigurationReader::fromLineItem()` bzw. Schnappschuss: Endformat (mm), Schnittart (`cutType`: rechteckig, Freiform …), Motive, `perMotif`, Seiten je Motiv, Kalkulations- und Material-ID (für die Zuordnung des Proba-Prüfprofils), Teilung, max. Druckmaß, Daten-Option | Felder `cutType`, `sides`, `checkOption` im Payload ergänzen, falls noch nicht vorhanden (F16) |
| Beschnitt je Material (Q10, Q18) | wird **in Proba** am Prüfprofil gepflegt (Platten 5 mm, Folien 2 mm, Banner/Planen 10 mm, Etiketten auf Rolle 3 mm) | nichts |
| Seiten je Motiv (Q6) | aus der Option **Farbigkeit** (4/0 → 1, 4/4 → 2, auch 1/0, 1/1 …) | Optionswert bekommt `sides` (1/2), im Payload als `sides` |
| Bohrungen nach Bohrkontur (I8 b, abgestimmt 2026-12-04) | Proba zählt in der PDF die Bohrkontur (Volltonfarbe „Bohrung“, nur Linie) und schreibt `contours` {hole, cut} an den Upload und ins Payload `ldProba.contours` der Position (beim Anhängen/Tauschen), danach Neuberechnung des Warenkorbs. Im Browser `ldProba:analysis` {productId, lineItemId, uploadId, contours}; auf `ldMensura:analysisRequest` {productId} sendet Proba den letzten Stand erneut. Proba warnt bei `hole.count_mismatch` gegen `holes.count` | Mensura: Optionen und `configuration.holes = {count, source (auto\|manual), diameterMm, edgeMm}`, Lage aus dem Optionswert `holePattern` (corners\|even\|top\|bottom\|contour); Payload `ldMensura.holes = {pattern, perPiece, total, countSource (fixed\|manual\|file\|pending), diameterMm, edgeMm}` (Mensura-Vertrag main dd07b92). Proba vergleicht mit `ldMensura.holes.perPiece` bzw. `configuration.holes.count` und `diameterMm`, liest `payload.ldProba.contours.hole.count` im CartProcessor (fehlt/null → manuelle Eingabe bzw. „frei, automatisch“ nicht bestellbar). Ab Proba 0.8.2 / Mensura 66e1fe6 (i8-10 a): Mensura rechnet je Motiv aus `contours.hole.pages[] {page, motif, count}` (`holes.perMotif`, total = Σ je Motiv × Stück je Motiv); `perPiece` = höchste Zahl nur zur Anzeige; weniger Einträge als Motive oder count null → höchste Zahl bzw. pending mit Hinweis. Ab Proba 0.8.3: `ldMensura:configurationChange` liefert zusätzlich `detail.holes` (wie `ldMensura.holes`, null ohne Bohrung); Proba schickt es als `target.holes` an `/ld-proba/quick-check` und warnt so schon im Konfigurator bei festem Bohrbild. Mensura baut nach den Antworten I8-1…6 |
| Druckangaben `print` (m25-1 a, Entwurf Proba 0.9) | Proba liest Seiten und Weiß aus Mensuras festem Feld je Optionswert: Payload `ldMensura.print` {sides 1\|2\|null, white none\|partial\|full\|null, whiteOrder under\|over\|only\|null} (Mensura-Vertrag main 5450a82, je Optionswert gepflegt; je Feld null, fehlend oder unbekannt = Rückfall) bzw. im Konfigurator `ldMensura:configurationChange` `detail.print` → `target.print`. Rückfall ohne Feld: Farbigkeit `4-4`/`5-5-*` = 2 Seiten. Neue Regel `white.missing` bei Weiß partiell ohne Volltonfarbe „Weiss“/„White“. Mehrere Dateien: ein `ldProba:analysis` je Position mit der Summe aller Teile | Mensura (Feld und Startwerte, Hinweistexte an den Optionswerten) |
| Daten-Option (Q5) | Optionsgruppe **„Daten“** mit den Werten Kein Datencheck / Mit Datencheck / Übernahme offener Daten (Preise in Mensura) | Werte bekommen einen technischen Schlüssel `checkOption` = `none` / `check` / `takeover` |
| Pflicht-Sichtung (Q17) | wird **in Proba** am Prüfprofil gepflegt („immer manuell prüfen“, z. B. Roll-ups) | nichts |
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
  den `CustomerApprovalService` bereit (3.1).
- Neue Daten aus dem Portal: dieselbe Proba-Store-API wie im Shop (Upload + `attach` an eine Bestellposition).
  Ab pp-s3-8 a (Benutzer, Runde 22): auch bei „Neue Daten“ beim Nachbestellen. Die Portal-App ruft direkt
  `/store-api/ld-proba/account/order/{orderId}/artwork` (`canUpload`, `exchange`, `nextAction`, `uploadBlockedReason`),
  die Upload-Kette `/store-api/ld-proba/upload…` (Start mit `target.orderLineItemId`, damit die Schnellprüfung die
  Sollwerte der Position nutzt) und `…/account/line-item/{id}/attach` (`uploadId`, `currentVersionId`, Kundenfreigaben).
- **Kollegen im Firmenkonto (Stufe 4c, Store-API 0.9.2, Benutzer 2026-12-09):** Der Dienst des Portals
  `ld_partnerportal.customer_scope` (public, `customerIds(string $customerId, string $permission): array`) liefert die
  Kunden-IDs, deren Bestellungen der Kunde sehen bzw. bearbeiten darf; Proba holt ihn über `container->has()` (Klasse
  `CompanyScope`) und ruft ihn nur mit `orders.read` (Bestellliste, Druckdaten, Position, Datei ansehen) bzw. `approvals.read`
  (Upload-Start mit `target.orderLineItemId` und `attach`; die Buchhaltung lädt keine Druckdaten hoch, Benutzer 2026-12-10,
  Partnerportal-Vertrag 11.13) auf. Freigabe-Ansicht und -Entscheidung der Store-API bleiben beim
  Besteller; das Portal entscheidet über `CustomerApprovalService` (3.1). Ohne Portal, bei Fehler oder ungültiger Antwort
  gilt nur der Besteller. „Ändern mit Datei“ bei offener Freigabe läuft über die Entscheidung „Ablehnen mit neuer Datei“
  (`decideById` mit `uploadIds[]`), nicht über `attach` (409 `PROBA__UPLOAD_NOT_ALLOWED`).
- **Nachbestellung im Warenkorb (0.8.4):** Proba liest das Payload `ldPartnerportalReorder` {sourceOrderId, sourceLineItemId,
  artwork} der Warenkorbposition nach dem Namen. Bei `reuse` und übernehmbaren Daten zeigt der Druckdaten-Block statt der
  Pflichtfrage „Druckdaten aus Bestellung {Nr.} werden übernommen ({Dateiname})“; `new` wie bisher.
- Anzeige: Dateien mit Version, Vorschau, Checkliste in Kundensprache, Kommunikation (Fehlermeldungen, Rückfragen).

### 3.1 Freigaben für das Partnerportal: `CustomerApprovalService` (Entwurf 0.1, Benutzer 2026-12-01)

Öffentlicher Dienst (Service-ID = Klasse) für Plugins, die Freigaben **für angemeldete Geschäftskunden** zeigen und
entscheiden, z. B. das Partnerportal (`sw6-partnerportal/docs/stufe-2-plan.md` 3). Es gibt **eine** Kundenprüfung in
Proba: Die Bestellung muss einem der übergebenen `customerIds` gehören (`order_customer.customer_id`, Live-Version),
sonst gilt die Freigabe als nicht gefunden. Das Kundenkonto (Store-API 0.7) nutzt dieselbe Prüfung mit dem einen
angemeldeten Kunden. Rechte, Bereich und Firmenkonto prüft das aufrufende Plugin vorher. Entscheidungslogik, Wortlaut
mit Hash, Hinweis-Bestätigungen, Protokoll und Ereignisse bleiben in Proba, genau wie beim Mail-Link.

Aufruf nur, wenn Proba aktiv ist: Service `Lohndruckerei\Proba\Service\Account\CustomerApprovalService` aus dem
Container holen (`on-invalid="null"`), keine Composer-Abhängigkeit, keine Proba-Klassen in Typangaben.

```php
list(array $customerIds, array $filter, Context $context): array
// filter: state 'open' (Vorgabe) | 'decided' | 'all', page ≥ 1 (Vorgabe 1), limit 1–100 (Vorgabe 25)
// → ['items' => list<ApprovalListItem>, 'total' => int, 'page' => int, 'limit' => int]

viewById(string $approvalId, array $customerIds, SalesChannelContext $context, ?string $fileBase = null): array
// → approval.schema.json; proof.preview.fileUrl = $fileBase . '/file' (Route des Aufrufers), ohne $fileBase null

fileById(string $approvalId, array $customerIds, SalesChannelContext $context): array
// → ['stream' => resource, 'fileName' => string, 'mimeType' => string, 'size' => int] Datei des Korrekturabzugs

decideById(string $approvalId, array $customerIds, array $body, SalesChannelContext $context, ?string $ip = null, ?string $fileBase = null): array
// Body wie POST /ld-proba/approval/{token}/decide (decision, versionId, approvalTextHash, acknowledgements[], name, comment)
// → neuer Stand wie viewById
```

**3.1.1 (Ergänzung, rückwärtsverträglich, Wunsch des Partnerportals 2026-12-02)**: `viewById` und `decideById`
liefern zusätzlich `orderId` und `lineItemId` (Bestellposition) neben den Feldern aus `approval.schema.json`.

**ApprovalListItem**: `approvalId`, `orderId`, `orderNumber`, `lineItemId`, `label`, `position`, `versionNumber`,
`fileName`, `state` (wie `approval.schema.json` state: `open`, `approved`, `rejected`, `expired`), `requestedAt`,
`expiresAt`, `decidedAt` (null, solange offen). Je Position nur der jüngste Korrekturabzug; überholte (`superseded`)
fehlen. `open` = state open; `decided` = approved oder rejected; `all` = alle vier. Sortiert: offen zuerst nach
`expiresAt` (bald ablaufend oben), dann entschiedene nach `decidedAt` absteigend.

**Fehler**: Der Dienst wirft `Lohndruckerei\Proba\Service\Upload\UploadException` mit den öffentlichen Eigenschaften
`statusCode`, `errorCode`, `textKey`, `params`, `meta` (lesbar ohne Typangabe). Codes:
- 404 `PROBA__APPROVAL_INVALID`: unbekannt, fremd (kein `customerIds`-Treffer) oder leere `customerIds`
- wie decide: 409 `PROBA__APPROVAL_SUPERSEDED` (mit `meta.approval`), 409 `PROBA__APPROVAL_TEXT_CHANGED`,
  410 `PROBA__APPROVAL_DECIDED`, 410 `PROBA__APPROVAL_EXPIRED`, 422 `PROBA__APPROVAL_MISSING`, 422 `PROBA__COMMENT_REQUIRED`
- Ablehnen mit neuer Datei (seit 2026-12-09): `uploadIds[]` (oder `uploadId`) im Body wie bei der Entscheidung per Link; Kommentar freiwillig, `acknowledgements`/`distribution`/`answers` wie bei `attach`. 422 `PROBA__UPLOAD_NOT_ALLOWED` nur bei Positionen, die keine neuen Daten mehr annehmen (Status `NO_UPLOAD`)
- Den Text für den Kunden liefert `Lohndruckerei\Proba\Service\Text\ProbaTexts::get($textKey, $locale, $params)` bzw.
  das aufrufende Plugin aus eigenen Snippets nach `errorCode`.

**Protokoll und Quelle**: Entscheidung mit `channel: portal` („Kunde im Partnerportal“), Hinweis-Bestätigungen mit
Quelle `portal`, Akteur Kunde mit der `customerId` der Bestellung (Annahme A1). Ereignisse wie beim Mail-Link
(`proba.artwork.approved` mit `source: customer`, `proba.artwork.approval_declined`). Danach ist auch der Mail-Link
entschieden (dieselbe Freigabe).

**Annahmen (bis zur Bestätigung durch den Benutzer, leicht änderbar)**
- A1: Im Protokoll steht die `customerId` der Bestellung, nicht der handelnde Portal-Benutzer; ein Feld
  `actorName` (Name aus dem Portal) kann der Aufrufer später über `body.name` hinaus ergänzen.
- A2: `fileById` gibt statt der Datei-ID die Datei als Strom zurück, weil das Portal die Datei-ID ohne Proba-Interna
  nicht lesen könnte.
- A3: Je Position nur der jüngste Korrekturabzug in der Liste (überholte fehlen).

## 4. Opus (Produktion)

| Thema | Vorschlag |
|---|---|
| Übergabe | Proba-Mitarbeiter klickt „An Produktion übergeben“ → Status `released`, Event `proba.artwork.released` (Ziel intern, Version, Dateien mit `kind` artwork/job_sheet, Archiv-ID und Vorschau vorerst null). Opus legt den Job an, die Station „Datenprüfung“ ist damit erledigt; Laufzettel aus Opus (`uebergabe.md` 5.). **Umgesetzt**: Proba a52052e/fbca565, Opus-Subscriber sw6-opus 30a3866 |
| Datentausch (Q3, Q31) | Vor dem Produktionsstart ersetzt Proba direkt. Danach `proba.artwork.exchange_requested` → Opus hält den laufenden bzw. nächsten Schritt an („Klärung Datentausch“); `exchange_decided` `declined` → Opus gibt frei; `accepted` → Job bleibt angehalten („Neue Daten in Prüfung“), bis das nächste `released` mit dieser `versionId` kommt. **Umgesetzt**: Proba ba4493a, Opus f68f0b1 (durchgehend getestet im Proba-Shop-Test, Ablauf opus, 9fb1309) (`uebergabe.md` 5.1) |
| Rückmeldung | **Umgesetzt in sw6-opus 6efdd46**: Ereignis `opus.job.started` genau einmal je Job, sobald der erste Schritt nach der Datenprüfung beginnt (Klasse `OpusStepEvent`: `getJobId`, `getJobNumber`, `getOrderId`, `getOrderLineItemId`, `getStepId`, `getStationId`); ab dann kein direkter Tausch mehr. Lesend `Lohndruckerei\Opus\Service\JobStatusProvider::forLineItem($lineItemId, $ctx): ?{lineItemId, jobId, jobNumber, status, started, currentStation: ?{id, name, shortName}, startedAt}`, dazu `forOrder()` und `forLineItems()`. In Proba lose einbinden (`on-invalid="null"`) |

## 5. Ordo
- Ordo-Status `artwork_check` liest `ArtworkStatusProvider`; Proba-Ereignisse bewegen den Ordo-Status.
- **Zahlungstor (Ordo E30, Benutzer ordo-14 a, abgestimmt 2026-12-05, Admin-API 0.12 Entwurf)**: Bei Vorkasse beginnt
  die Prüfung erst nach Zahlungseingang oder Freigabe der ganzen Bestellung durch einen Mitarbeiter (in Ordo). Ordo
  entscheidet je Bestellung; Lesedienst Service-ID `ordo.payment_clearance`, `forOrder(orderId): array{cleared, reason,
  at}` (rechnet bei jedem Aufruf neu, unbekannt/Fehler = cleared). Proba fragt ihn in `createForOrder` (nur mit
  `container->has()`, keine Ordo-Klasse) und setzt sonst `paymentHold`. Ereignisse per Namen, Werte in
  `getValues()['payment']` {orderId, eventId, occurredAt, cleared, reason, actor}: `ordo.order.payment_cleared` →
  Kennzeichen löschen, Tiefenprüfung einplanen; `ordo.order.payment_withdrawn` → nur Positionen ohne begonnene Prüfung
  wieder anhalten, Rest als ignoriert protokollieren. Je eventId einmal. Kein eigener Proba-Status; Ordo zeigt
  „Wartet auf Zahlung“ selbst. Schnellprüfung und Upload laufen weiter. Ohne Ordo gilt alles als geklärt.
  Ordo-Vertrag: sw6-ordo `contract/zahlungstor` 597a7f2 (Admin-API 1.1, 5.3). Ergänzt von Ordo: `payment_withdrawn` kommt bei
  jedem Wechsel geklärt → nicht geklärt (auch Zahlung failed, refunded, chargeback ohne Freigabe von Hand); Proba hält
  dann ebenso nur Positionen ohne begonnene Prüfung wieder an. Bestellung ohne Zahlung = geklärt. „Als bezahlt
  markieren“ löst genau ein `cleared` mit reason `marked_paid` aus.
- **Freigabe-Tor (Ordo Schritt 6a, `sw6-ordo/docs/INTEGRATION.md` „Proba (Schritt 6a)“)**: Ordo liest den Stand nur
  über `ArtworkStatusProvider::forLineItem()`. Ereignisse `proba.artwork.*` sind nur der Anlass zum Neulesen, vor allem
  `proba.artwork.status_changed` (1.). Die Druckdaten-Hälfte des Tors öffnet bei `approved`. Rückfall ist der Abgleich
  `ordo:order:sync`.
- **Ziel und Umleitung (Übergabe, Q19)**: Ordo bestimmt den Lieferanten je Position (Standard aus dem LieferLotse oder
  umgeleitet) und bietet ihn lesend an (`PositionTargetProvider`, Ereignis `ordo.position.target_changed`;
  `docs/contract/uebergabe.md` 2.). Abgestimmt, noch nicht umgesetzt.
- **Archiv (Q21)**: Druckdaten-Archiv als Modul „Ordo Archiv“ in Ordo (`ArchiveService::store`, `ArchiveProvider`,
  Löschregel mit `ordo.archive.deleted`; `uebergabe.md` 5.), auch für Proba und Opus zugänglich. Abgestimmt, noch nicht umgesetzt.
- **Neuer Ordo-Status „Warten auf Druckdaten“** (Q1): bei `proba.artwork.awaiting`; verlassen bei `proba.artwork.received`.
  Der Liefertermin der Position wird dann aus dem Dateneingang neu berechnet (Mensura) und in Ordo aktualisiert.
- **Kundenservice-Aufgabe** bei `proba.artwork.reminders_exhausted` (nach drei täglichen Erinnerungen): „Kunden wegen
  Druckdaten kontaktieren“, mit Sprung in die Proba-Akte. Ordo kann die Erinnerungen in Proba neu starten.
- **Offene Druckfreigabe (Q24)**: ebenso bei `proba.artwork.approval_reminders_exhausted` die Aufgabe „Kunden wegen
  Druckfreigabe kontaktieren“; Neustart über `ApprovalReminderService::restart($artworkId)` (public, lose).
  `proba.artwork.approval_expired` (Link abgelaufen, einmalig) ist für Ordo nur Anlass zum Neulesen; der Status bleibt
  `awaiting_approval`. Vertrag: `docs/contract/README.md` „Erinnerung an offene Druckfreigaben“.
- **Stand Ordo (sw6-ordo 6135a25)**: Ordo hat noch keine Aufgabenliste. Beide Kundenservice-Aufgaben (fehlende Daten,
  Druckfreigabe) kommen erst mit ihr; bis dahin sieht der Kundenservice die Positionen nur über ihren Status.
- **Übernahme offener Daten**: Auch Ordo-Mitarbeiter (Kundenservice) dürfen den Korrekturabzug an den Kunden senden
  (Proba-Service `ApprovalService::request()`, Recht `ld_proba.editor` oder `ld_ordo.service`).
- Arbeitsplatz Datenprüfung: **eigener Proba-Vollbild-Arbeitsplatz** `#/proba/<bereich>` (KONZEPT 3.6). Der
  Ordo-Bereich „Datenprüfung“ (`ld_ordo.artwork`) zeigt nur die Liste mit Status und verlinkt jede Position in die
  Proba-Akte (`#/proba/pruefung/akte/<artworkId>`). In Ordo abstimmen: dort ist bisher eine eigene Prüf-Warteschlange vorgesehen.
- **Einsprung von außen (Ü1, seit 2026-12-08):** `#/ld-proba/proba?order=<orderId>[&lineItem=<lineItemId>]`
  (gleichwertig `#/proba?order=…`). Genau eine Akte → die Akte; mehrere → Archiv mit Suche nach der Bestellnummer;
  keine → leerer Zustand „Keine Druckdaten zu diesem Auftrag“. Gesucht wird über die Entity-API
  (`ld_proba_artwork.orderId`/`orderLineItemId`, Recht `ld_proba.viewer`), nicht über die Admin-API.
  Rechts in der Kopfkarte der Akte stehen Sprünge zu Ordo, Opus (`#/opus?term=<Bestellnr>-<Pos>`) und zur Bestellung,
  nur wenn das jeweilige Plugin installiert ist (DESIGN 7.15).
- Rechte: Rollenvorschlag „Ordo – Datenprüfung“ sollte die Proba-Rechte `ld_proba.viewer/editor/release` enthalten,
  wenn Proba installiert ist.
- **Stationen Stufe 2 „Eine Akte, ein Weg“ (Ordo-Vertrag 1.22, `admin-api.md` 5.13.12, umgesetzt auf `arbeitsplatz/stationen-2`)**.
  Proba hört nur auf Namen (`StationSubscriber`, keine Ordo-Klasse); ohne Ordo kommt nichts davon.
  - `ordo.station_types.collect`: Typen `proba.inbox` (Eingang), `proba.check` (Prüfen, `configSchema` `checkProfileIds` (ids) und
    `catchAll` (bool), P3), `proba.customer` (Kundenfreigabe = Proba-Liste „Ausgang“), `proba.release` (Übergabe = Proba-Liste
    „Freigabe“). Vorschläge: je Typ einer, „Prüfen (alle übrigen)“ (`catchAll`) und „Prüfen <Profil>“ je aktivem Prüfprofil.
  - `ordo.position_path.collect`: Abschnitt `artwork` mit vier Schritten `proba:inbox` → `proba:check` → `proba:customer` →
    `proba:release` (Beschriftung Eingang, Prüfen, Kundenfreigabe, **Übergabe** statt „Ausgang“, weil Probas Liste „Ausgang“ die
    Kundenfreigabe ist). `skippable: false`; Zahlungstor → Schritt `blocked`; Hinweis bei offener Anfrage. `stationIds`: Stationen des
    eigenen Typs und die Stationen „Liste“ des Proba-Arbeitsplatzes (`list:ld.proba.workspace/<bereich>`); Prüfen nach Prüfprofil,
    sonst die Auffangstation(en). Knöpfe: Prüfen `forward` (= Freigeben, nicht während `checking`), Kundenfreigabe kein `forward`,
    `back`/`move` nur zurück in die Prüfung (bei Rückfrage/Fehlermeldung), Übergabe `forward` (= Übergeben,
    `privileges.forward` `ld_proba.release`, P2) und `back`/`move` („Neu prüfen“); Fachaktionen `specific:upload` („Korrigierte
    Version hochladen“, P4) und `specific:download`. Datentausch (`exchange_requested`) entscheidet nur die Proba-Akte.
  - `ordo.position_path.execute` (Plugin `proba`): `forward` → `approve` bzw. `release` (Ziel wie bisher aus Ordo), `back`/`move`
    → `manual_review` (`in_work` bei Übernahme). Proba prüft Stand, Zahlungstor und Rechte selbst und antwortet mit `fail()` und
    Text. Protokoll `artwork.path_action`.
  - `ordo.artwork.request` → `ld_proba_artwork.external_request` (offen), Position steht im Eingang („Anfrage von außen“, Zähler
    `areas.eingang.requests`). Entscheidung in der Akte (Admin-API `artwork/{id}/request/decide`): `accepted` → neue Prüfrunde
    (`manual_review` aus Kundenfreigabe, Freigabe oder übergeben; Eingang/Prüfung bleiben), `declined` mit Begründung. Antwort
    Flow-Ereignis **`proba.artwork.request_decided`** (`getValues()['artwork']`: id, status, orderId, lineItemId, requestId,
    positionId, decision, note, actor {type, userId, name}, eventId, occurredAt). Hat Proba zu der Position keine Druckdaten, lehnt
    Proba sofort ab (sonst bliebe die Position bei Ordo angehalten). Protokoll `artwork.request_received`/`_decided`.
  - Browser: `registerStationType` für die vier Typen (Ziel = Proba-Liste, Prüfen mit `?profiles=`; Zähler über
    `workspace/counts` bzw. `stations/check-counts`; `actions` mit den Handlern `proba.upload`/`proba.download`). Die Proba-Akte zeigt
    Ordos Leiste `lo-order-panel` mit `station-id` und lädt nach `changed` neu.
  - Offen (nicht im Vertrag): Probas eigener Knopf „Übergeben“ in der Akte prüft Ordos Halt (`on_hold`) nicht; gesperrt ist die
    Übergabe bei angehaltener Position nur über Ordos Leiste.
- **Stationen Stufe 5 „Startseiten mit echten Zahlen“ (Ordo-Vertrag 1.25, `admin-api.md` 5.16.4, umgesetzt auf
  `arbeitsplatz/stationen-5`)**. Nur ergänzt; Probas eigene Verträge (Store-/Admin-API, Übergabe) ändern sich nicht.
  - `ordo.home_tiles.collect` (Zuhörer im `StationSubscriber`, nur der Name, Typ-Hinweis `object`; Regeln `HomeTileRules`, Abfrage
    `HomeTileService`). Proba liefert nur, wenn die Startseite **eigene** Stationen hat (`plugin` `proba`, Typ `proba.*` oder
    `list:ld.proba.workspace/<eingang|pruefung|ausgang|freigabe>`) und `getContext()->isAllowed('ld_proba.viewer')` stimmt; jede Kachel
    trägt zusätzlich `privilege` `ld_proba.viewer`. Rollengruppe `artwork`.
  - Kennzahlen (ohne Station, `format` number, Texte als Snippet-Schlüssel `ld-proba.home.*`):
    | `key` | Wert | `state` | Abschnitt | `to` |
    |---|---|---|---|---|
    | `proba.to_check` „Zu prüfen“ | Bereich Prüfung (`checking`, `manual_review`, `in_work`) | `warn`, wenn dort etwas überfällig ist | `metrics` | `ld.proba.workspace` `{area: pruefung}` |
    | `proba.waiting_customer` „Wartet auf Kunde“ | Bereich Ausgang (`customer_action`, `question`, `awaiting_approval`) | wie oben | `metrics` | `{area: ausgang}` |
    | `proba.overdue` „Überfällig“ | Liefertermin der Position (`ldDeliveryDate`) vor heute, alle offenen Bereiche | `err` bei Überfälligen, `warn` bei nur heute fälligen, sonst `ok` | `attention`, sobald etwas überfällig ist, sonst `metrics` | Bereich mit den meisten, `?urgency=overdue` bzw. `today` |
    Zeilen (`rows`): bei „Überfällig“ je Bereich die Anzahl (mit Sprung) und „Heute fällig“; bei den beiden anderen „Überfällig“/„Heute fällig“.
  - Je eigener Station hängt `proba.station_due` an der Zählerkachel („Überfällig“ `err` bzw. „Heute fällig“ `warn`, Sprung in die
    Liste mit `urgency`), nur wenn es dort etwas gibt. Prüfstationen zählen nach Prüfprofil wie im Auftragsweg (P3: passende
    Station, sonst Auffangstation unter den Stationen dieser Startseite).
  - Zählung wie die Zähler des Arbeitsplatzes: angehaltene Positionen (Zahlungstor) und offene Anfragen von außen im Eingang,
    Übergebene nie. „Heute“ in der Zeitzone der Startseite (`getTimeZone()`). **Eine** SQL-Abfrage für alle Kacheln und Stationen;
    Fehler → Log „Proba: Kacheln der Startseite nicht geliefert“, Ordos übrige Kacheln bleiben.
  - Mail/Anrufen (DESIGN 7.24, `ldd-contact`): Proba hat in der Administration keine eigenen `mailto:`-/`tel:`-Links; nichts umzustellen.
- **Stationen Stufe 6 „Kundenservice“: Datenservice vorschlagen (Ordo-Vertrag 1.26, `admin-api.md` 5.17.4/5.17.8, E20,
  Proba-Admin-API 0.14, umgesetzt auf `arbeitsplatz/stationen-6`)**. Nur ergänzt (Nachtrag).
  - Fachaktion „Datenservice vorschlagen …“ in der Akte (`lp-data-service-modal`), nur mit `ld_proba.editor`, nur mit Druckdaten und
    Bestellung, nicht während des Zahlungstors: Notiz Pflicht, Minuten optional (1–1440). Route `artwork/{id}/data-service`.
  - Ereignis **`proba.artwork.data_service_suggested`** (`getValues()['artwork']`: id, status, orderId, lineItemId, lineItemLabel,
    minutes|null, note, actor {type, userId, name}, eventId, occurredAt) → Ordo legt die Aufgabe `data_service_suggested` (Bereich
    `service`) „Datenservice mit dem Kunden abstimmen“ an. Protokoll in der Proba-Akte `artwork.data_service_suggested`.
  - **Nie automatisch berechnen:** Proba ändert weder Bestellung noch Stand. Nachberechnet wird nur nach Absprache mit dem Kunden,
    von Hand in Ordo (Recht `ld_ordo.charge`, Pecunia `OrderChargeService`). Das Ereignis ist bewusst nicht im Flow Builder
    auswählbar (keine Kundenmail), nicht in der Store-API. Ohne Ordo bleibt nur der Protokolleintrag.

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
| Lieferanten je Material (Q19) | Je Material (Mensura-ID, lose) mehrere mögliche Lieferanten mit einem Standard; interne Produktion als Lieferant „INTERN“ (Kennzeichen intern) | **umgesetzt** in sw6-lieferlotse 0.13.0 (52fce29): `ld_supplier_material`, `MaterialSupplierProvider`, Feld `ld_supplier.internal`, fester Lieferant „INTERN“. **Umgesetzt** in 0.14.0 (7ffef2f): `artwork_mode`, `SupplierArtworkService::interfacesFor()` und `send()` mit `lieferlotse.artwork.sent/.failed` (`uebergabe.md` 2. und 5.) |

## Kundenkonto neben Ordos Auftragsstand (Volltest 3, W-6 und W-11)

- Führt Ordo den Auftrag (`order.extensions.ldOrdoProgress.tracked`), zeigt Proba den Stand `released` („In der Produktion“) weder in der
  Bestellübersicht noch an der Position; der Stand kommt dann allein von Ordo.
- Nach der Antwort auf eine Rückfrage blendet Proba Ordos veraltete Zeile `li.ld-ordo-progress[data-ld-ordo-stage="question"]` derselben
  Bestellung aus (Markierung laut Ordo stabil), bis die Seite neu geladen wird.

## „Verschieben“ in die Datenprüfung (Ordo-Vertrag 1.52, 5.34)

| Was | Proba |
|---|---|
| Annahme | `ordo.position_path.execute` mit `moveId` (`relocate` bzw. `move`): Position ohne Annahme in die Prüfung (`MoveService`), Kennzeichen in `ld_proba_artwork.move_state`; `getUndoOfMoveId()` stellt den Status davor her, solange nicht weitergearbeitet wurde. Kein Proba-Recht nötig, das prüft Ordo |
| Freigaben | Eine Kundenfreigabe bleibt gültig; keine automatische Übergabe, solange die Verschiebung läuft. Sie endet mit Übergabe, Korrekturabzug, Rückfrage oder Datenanforderung |
| Stationen | `section: artwork`; Ziel sind nur Eingang und Prüfen (`acceptsMove`), gesperrt ohne Druckdaten und wenn die Position schon in Eingang oder Prüfung liegt (es änderte sich nichts; angehaltene oder weitergereichte Positionen dürfen zurück), Warnung wenn der Lieferant die Dateien hat |
| Ereignisse | `addStartEvents` (`approved`, `rejected`, `question`, `approval_requested`, `released`), `addCustomerEvents` (`question`, `rejected`, `approval_requested`, `customer_acted`). Alle `proba.artwork.*` tragen zusätzlich `values['proba']` = {`lineItemId`, `actor.type`} |
| Neu | `proba.artwork.customer_acted` (nur für Ordo, nicht im Flow Builder): der Kunde hat freigegeben, abgelehnt, hochgeladen oder einen Datentausch angefragt |
| Eingefroren (`ordo.move_info->forLineItems`) | keine Erinnerungen und keine Meldung „Link abgelaufen“ (wird nachgeholt), Statusmeldung ohne Flow Builder, Kundenkonto, Portal und Store-API zeigen den Stand davor und nehmen keinen Upload an |
| Arbeitsplatz | Eingang, Listen (mit Mehrfachauswahl) und Akte zeigen den Werkzeugkasten (DESIGN 7.53: `ldd-station-actions`, in der Sammelleiste `ldd-position-tools`) und `ldd-move-note`. `ordo` {positionId, moveIn, moveButton, returnButton} kommt aus `ordo.move_info` (Ordo 1.53.7) und wird unverändert durchgereicht; dazu `changedSinceApproval` (Warnung in der Akte) |
