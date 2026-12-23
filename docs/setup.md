# Einrichtung

## Getestete Versionen

| Teil | Version |
|---|---|
| PHP | 8.4 |
| Sylius (Shop mit diesem Bundle) | 2.3.5 und, in einem frisch aufgesetzten Projekt, 2.3.6 (jeweils Channel `FASHION_WEB`) |
| `doctrine/doctrine-bundle` | 2.19.4 (Testshop) und 3.4.2 (frisches `sylius-standard`) |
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

## Einrichtung in einem frischen Shop (Schritt für Schritt, #7)

Durchgespielt am 2026-12-23 in einem neuen DDEV-Projekt mit `sylius/sylius-standard` (Sylius 2.3.6). Die Reihenfolge zählt:

```bash
mkdir -p ~/Entwicklungsumgebung/ddev/sylius-shop && cd ~/Entwicklungsumgebung/ddev/sylius-shop
ddev config --project-type=symfony --php-version=8.4 --database=mariadb:11.8 --docroot=public --project-name=sylius-shop
ddev start
ddev composer create-project sylius/sylius-standard
ddev exec bin/console sylius:install -n
ddev exec bin/console sylius:fixtures:load default -n        # nur für Beispieldaten
ddev mysql -e "update sylius_channel set hostname='sylius-shop.ddev.site' where code='FASHION_WEB';"
```

1. **Gemeinsames Geheimnis** in `.ddev/.env.web` (`WSC_SULU_SHARED_SECRET=…`, mindestens 32 Zeichen, nie ins Repository).
2. **Konfiguration und Routen anlegen** (Abschnitte „Gemeinsames Geheimnis“ und „Routen“ unten). Das gehört **vor** das `composer require`: Das
   Bundle trägt sich selbst in `config/bundles.php` ein, und ohne Geheimnis bricht das Composer-Skript `cache:clear` mit
   „The child config shared_secret … must be configured“ ab. Das Paket ist dann trotzdem installiert; mit der Konfiguration läuft der Befehl danach durch.
3. **Bundle einbinden** (bis zur Veröffentlichung als Path-Repository, Quellcode unter `packages/`):
   ```bash
   ddev composer config repositories.wsc-sulu-integration '{"type":"path","url":"packages/wsc_syliusbundle_suluintegration","options":{"symlink":true}}'
   ddev composer require wsc/sylius-sulu-integration-bundle:@dev
   ```
4. **Migrationen** (nach Bestätigung): `ddev exec bin/console doctrine:migrations:migrate` legt `wsc_sulu_handover_key` und die Spalte
   `sylius_taxon.variant_listing` an.
5. **Prüfen:** `ddev exec bin/console debug:router | grep wsc` zeigt vier Routen; `POST /wsc/sulu/handover` ohne Signatur antwortet `401`.

### Stolperfallen

- **Docroot.** `ddev config` im leeren Ordner schreibt `docroot: ""`. Das Projekt liefert dann auf jede Adresse 403 oder 404, auch
  für die Shop-API. Darum `--docroot=public` angeben (nachträglich: `ddev config --docroot=public && ddev restart`).
- **Shop-API nur in `dev`.** `config/packages/sylius_api.yaml` aktiviert `sylius_api` nur unter `when@dev`. Im `prod`-Kernel antwortet
  `/api/v2/shop` mit 404. Für den Betrieb dort `sylius_api: { enabled: true }` ohne `when@dev` setzen.
- **Channel folgt dem Hostnamen.** Jede Adresse, unter der die Shop-API erreicht wird, muss `sylius_channel.hostname` eines Channels sein
  (die Fixtures setzen `localhost`). Sonst antworten `/taxons` und alle Warenkorb-Aufrufe mit 500.
- **`return_url` und `thank_you_url` ohne `%env()`.** Beide werden beim Aufbau des Containers auf „absolute http(s)-Adresse“ geprüft; ein
  Platzhalter besteht das nicht. Feste Adressen eintragen (je Umgebung eine Konfigurationsdatei, z. B. `config/packages/prod/…`). Das ist Absicht:
  Eine unsichere Rücksprungadresse soll gar nicht erst starten.
- **`doctrine-bundle` 3.** Ein frisches Sylius bringt `doctrine/doctrine-bundle` 3.x; das Bundle erlaubt `^2.13 || ^3.0`
  (früher nur 2.x, dann schlug `composer require` mit einem Versionskonflikt fehl).
- **`doctrine:schema:validate` meldet immer einen Fehler**, weil `wsc_sulu_handover_key` bewusst nur per DBAL-Migration existiert
  (kein Mapping), und `variant_listing` nur zur Entität gehört, wenn `VariantListingTaxonTrait` eingebunden ist. Niemals
  `doctrine:schema:update --force` ausführen: Es würde die Tabelle löschen.
- **Hinter einem Proxy** (Traefik, nginx): `SYMFONY_TRUSTED_PROXIES` setzen, sonst baut Sylius `http`-Adressen; Pfade, die auf `~` enden,
  siehe unten (#13); ein Messenger-Worker braucht dieselbe Umgebung wie der Webserver (Geheimnis, `search_webhook`).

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
