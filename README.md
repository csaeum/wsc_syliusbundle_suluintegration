# WSC_SyliusBundle_SuluIntegration

Gegenstück zu `Sulu-Bundles/wsc_sulubundle_syliusheadless`: stellt auf Sylius-Seite bereit, was die Sulu-Website braucht (Übergabe des Warenkorbs an den Checkout, Zusatzdaten über die Shop-API).

Lizenz: AGPL-3.0-or-later.

Getestet mit PHP 8.4, Sylius 2.3.5 und Sulu 3.0.13 (`composer.json`: `sylius/sylius ^2.2`). Einrichtung: `docs/setup.md`,
Aufbau und Entscheidungen: `docs/architecture.md`, Änderungen: `CHANGELOG.md`.

## Übergabe des Warenkorbs und Rücksprung (#5–#8)

Die Shop-API adressiert einen Warenkorb über seinen Token, die Storefront über Sitzung und Order-ID. Ein per API
angelegter Warenkorb ist im Checkout deshalb unsichtbar. Dieses Bundle übergibt ihn:

1. Sulu ruft **serverseitig und signiert** `POST /wsc/sulu/handover` auf und erhält eine Übergabe-URL mit einem
   Einmal-Schlüssel (nur als Hash gespeichert, an Warenkorb und Channel gebunden, 5 Minuten gültig, einmal einlösbar).
2. Sulu leitet den Browser auf `GET /wsc/sulu/handover/{key}`. Der Warenkorb kommt in die Storefront-Sitzung, der
   Kunde landet im Checkout. Gutschein und Mengen bleiben erhalten.
3. Ungültige, abgelaufene oder benutzte Schlüssel führen auf die konfigurierte Sulu-Warenkorbseite zurück.
4. **Rücksprung:** Abbruch im Checkout führt zurück in den Sulu-Warenkorb, der Kauf auf die Sulu-Danke-Seite mit
   `?wsc_order=<Bestellnummer>`. Die Ziele stehen in der Konfiguration (`return_url`, `thank_you_url`, je Channel
   überschreibbar). Wer direkt im Shop kauft, bleibt in der Storefront.

Geheimnis, Konfiguration, Routen und Migration: `docs/setup.md`. Das gemeinsame Geheimnis steht nie im Repository.

## Produktänderungen an die Sulu-Suche melden (#8)

Ändert sich im Shop ein Produkt, meldet das Bundle den Produktcode an die Suche der Sulu-Website, ohne dass ein
Neuaufbau des Index darauf wartet. Eingerichtet wird es mit Adresse und Geheimnis (beide aus der Umgebung, nie im Repository):

```yaml
# config/packages/wsc_sylius_sulu_integration.yaml (im Shop)
wsc_sylius_sulu_integration:
    search_webhook:
        url: '%env(default::WSC_SEARCH_WEBHOOK_URL)%'        # https://<sulu>/_wsc/search/products
        secret: '%env(default::WSC_SEARCH_WEBHOOK_SECRET)%'  # mindestens 32 Zeichen, wie im Sulu-Projekt
        timeout: 10                                          # Sekunden
```

Ohne Adresse und Geheimnis ist die Meldung aus. Gemeldet werden Produkt, Übersetzung, Variante, Kategoriezuordnung, Attribute
und Bilder (angelegt, geändert, gelöscht); mehrere Änderungen eines Vorgangs ergeben **eine** Meldung, gesendet **nach** der
Antwort bzw. nach dem Befehl oder der Nachricht. Fehler stehen im Protokollkanal `wsc_sulu_integration` und blockieren die
Administration nie. Ein Neuaufbau des Index (`wsc:sylius:search:reindex` im Sulu-Projekt) bleibt das Sicherheitsnetz. Einzelheiten:
`docs/setup.md` und `docs/architecture.md`.

## Preisfilter für die Produktliste (#12)

Die Produktliste der Shop-API (`GET /api/v2/shop/products`) lässt sich nach einem Preisbereich filtern. Gegenstück:
`wsc_sulubundle_syliusheadless` #3 (Kategorieseite „von … bis …“).

```
GET /api/v2/shop/products?price[gte]=2000&price[lte]=5000
```

- **Einheit:** ganze Zahlen in der kleinsten Einheit des Channels (Cent), dieselbe Einheit wie `price` in der Antwort. Beide Grenzen
  sind **inklusive** und einzeln oder gemeinsam nutzbar.
- **Bezugsgröße:** der Preis der ersten aktivierten Variante (kleinste `position`) im Channel der Anfrage. Das ist dieselbe Variante,
  die `order[price]` und die Standardvariante (`defaultVariantData`) verwenden, damit Filter, Sortierung und Anzeige zusammenpassen.
  Der Preis enthält Katalog-Aktionen; Steuern werden nicht umgerechnet (siehe Preisbasis unten).
- **Fehler statt Schweigen:** ungültige Werte (negativ, keine ganze Zahl, unbekannter Operator wie `gt`, Untergrenze über Obergrenze)
  antworten mit **400** und einer Meldung, sie werden nicht still übergangen.
- **Trefferzahl und Seiten stimmen**, der Filter wirkt in der Datenbankabfrage. Er lässt sich mit `order[price]`, dem Taxon-Filter
  und der Paginierung kombinieren.
- **Erkennung:** `hydra:search` der Produktliste nennt `price[gte]` und `price[lte]`. Ein Frontend kann daran erkennen, ob der Filter
  im Shop vorhanden ist.

Es ist nichts einzurichten: Das Bundle hängt den Filter beim Start an die Operation. Geprüft mit Sylius 2.3.5 / API Platform 4.

## Preisbasis je Variante (#27)

