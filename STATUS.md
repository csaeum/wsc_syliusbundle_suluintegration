---
name: wsc-syliusbundle-suluintegration-status
description: "Erster Tag v2026-12-1 gesetzt, Forgejo- und GitHub-Release da; offen sind Reste von #5 und #7"
updated: 2026-12-22
---

# Status

## Aktueller Stand — 2026-12-22

**Aktives Issue:** #12 — Preisfilter für die Produktliste (Code, Tests und Doku fertig im Branch `feature/price-filter`, live geprüft)
**Nächster Schritt:** PR mergen, Akzeptanzkriterien in #12 abhaken; danach Sulu-Bundle #3 (Kategorieseite) gegen den fertigen Filter.
**Blocker / Offene Fragen:** #7 offen (Einrichtung mit frischem Projekt nur nach der Doku gegenprüfen).
**Stolperfallen:** Ein Join in der Unterabfrage des Filters brach zusammen mit `order[price]` oder dem Taxon-Filter den Paginator
(Alias-Kollision, 500) — Unterabfrage ohne Join lassen. Ein Tag-Push nutzt die Workflow-Datei des getaggten Commits; beim nächsten Tag prüfen,
ob das GitHub-Release automatisch entsteht.

## Streng beachten (prüft kein Test)

- Keine Geheimnisse in Repository, Logs oder URLs; das gemeinsame Geheimnis nur als Umgebungsvariable.
- Rücksprung-URL nur aus der Konfiguration.
- Neuer Tag: Prüfen, ob das GitHub-Release automatisch entsteht, sonst von Hand starten (Actions, „Release-Checks“, Eingabe `tag`).
