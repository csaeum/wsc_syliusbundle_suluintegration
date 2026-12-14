# Projekt: WSC_SyliusBundle_SuluIntegration

Sylius-Bundle, die Gegenstelle zu `Sulu-Bundles/wsc_sulubundle_syliusheadless`. Es stellt
auf Sylius-Seite bereit, was die Sulu-Website nicht über die Shop-API bekommt — allen voran
die **Übergabe des Warenkorbs an den Checkout** der Storefront.

## Eckdaten

| Punkt | Wert |
|---|---|
| Repository | `Sylius-Bundles/wsc_syliusbundle_suluintegration` (Self-hosted Forgejo) |
| Composer-Paket | `wsc/sylius-sulu-integration-bundle` |
| Bundle-Klasse | `WSCSyliusSuluIntegrationBundle` |
| Namespace | `WSC\SyliusSuluIntegrationBundle` |
| Konfigurationsschlüssel | `wsc_sylius_sulu_integration` |
| Lizenz | AGPL-3.0-or-later |
| PHP / Sylius | 8.4 / ^2.2 |

## Regeln

- Durchgängig `declare(strict_types=1);`, Type-Hints, PSR-12, PHPStan Level 8, AGPL-Header.
- Tests laufen ohne laufenden Shop (SQLite im Speicher, Stubs).
- Geheimnisse (gemeinsames Geheimnis, Schlüssel) nie im Repository und nie in Logs oder URLs.
- Rücksprung-URLs kommen nur aus der Konfiguration, nie aus der Anfrage.
- Quellcode nie im DDEV editieren; Kopie per rsync nach `ddev/sylius-shop/packages/`.

Aufteilung, Datenfluss und Entscheidungen: `docs/architecture.md`. Einrichtung: `docs/setup.md`.