Datenquelle für die Produktseite der Sulu-Website (`wsc_sulubundle_syliusheadless`, #75): Die Shop-API nennt an der
Variante nur den Preis, nicht ob die Steuer darin steckt.

`GET /wsc/sulu/price-basis/{channelCode}/{productCode}` — nur für den **signierten, serverseitigen** Aufruf (Header
`X-WSC-Timestamp` und `X-WSC-Signature`). Ohne gültige Signatur: `401`, unbekannter Channel oder unbekanntes Produkt: `404`.

```json
{"variants": {"CAP_1-s": {"taxCategory": "other", "rate": 0.2, "includedInPrice": false}}}
```

- **Kein Betrag, keine Rechnung:** Die Antwort sagt nur, ob die Steuer im Preis enthalten ist (`includedInPrice`) oder
  aufgeschlagen wird, und welcher Satz dafür in der Standardsteuerzone des Kanals gilt. Beträge kommen weiter nur aus der
  Shop-API.
- **Hinweis, keine Rechnungsgrundlage:** Der tatsächliche Satz steht erst mit der Lieferadresse fest.
- **Ohne Zone oder Satz:** `rate` und `includedInPrice` sind `null` — es wird nichts behauptet.
- **Das Produkt steht im Pfad,** nicht in der Query: Die Signatur deckt nur den Pfad ab.
- **Antwort-Header:** `private, max-age=300`.

## Anonymisierte letzte Bestellungen (#17)

Datenquelle für das Widget „aktuelle Bestellungen" der Sulu-Website (`wsc_sulubundle_syliusheadless`, #47).

`GET /wsc/sulu/recent-orders/{channelCode}` — nur für den **signierten, serverseitigen** Aufruf der Sulu-Website
(dieselben Header `X-WSC-Timestamp` und `X-WSC-Signature` wie bei der Übergabe). Ohne gültige Signatur: `401`,
unbekannter Channel oder abgeschaltete Funktion: `404`.

```json
{"orders": [{"city": "Hamburg", "product": "Aurora Cap", "image": "https://…/sylius_original/….webp",
             "age": {"unit": "hours", "value": 2}}]}
```

Das ist **alles**, was den Shop verlässt: Stadt, Produktname, Produktbild, grober Zeitabstand. Kein Name, keine
Adresse (nur die Stadt), keine Bestellnummer, keine Kennung, keine genaue Zeit. Die Anonymisierung passiert hier
(`RecentOrder`: ein Eintrag hat schlicht keine anderen Felder).

- **Zeit:** aufgerundet — bis eine Stunde in Viertelstunden (mindestens 15 Minuten), bis ein Tag in Stunden, sonst Tage.
  Die Angabe heisst also „höchstens".
- **Nur abgeschlossene Bestellungen:** Kasse beendet (Abschlusszeitpunkt gesetzt), nicht storniert. Warenkörbe nie.
- **Eine Zeile je Bestellung**, das erste Produkt; Bestellungen ohne Stadt oder Produkt werden übersprungen.
- **Weniger statt aufgefüllt:** Gibt es weniger Bestellungen als gewünscht, ist die Liste kürzer, im Leerfall `[]`.
- **Zwischenspeicher:** Die Antwort liegt `cache_ttl` Sekunden im Cache des Shops (`cache.app`); wiederholte Aufrufe
  berühren die Bestelltabelle nicht. Antwort-Header: `private, max-age=<cache_ttl>`.

```yaml
wsc_sylius_sulu_integration:
    recent_orders:
        enabled: true
        mode: count      # count = die letzten N Bestellungen, hours = die der letzten N Stunden
        count: 10        # 1–50
        hours: 24        # 1–720; höchstens 50 Einträge
        cache_ttl: 60    # 10–3600 Sekunden
```

**Datenschutz — bitte lesen:** Bei kleinen Shops oder seltenen Bestellungen kann schon „Stadt plus Produkt plus ungefährer
Zeitpunkt" auf eine Person zurückführen, wenn jemand zusätzliches Wissen hat (etwa der Nachbar, der das Paket erwartet).
Deshalb nur die Stadt, nie Strasse oder Postleitzahl, und der Endpunkt ist nicht öffentlich. **Das Widget bei sehr
geringem Bestellaufkommen nicht einsetzen** (`enabled: false`); ob es für einen Shop vertretbar ist, entscheidet der Betreiber.

## Variantenlisting am Taxon (#16)

Ein Schalter am Taxon legt fest, ob das Sulu-Frontend dort **Varianten statt Hauptartikel** als Kacheln zeigt
(Gegenstück: `wsc_sulubundle_syliusheadless` #43). Er betrifft nur die Darstellung der Kategorieseite; Kaufen und
Sichtbarkeit für Suchmaschinen (Canonical auf den Hauptartikel) bleiben unverändert.

**Einrichtung im Shop (einmalig):** Die Taxon-Klasse des Shops bindet den Trait ein:

```php
use WSC\SyliusSuluIntegrationBundle\Taxonomy\VariantListingTaxonInterface;
use WSC\SyliusSuluIntegrationBundle\Taxonomy\VariantListingTaxonTrait;

class Taxon extends BaseTaxon implements VariantListingTaxonInterface
{
    use VariantListingTaxonTrait;
    // ...
}
```

Danach die Migration ausführen (`bin/console doctrine:migrations:migrate`): Sie fügt `sylius_taxon.variant_listing`
hinzu (Standard aus, bestehende Taxons ändern sich nicht) und Cache leeren. Der Schalter erscheint im Reiter
„Allgemein" des Taxon-Formulars; die Shop-API liefert `variantListing` (bool) in der Taxon-Antwort mit
(Liste, Einzelabruf und Baum).
