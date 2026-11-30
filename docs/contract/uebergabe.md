# Übergabe an Produktion und Lieferanten (Stufe 5) – Entwurf 0.1

Stand: 2026-11-30 · **Entwurf zur Abstimmung** mit Benutzer, Ordo, Opus und LieferLotse. Grundlage: KONZEPT 2.8, 3.7,
K3/W4, L1–L8, Q3, Q7, Q14, Q15; INTEGRATION.md Abschnitte 4 (Opus), 5 (Ordo), 6 (LieferLotse).
Erst nach Freigabe wird umgesetzt. Nur erweitern, nie brechen; jedes Plugin bleibt allein lauffähig.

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

Neue Daten nach `released` nimmt Proba nur als Anfrage zum Datentausch an (KONZEPT 3.4) – eigener Schritt nach diesem Entwurf.

## 2. Ziel je Position (intern oder Lieferant)

| Quelle | Vorschlag |
|---|---|
| **Ordo** (Auftragsverteilung, `ld_ordo_position.target/supplierId`) | Ordo bietet einen lesenden Dienst an, z. B. `PositionTargetProvider::forLineItem($lineItemId): ?array` → `{target: internal|supplier, supplierId, supplierName, source}`. Proba fragt ihn lose ab (Dienst vorhanden? sonst weiter unten) |
| ohne Ordo | Lieferant aus dem Mensura-Payload der Position (`ldMensura.calculation`/Lieferant, wenn Mensura ihn dort führt), sonst intern |
| Mitarbeiter | kann das Ziel im Arbeitsplatz vor der Übergabe ändern (Opus ↔ Lieferant, Lieferant wählen); wird protokolliert |

## 3. Admin-API (Erweiterung admin-api.yaml auf 0.2)

| Route | Recht | Wirkung |
|---|---|---|
| `POST /_action/ld-proba/artwork/{id}/approve` `{versionId, note?}` | `ld_proba.editor` | `manual_review`/`in_work` → `approved`; prüft: keine offenen Fehler in der Checkliste (sonst 409 `PROBA__CHECKLIST_OPEN` mit den Punkten); Ereignis `proba.artwork.approved` (`automatic: false`) |
| `POST /_action/ld-proba/artwork/{id}/release` `{versionId, target: opus|supplier, supplierId?, channel?}` | `ld_proba.release` | `approved` → `released`; bildet das Paket, übergibt (4./5.), legt `ld_proba_handover` an; Ereignis `proba.artwork.released` |
| `POST /_action/ld-proba/handover/{id}/resend` | `ld_proba.release` | erneut senden (z. B. nach SFTP-Fehler) |
| Akte (`GET …/artwork/{id}`) | `ld_proba.viewer` | neu: `target` (Vorschlag aus 2.), `handovers[]` (Ziel, Lieferant, Weg, Version, Status, gesendet/abgerufen am, Download-Link, Fehler), `allowedActions` um `approve`, `release`, `resend` |
| Liste `freigabe` | `ld_proba.viewer` | zusätzlich Ziel und Übergabe-Status; Fehler (z. B. SFTP nicht erreichbar) als `urgency`/`nextAction` (L8) |

## 4. Paket (L1, L5)

- **Dateien** der freigegebenen Version, einheitlich benannt: `{Bestellnummer}_{Position}_{Motiv}_{Stück}x_{Breite}x{Höhe}.{Endung}`
  (Vorlage je Lieferant später über LieferLotse, Q14). Mehrseitige PDF bleibt eine Datei; Aufteilung und Antworten
  (z. B. Rückseite gleich) stehen im Auftragsblatt.
- **Auftragsblatt** (PDF, mit Shopware/dompdf erzeugt): Bestellung, Position, Konfiguration, Stückzahl, Aufteilung je
  Seite, Antworten, Konturfarbe, Vorschau (wenn vorhanden), Prüfergebnis/Checkliste, Kundenfreigaben.
