---
name: wsc-syliusbundle-suluintegration-status
description: "Erster Tag v2026-12-1 gesetzt, Forgejo- und GitHub-Release da; offen sind Reste von #5 und #7"
updated: 2026-12-23
---

# Status

## Aktueller Stand — 2026-12-23

**Aktives Issue:** #8 — Produktänderungen an die Sulu-Suche melden (Code, Tests, Doku fertig im Branch `feature/search-notifier`, im DDEV live geprüft)
**Nächster Schritt:** PR mergen, #8 schließen; danach #7 (Einrichtung mit frischem Projekt gegenprüfen).
**Blocker / Offene Fragen:** keine. Tag erst auf Zuruf.
**Stolperfallen:** Die Gegenstelle braucht je Meldung rund 3 s (holt jedes Produkt aus der Shop-API), darum 10 s Timeout. Das Geheimnis `WSC_SEARCH_WEBHOOK_SECRET`
ist ein eigenes, nicht das Übergabe-Geheimnis. Ein Messenger-Worker braucht dieselbe Umgebung.

## Streng beachten (prüft kein Test)

- Keine Geheimnisse in Repository, Logs oder URLs; das gemeinsame Geheimnis nur als Umgebungsvariable.
- Rücksprung-URL nur aus der Konfiguration.
- Neuer Tag: Prüfen, ob das GitHub-Release automatisch entsteht, sonst von Hand starten (Actions, „Release-Checks“, Eingabe `tag`).
