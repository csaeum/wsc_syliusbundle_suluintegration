# Einrichtung

## Testumgebung

DDEV-Projekt `sylius-shop` (https://sylius-shop.ddev.site), Sylius 2.2.9. Das Bundle liegt
als Kopie unter `ddev/sylius-shop/packages/wsc_syliusbundle_suluintegration` (rsync, kein
Symlink); der Quellcode wird nur unter `Forgejo/Sylius-Bundles/` bearbeitet.

Die Qualitätswerkzeuge laufen im Bundle-Verzeichnis mit eigenem `vendor/`:
siehe `CICD-Actions.md`.

## Einbindung in den Shop

Später per Composer-Path-Repository in `sylius-shop` (Option `symlink: true`, sonst friert
die Kopie in `vendor/` bis zum nächsten Commit ein). Das gemeinsame Geheimnis kommt als
Umgebungsvariable in die DDEV-Konfiguration, nie ins Repository.

## Gemeinsames Geheimnis

Sulu und Sylius teilen ein Geheimnis (mindestens 32 Zeichen), mit dem Sulu seine
serverseitigen Aufrufe signiert. Es steht **nie im Repository**, sondern nur als
Umgebungsvariable `WSC_SULU_SHARED_SECRET` — in DDEV in `.ddev/.env.web` bzw. in der
Umgebung des Servers.

```yaml
# config/packages/wsc_sylius_sulu_integration.yaml (im Shop)
wsc_sylius_sulu_integration:
    shared_secret: '%env(WSC_SULU_SHARED_SECRET)%'
    return_url: 'https://sulu-bundles.ddev.site/de/cart'            # Warenkorb: Abbruch und Fehlschlag
    thank_you_url: 'https://sulu-bundles.ddev.site/de/cart/thanks'  # Danke-Seite nach dem Kauf
    channels:                  # optional: Ziele je Channel, sonst gelten die Werte oben
        OTHER_WEB:
            return_url: 'https://andere-domain.example/de/cart'
            thank_you_url: 'https://andere-domain.example/de/cart/thanks'
    key_lifetime: 300        # Sekunden, ein Schlüssel gilt so lange
    signature_tolerance: 60  # erlaubte Zeitabweichung eines signierten Aufrufs
```

Ein zu kurzes oder leeres Geheimnis lässt den Start scheitern, statt unsicher zu laufen.

## Datenbank

Das Bundle bringt die Migration für die Tabelle `wsc_sulu_handover_key` mit und meldet sie
bei `doctrine_migrations` an. Ausführen im Shop mit `bin/console doctrine:migrations:migrate`
(nur nach Bestätigung). Aufräumen: `bin/console wsc:sulu:purge-handover-keys` per Cron.

## Routen

```yaml
# config/routes/wsc_sylius_sulu_integration.yaml (im Shop)
wsc_sylius_sulu_integration:
    resource: '@WSCSyliusSuluIntegrationBundle/config/routes.yaml'
```

| Route | Zweck |
|---|---|
| `POST /wsc/sulu/handover` | Sulu holt serverseitig (signiert) eine Übergabe-URL |
| `GET /wsc/sulu/handover/{key}` | Browser des Kunden: Schlüssel einlösen, weiter in den Checkout |

`return_url` ist Pflicht und muss eine absolute http(s)-Adresse sein. Sie ist die einzige
Rücksprungadresse; aus der Anfrage wird nie eine übernommen.

## Rückkehr nach Sulu (#8)

Nach einer Übergabe merkt sich die Sitzung den Channel. Solange diese Markierung gilt, leitet das
Bundle um:

| Auslöser im Shop | Ziel |
|---|---|
| Warenkorbseite der Storefront (Abbruch, „zurück zum Warenkorb") | `return_url` des Channels |
| Danke-Seite der Storefront | `thank_you_url` des Channels, angehängt `?wsc_order=<Bestellnummer>` |

`thank_you_url` ist optional; fehlt sie, wird die Storefront-Danke-Seite nicht umgeleitet. In der
URL steht nur die Bestellnummer, keine Namen, Adressen oder Mailadressen. Kunden ohne Übergabe
(direkt im Shop gekauft) sehen weiter die normale Storefront.