- **Ablage** im privaten Dateisystem `ld-proba/handover/{handoverId}/`, damit jederzeit erneut gesendet werden kann.
- **Download-Link** für Lieferanten: signiert, ohne Login, 14 Tage gültig (Vorschlag), einzeln oder als ZIP;
  Storefront-Route `GET /ld-proba/supplier-download/{token}` (und `/{token}/{datei}`); jeder Abruf wird protokolliert
  (`proba.artwork.handover_downloaded`). Neue Version oder Datentausch sperrt den alten Link (L6).

## 5. Wege der Übergabe

### Opus (interne Produktion, X2)
- Proba sendet `proba.artwork.released` mit `artwork.target = opus` und `artwork.files[] = {name, path (privates
  Dateisystem), sha256, pageCount, distribution, answers}`, dazu Bestellung und Position.
- Opus legt den Job an bzw. gibt die Station „Datenprüfung“ frei; Opus meldet später `opus.job.started` (ab dann nur
  noch Datentausch über Klärung, Q3).
- Lesend zusätzlich `ArtworkFileProvider::releasedFiles($lineItemId)` (INTEGRATION.md 1) für Opus und LieferLotse.

### Lieferant über den LieferLotse (X5, Zweck `artwork_out`)
| Fall | Vorschlag | Änderung im LieferLotse |
|---|---|---|
| Lieferantenbestellung **noch nicht** gesendet | Proba hört auf `SupplierOrderBuiltEvent` und hängt für freigegebene Positionen die Download-Links an (`addArtworkFile(name, url)`) | keine (besteht) |
| Lieferantenbestellung **schon** gesendet (Daten kamen später) | Proba ruft `SupplierArtworkService::send(supplierId, orderId, files[{name, path, url}], ?interfaceId)` → `TransportResult`; LieferLotse wählt die aktive Schnittstelle `artwork_out` (Mail mit Link / SFTP in den Ordner des Lieferanten / Portal: Aufgabe „manuell hochladen“) | **neu**, mit LieferLotse abstimmen; Ereignisse `lieferlotse.artwork.sent` / `.failed` |
| ohne LieferLotse | Mitarbeiter lädt das Paket herunter oder kopiert den Download-Link | – |

Proba sendet nie selbst an Lieferanten; Zugangsdaten bleiben im LieferLotse.

## 6. Datenmodell `ld_proba_handover` (KONZEPT 4)

`artwork_id`, `artwork_file_id` (Version), `target` (`opus`/`supplier`), `supplier_id` (lose), `channel`
(`event`/`order_attachment`/`mail`/`sftp`/`portal`/`manual`), `files` (JSON: Name, Pfad, sha256), `link_token_hash`,
`link_expires_at`, `status` (`prepared`, `sent`, `failed`, `downloaded`, `superseded`), `result` (JSON aus
`TransportResult`), `sent_at`, `downloaded_at`, `superseded_by_id`, `user_id`, Zeitstempel. Jede Änderung zusätzlich im
Protokoll `ld_proba_log`.

## 7. Ereignisse (Flow Builder, lose für andere Plugins)

`proba.artwork.released` (Ziel, Lieferant, Dateien, Download-Link) · `proba.artwork.handover_sent` ·
`proba.artwork.handover_failed` (Fehlertext; Aufgabe im Arbeitsplatz, L8) · `proba.artwork.handover_downloaded`.

## 8. Offene Fragen

| Nr. | Frage | Vorschlag |
|---|---|---|
| Q19 | Woher kommt das Ziel (intern/Lieferant)? | Ordo-Dienst `PositionTargetProvider` (2.); ohne Ordo Mensura bzw. intern; Mitarbeiter kann ändern |
| Q20 | Wer darf freigeben, wer übergeben? | Freigeben `ld_proba.editor`, Übergeben `ld_proba.release` (KONZEPT 3.6) |
| Q21 | Gültigkeit des Download-Links für Lieferanten | 14 Tage, Mitarbeiter kann verlängern bzw. neu senden |
| Q22 | Automatische Übergabe | erst per Klick (Q7, Q15); später je Lieferant bzw. Daten-Option einschaltbar |
| Q23 | Auftragsblatt: Inhalt und Aussehen | wie in 4.; Vorlage als Shopware-Dokument (anpassbar) oder festes PDF aus Proba |
