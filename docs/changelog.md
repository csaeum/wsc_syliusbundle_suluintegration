# Changelog (erledigte Issues aus dem alten Forgejo)

Die Historie vor dem Umzug auf die neue Forgejo-Instanz (Stand 2026-12-14) steht nur hier.
Die Nummern sind die alten Issue-Nummern; offene Issues wurden neu angelegt (siehe Roadmap #1).

| Alt-Nr. | Geschlossen | Thema |
|---|---|---|
| #2 | 2026-11-14 | Bundle-Skeleton (`wsc/sylius-sulu-integration-bundle`), Qualitätswerkzeuge, CI, Projektdoku (mit #3, #4 teilweise) |
| #3 | 2026-11-14 | Doku-Grundgerüst (README, `docs/setup.md`, `docs/architecture.md`, STATUS) |
| #7 | 2026-11-14 | Einmal-Schlüssel (nur Hash gespeichert, an Warenkorb und Channel gebunden, 5 Minuten, atomar einlösbar), HMAC-Signatur der Sulu-Aufrufe, Befehl `wsc:sulu:purge-handover-keys` |
| #5 | 2026-11-14 | Übergabe-Endpunkte `POST /wsc/sulu/handover` und `GET /wsc/sulu/handover/{key}` |
| #6 | 2026-11-14 | Warenkorb-Übernahme in die Storefront-Sitzung (Entscheidung und Begründung in `docs/architecture.md`) |
| #8 | 2026-11-14 | Rücksprung zur Sulu-Website: Abbruch → Sulu-Warenkorb, Kauf → Danke-Seite mit `wsc_order=<Nummer>`, Ziele je Channel |
| #10 | 2026-09-14 | SEO-Zusatzfelder in der Shop-API (später nach `wsc_syliusbundle_aiseotools` verlagert) |
| #12 | 2026-09-14 | Storefront aus der Suche heraushalten (später nach `wsc_syliusbundle_aiseotools` verlagert) |
| #16 | 2026-11-15 | Kennzeichen „Variantenlisting“ am Taxon: Schalter `variantListing`, Migration `sylius_taxon.variant_listing`, Wert in der Shop-API |
| #17 | 2026-11-15 | Anonymisierter Endpunkt `GET /wsc/sulu/recent-orders/{channel}` (signiert, nur Stadt, Produktname, Produktbild, grober Zeitabstand, Cache; bei geringem Bestellaufkommen nicht einsetzen) |
| #27 | 2026-12-06 | Signierter Endpunkt `GET /wsc/sulu/price-basis/{channel}?productCode=…` (Steuerkategorie, Satz, `includedInPrice` je Variante) |

## Hinweise aus den Abschlüssen

- Übergabe (alt #5 bis #8): live im DDEV geprüft (anonym, mit Gutschein, angemeldeter Kunde, zweiter Aufruf scheitert, falsche Signatur 401). Nicht geprüft: angemeldeter Kunde mit bereits vorhandenem Storefront-Warenkorb; zwei Channels nur per Test.
- Taxon-Schalter (alt #16): Darstellung der Checkbox in der Administration im Browser nicht geprüft.
- Aktuelle Bestellungen (alt #17): Verhalten unter echter Last nicht geprüft.
