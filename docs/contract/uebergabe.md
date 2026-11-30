# Übergabe an Produktion und Lieferanten (Stufe 5) – Entwurf 0.2

Stand: 2026-11-30 · **Entwurf 0.2**: Q19–Q23 vom Benutzer entschieden (Abschnitt 8); noch abzustimmen mit Ordo
(Ziel, Umleitung, Archiv), LieferLotse (Lieferanten je Material, „INTERN“) und Opus. Grundlage: KONZEPT 2.8, 3.7,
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

Entschieden (Q19): **Jedes Material hat mehrere mögliche Lieferanten, einer davon ist Standard.** Die interne
Produktion ist dabei ein eigener Lieferant mit dem Namen **„INTERN“** (Opus ist nur das Plugin zur
Produktionssteuerung, kein Lieferant). Weicht ein Auftrag vom Standard ab, wählt der Mitarbeiter **in Ordo** einen
anderen Lieferanten aus der Liste und startet damit die Umleitung. Proba wählt selbst nicht, sondern übernimmt das Ziel.

| Quelle | Regel |
|---|---|
| **LieferLotse** (Pflege) | Zuordnung Material (Mensura-ID, lose) → mögliche Lieferanten mit **Standard-Lieferant**; Lieferant „INTERN“ ist als intern gekennzeichnet (z. B. `internal: true`) |
| **Ordo** (Auftragsverteilung, Umleitung) | bestimmt den Lieferanten je Position (Standard oder umgeleitet) und bietet ihn lesend an, z. B. `PositionTargetProvider::forLineItem($lineItemId): ?array` → `{supplierId, supplierName, internal, redirected, source}` |
| **Proba** | fragt Ordo lose ab (Dienst vorhanden?), ohne Ordo den Standard-Lieferanten aus dem LieferLotse, ohne beides „intern“. `target` der Übergabe ist `opus`, wenn der Lieferant intern ist, sonst `supplier` |
| Mitarbeiter in Proba | sieht das Ziel in der Akte; ändern nur über Ordo (Umleitung). Ohne Ordo darf er es in Proba wählen (protokolliert) |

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

## 8. Entscheidungen (Benutzer, 2026-11-30)

| Nr. | Frage | Entscheidung |
|---|---|---|
| Q19 | Woher kommt das Ziel (intern/Lieferant)? | **Je Material mehrere Lieferanten mit einem Standard**, gepflegt im **LieferLotse**; interne Produktion ist der Lieferant **„INTERN“**. Umleitung auf einen anderen Lieferanten wählt der Mitarbeiter **in Ordo**; Proba übernimmt das Ziel (2.) |
| Q20 | Wer darf freigeben, wer übergeben? | **zwei Rechte**: Freigeben `ld_proba.editor`, Übergeben `ld_proba.release` |
| Q21 | Gültigkeit des Download-Links | **einstellbar** (Lieferant und Kunde getrennt, Vorgabe 14 Tage). Druckdaten-**Archiv** (Webserver, lokaler Server oder andere Ablage) als eigenes Modul **„Ordo Archiv“** in Ordo; Mitarbeiter von Ordo, Proba, Opus und die Leitung haben **immer** Zugriff und können herunterladen; das Archiv ist auch für Proba und Opus zugänglich |
| Q22 | Automatische Übergabe | **erst per Klick**, später optional automatisch (je Lieferant bzw. Daten-Option) |
| Q23 | Auftragsblatt | **Shopware-Dokument**, vom Benutzer anpassbar (4.) |

## 9. Offene Abstimmungen

| Mit | Thema |
|---|---|
| LieferLotse | Zuordnung Material → Lieferanten mit Standard; Lieferant „INTERN“ (Kennzeichen intern); `SupplierArtworkService` (5.) |
| Ordo | `PositionTargetProvider` mit Umleitung; Modul „Ordo Archiv“ und wie Proba Dateien dorthin meldet bzw. liest |
| Opus | Übernahme bei `target = opus` (Lieferant „INTERN“); Zugriff aufs Archiv |
