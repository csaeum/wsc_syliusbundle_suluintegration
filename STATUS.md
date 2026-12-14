# Status

## Aktueller Stand — 2026-11-14

**Aktives Issue:** #8 — Rücksprung nach Sulu (Code und Doku fertig, PR offen)
**Erledigt diese Sitzung:** Abbruch- und Kauf-Rückkehr gebaut; live im DDEV geprüft: Abbruch → Sulu-Warenkorb,
Kauf → `…/de/cart/thanks?wsc_order=<Nr>`.
**Nächster Schritt:** PR mergen, #8 schliessen, Meilenstein taggen.
**Blocker / Offene Fragen:** Fall „angemeldeter Kunde mit vorhandenem Storefront-Warenkorb" und zwei
Channels nur per Test, nicht live.
**Stolperfallen:** `return_url` muss die echte Sulu-Warenkorb-URL sein (`/de/cart`), sonst 404.

## Streng beachten (prüft kein Test)

- Keine Geheimnisse in Repository, Logs oder URLs; das gemeinsame Geheimnis nur als Umgebungsvariable.
- Rücksprung-URL nur aus der Konfiguration.
