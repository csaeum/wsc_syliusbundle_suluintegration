# Einrichtung

## Getestete Versionen

| Teil | Version |
|---|---|
| PHP | 8.4 |
| Sylius (Shop mit diesem Bundle) | 2.3.5, Channel `FASHION_WEB` |
| Sulu (Gegenstelle, `wsc_sulubundle_syliusheadless`) | 3.0.13 |

`composer.json` verlangt `sylius/sylius: ^2.2`. Die Übergabe, der Rücksprung und die Zusatzdaten sind mit Sylius 2.3.5
und Sulu 3.0.13 durchgespielt; ältere Messungen in `docs/architecture.md` stammen zum Teil von Sylius 2.2.9.

## Testumgebung

DDEV-Projekt `sylius-shop-23` (Sylius 2.3.5) für den Shop und `sulu-vorlage-shop` für die Sulu-Website, beide unter
`~/Entwicklungsumgebung/ddev/`. Das Bundle ist im Shop als Composer-Path-Repository unter
`packages/wsc_syliusbundle_suluintegration` eingebunden (`symlink: true`); der Quellcode wird nur unter
`Forgejo/Sylius-Bundles/` bearbeitet. Das ältere Projekt `sylius-shop` (Sylius 2.2.9) wird nicht mehr benutzt.

Die Qualitätswerkzeuge laufen im Bundle-Verzeichnis mit eigenem `vendor/`:
siehe `CICD-Actions.md`.

## Einbindung in den Shop

Per Composer-Path-Repository im Shop (Option `symlink: true`, sonst friert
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

## Webserver: Pfade, die auf `~` enden (#13)

Sylius erzeugt Warenkorb-Token aus den Zeichen `A-Za-z0-9`, `-`, `_` und `~`. Ein Token auf `~` ergibt die
Adresse `/api/v2/shop/orders/<token>` mit einer Tilde am Ende. Viele Webserver-Vorlagen sperren solche Pfade als
Editor-Sicherungsdateien, so auch der nginx von DDEV (`.ddev/nginx_full/nginx-site.conf`):

```nginx
location ~* (?:\.(?:bak|conf|dist|fla|in[ci]|log|psd|sh|sql|sw[op])|~)$ {
    deny all;
}
```

Folge (gemessen mit Sylius 2.3.5): Das Abrufen eines solchen Warenkorbs antwortet mit einer nginx-Seite `403`, **ohne dass
Sylius die Anfrage sieht**. Das Schreiben (`POST …/items`) klappt, weil der Pfad nicht auf `~` endet; der Kunde legt
Artikel ab und sieht sie nicht. Rund jeder 30. Warenkorb ist betroffen. Auch ein nicht vorhandener Token antwortet so mit `403`.
Auf einem nginx ohne diese Regel (Demo-Stack) antwortet derselbe Warenkorb mit `200`.

Abhilfe im Webserver **des Shops**: die Sperre für die Shop-API ausnehmen, vor der Sperrregel:

```nginx
location ~ ^/api/v2/shop/orders/ {
    try_files $uri /index.php$is_args$args;
}
```

(Bei PHP-FPM wie in der übrigen Konfiguration des Shops weiterreichen; die Regel muss vor der Sperrregel stehen.) In DDEV
gehört sie in eine eigene Datei unter `.ddev/nginx_full/` (Datei ohne `#ddev-generated`-Zeile). Ohne diese Ausnahme schützt
das Sulu-Bundle den Kunden: Es ersetzt beim Anlegen einen Warenkorb mit `~`-Token sofort durch einen neuen und behandelt
eine `403` beim Abruf als verlorenen Warenkorb.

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

## Meldung an die Sulu-Suche (#8)

Das Sulu-Projekt richtet die Gegenstelle ein (`wsc_sulubundle_syliusheadless`, `docs/setup.md`, „Laufende Aktualisierung“):
Route `/_wsc/search/products` und das Geheimnis `WSC_SEARCH_WEBHOOK_SECRET`. Dieses Geheimnis ist ein **eigenes**, nicht
das Übergabe-Geheimnis. Im Shop:

```yaml
# config/packages/wsc_sylius_sulu_integration.yaml (im Shop)
wsc_sylius_sulu_integration:
    search_webhook:
        url: '%env(default::WSC_SEARCH_WEBHOOK_URL)%'
        secret: '%env(default::WSC_SEARCH_WEBHOOK_SECRET)%'
```

Beide Werte als Umgebungsvariablen (in DDEV `.ddev/.env.web`, auf dem Server die Umgebung des Dienstes). Fehlen beide, ist die
Meldung aus; ist nur eines gesetzt oder das Geheimnis kürzer als 32 Zeichen, steht einmal eine Warnung im Protokoll und es
wird nichts gesendet. Ein Messenger-Worker braucht dieselbe Umgebung, weil auch Änderungen aus der Warteschlange gemeldet werden.

Antworten der Gegenstelle: `200` gesendet; `502` wird einmal wiederholt; `401` (falsches Geheimnis oder Uhr), `404` (dort nicht
eingerichtet) und `400` sind Einrichtungsfehler und stehen als Warnung im Protokoll. Der Rumpf enthält nur Produktcodes.
Das Sulu-Projekt sollte trotzdem nachts einen Neuaufbau planen (siehe dessen Doku), falls eine Meldung verloren geht.
