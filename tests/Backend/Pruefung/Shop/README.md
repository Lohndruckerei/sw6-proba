# Shop-Tests (Bereich Prüfung)

Ende-zu-Ende-Abläufe gegen den **lokalen Shop** im Container `shopware`. Ergänzen die schnellen Backend-Tests
(`bash .github/scripts/phpunit.sh`), die ohne Shop laufen und auch in der GitHub-Prüfung.

```bash
python3 -B tests/Backend/Pruefung/Shop/run.py
```

Abläufe: Upload in Teilstücken · Schnellprüfung mit Sollwerten und `quick-check` · Warenkorb mit Bestellsperre,
Kundenfreigaben, Aufteilung, mehrere Dateien je Position (nur PDF, höchstens `maxFiles`), Frage zur Rückseite · Bestellabschluss mit Einordnung (K3) und
Flow auf `proba.artwork.approved` · Tiefenprüfung bei „Mit Datencheck“ (eingeplant, Lauf, Checkliste, Befehl
`proba:deep-check --tools`) · Arbeitsplatz-Aktionen (abhaken, Rückfrage, fortsetzen, Fehlermeldung) mit Link
„Neue Daten hochladen“ und Mitarbeiter-Version · Akte, Listen, Zähler gegen die Vertrags-Schemas · Erinnerungen
(Werktage, Feiertag aus der Einstellung, nach drei an den Kundenservice, Neustart, Link aus der Erinnerung) · ab 0.9 (`test_parts`): zwei PDFs als Teile a/b, nach der Bestellung zusammengeführt,
`files.size_mismatch`, Versionsliste im Konto mit `baseNumber`, Übergabe mit `fileMode` parts (Teile und Auftragsblatt
in einem `proba.artwork.released`; Einstellung `handoverPartsSuppliers` nur für den Lauf gesetzt).

## Voraussetzungen
- Der Hauptordner `sw6-proba` steht auf dem zu testenden Stand, `plugin:update` und `cache:clear` sind gelaufen.
  Vorher den anderen Proba-Sitzungen „nehme Hauptordner“ schicken, danach „Hauptordner frei“.
- Mensura ist installiert (Musterprodukte Aluverbund und Folie), Admin-Zugang `admin`/`shopware`.
- Python 3; für die Schema-Prüfung optional `jsonschema` und `referencing`.

## Aufbau
- `lib.py` – Store-API und Admin-API, Gast-Bestellung, Mensura-Positionen, erzeugte PDF/JPG
- `kernel.php` – ruft Proba-Dienste über den Shopware-Kernel auf (wie die Admin-Controller des Arbeitsplatzes),
  als Benutzer ohne Admin-Rechte; hört die Ereignisse `proba.artwork.*` mit
- `run.py` – die Abläufe; legt Testkunden „Proba Shoptest“ an und räumt am Ende immer auf (Bestellungen, Kunden,
  eigene Uploads, Flows, Tags). Erinnerungen werden mit festen Zeitpunkten simuliert, keine echten Mails.
