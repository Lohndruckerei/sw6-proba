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
| Ereignisse | Flow/Events `proba.artwork.uploaded`, `.quick_checked`, `.checked`, `.rejected`, `.question`, `.approval_requested`, `.approved`, `.released`, `.exchange_requested`, `.exchange_decided`, `.superseded` | alle, Mails |
| Store-API | `docs/contract/store-api.yaml` (Upload, Schnellprüfung, Lieferweg, Aufteilung, Konturfarbe, Status) | Storefront, Partnerportal |
| Datei der freigegebenen Version | Service `ArtworkFileProvider::releasedFiles($lineItemId)` (Pfad im privaten Dateisystem, Prüfsumme, Aufteilung) | Opus, LieferLotse |
| Payload `ldProba` an der Warenkorb-/Bestellposition | `{delivery, uploadIds, external, distribution, cutContourColor}` | Mensura (Verweis in `ldMensura.artwork`) |

## 2. Mensura (Konfigurator, Sollwerte)

| Thema | Vorschlag | Änderung in Mensura |
|---|---|---|
| Upload im Konfigurator (V1) | Proba hängt sich als eigener Block in die Konfigurator-Vorlage ein (Twig-Block `ld_mensura_configurator_artwork`, leer, wenn Proba fehlt) und schickt die `uploadIds` beim „In den Warenkorb“ mit | Block in `configurator.html.twig` vorsehen; Formularfeld `ldProba[...]` an die Position durchreichen |
| Vorschau / Teilung (V2) | Proba liefert Vorschaubild-URL, TrimBox/BleedBox in mm; Mensura zeichnet in F17 das Motiv als Hintergrund | JS-Ereignis `ldProba:preview` im Konfigurator empfangen |
| Sollwerte | `ConfigurationReader::fromLineItem()` bzw. Schnappschuss: Endformat (mm), Schnittart (`cutType`: rechteckig, Freiform …), Beschnitt-Soll, Motive, `perMotif`, Seiten je Motiv (Q6), Material, Teilung, max. Druckmaß, Prüfoption | Felder `cutType`, `bleedMm`, `pagesPerMotif`, `checkOption` im Payload ergänzen (F16) |
| Vor dem Warenkorb | Store-API `POST /store-api/ld-mensura/calculate` liefert dieselben Sollwerte für die Schnellprüfung im Konfigurator | nichts, nur lesen |
| Prüfoptionen (Q5) | Optionsgruppe „Datencheck“ (Basis/Profi) in Mensura mit Aufpreis; Proba ordnet Prüfprofile zu | Optionsgruppe anlegen (Daten, kein Code) |

## 3. Partnerportal

- Liest `ArtworkStatusProvider` und setzt `printFiles`, Status `checking`/`action_required` und `todo[].type = approval`
  daraus (bisher Fallback aus `ldMensura.artwork`).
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
- Arbeitsplatz Datenprüfung: **eigener Proba-Vollbild-Arbeitsplatz** `#/proba/<bereich>` (KONZEPT 3.6). Der
  Ordo-Bereich „Datenprüfung“ (`ld_ordo.artwork`) zeigt nur die Liste mit Status und verlinkt jede Position in die
  Proba-Akte (`#/proba/pruefung/akte/<artworkId>`). In Ordo abstimmen: dort ist bisher eine eigene Prüf-Warteschlange vorgesehen.
- Rechte: Rollenvorschlag „Ordo – Datenprüfung“ sollte die Proba-Rechte `ld_proba.viewer/editor/release` enthalten,
  wenn Proba installiert ist.

## 6. LieferLotse
- Freigegebene Druckdaten an Lieferanten: `SupplierOrder::addArtworkFile()`, Zweck `artwork_out`, Mail-Typ
  `ld_supplier_artwork` (bestehend).
