---
name: wsc-syliusbundle-suluintegration-status
description: "Erster Tag v2026-12-1 gesetzt, Forgejo- und GitHub-Release da; offen sind Reste von #5 und #7"
updated: 2026-12-22
---

# Status

## Aktueller Stand — 2026-12-22

**Aktives Issue:** #7 — Dokumentation für 1.0.0 (Versionen, README, CHANGELOG, STATUS erledigt im Branch `docs/release-1-0-vorbereitung`)
**Nächster Schritt:** PR mergen. Danach in #5 die offenen Prüfungen live durchspielen (abgelaufener und manipulierter
Schlüssel, zwei Channels), in #7 die Einrichtung einmal mit einem frischen Projekt nur nach der Doku gegenprüfen.
**Blocker / Offene Fragen:** Zwei Channels mit unterschiedlichen Lieferländern hängen an Sulu #1 (zweiter Channel fehlt im Testshop).
**Stolperfallen:** Ein Tag-Push nutzt die Workflow-Datei des getaggten Commits. `v2026-12-1` liegt vor dem GitHub-Release-Job,
deshalb wurde dessen Release von Hand gestartet; ob der automatische Start per Tag klappt, zeigt erst der nächste Tag.
`return_url` muss die echte Sulu-Warenkorb-URL sein, sonst 404.

## Streng beachten (prüft kein Test)

- Keine Geheimnisse in Repository, Logs oder URLs; das gemeinsame Geheimnis nur als Umgebungsvariable.
- Rücksprung-URL nur aus der Konfiguration.
- Neuer Tag: Prüfen, ob das GitHub-Release automatisch entsteht, sonst von Hand starten (Actions, „Release-Checks“, Eingabe `tag`).
