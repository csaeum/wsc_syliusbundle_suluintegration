# Changelog

Format: ein Abschnitt je Release-Tag `vJJJJ-MM-X`. Die Historie der Issues vor dem Umzug auf die neue Forgejo-Instanz
steht in `docs/changelog.md`.

## Unveröffentlicht

- `doctrine/doctrine-bundle` ^3.0 zugelassen: Ein frisches `sylius/sylius-standard` bringt Version 3, `composer require` scheiterte vorher am Versionskonflikt (#7)
- Doku: Einrichtung in einem frischen Shop Schritt für Schritt, Stolperfallen (Docroot, Shop-API nur in `dev`, Channel-Hostname, feste Rücksprungadressen, `schema:validate`) (#7)
- Produktänderungen werden an die Sulu-Suche gemeldet (`search_webhook`, aus ohne Konfiguration): gebündelt, nach der Antwort, Fehler nur im Protokoll (#8)

## v2026-12-2 (2026-12-22)

- Preisfilter für die Produktliste der Shop-API: `price[gte]` und `price[lte]` in Cent, serverseitig auf den Preis der ersten
  aktivierten Variante im Channel (#12). Ungültige Werte antworten mit 400, der Filter steht in `hydra:search`.

## v2026-12-1 (2026-12-22)

Erster Release-Tag.

- Übergabe des Warenkorbs an die Storefront: signierter Endpunkt `POST /wsc/sulu/handover`, Einlösen über
  `GET /wsc/sulu/handover/{key}` (Einmal-Schlüssel, nur Hash gespeichert)
- Rücksprung nach Sulu: Abbruch führt in den Sulu-Warenkorb, der Kauf auf die Sulu-Danke-Seite mit `wsc_order`
- Signierte Zusatzdaten für die Sulu-Website: Preisbasis je Variante, anonymisierte letzte Bestellungen
- Schalter „Variantenlisting“ am Taxon (Migration `sylius_taxon.variant_listing`)
- CI auf dem Forgejo-Runner: Code-Stil mit AGPL-Header, PHPStan Level 8, PHPUnit, `composer audit`, Gitleaks, Trivy,
  Semgrep; Release-Paket per `git archive`

Das GitHub-Release wurde für diesen Tag von Hand gestartet, weil der Tag vor dem Release-Job im GitHub-Workflow
gesetzt wurde. Ab dem nächsten Tag soll es automatisch entstehen.
