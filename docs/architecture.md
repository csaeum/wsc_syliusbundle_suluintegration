# Architektur

## Aufgabe

Die Shop-API von Sylius adressiert einen Warenkorb über seinen Token, die Storefront über
Sitzung und Order-ID. Ein per API erzeugter Warenkorb ist deshalb im Checkout unsichtbar
(Befund aus #9 im Sulu-Bundle). Dieses Bundle schliesst die Lücke.

## Übergabe (umgesetzt, #5–#7)

1. Sulu ruft serverseitig einen signierten Endpunkt auf (HMAC mit gemeinsamem Geheimnis,
   Umgebungsvariable).
2. Sylius erzeugt einen **Einmal-Schlüssel**: 256 Bit zufällig, nur als Hash gespeichert,
   gebunden an Warenkorb und Channel, 5 Minuten gültig, genau einmal einlösbar
   (atomares `UPDATE … WHERE used = 0`).
3. Sulu leitet per 303 auf die Übergabe-URL weiter; in der URL steht nur der Schlüssel,
   nie der Order-Token.
4. Die Übergabe legt den Warenkorb über `CartStorageInterface::setForChannel()` in die
   Storefront-Sitzung und leitet in den Checkout. Gutschein und Mengen bleiben erhalten,
   weil sie an der Bestellung hängen.
5. Ungültig, abgelaufen, bereits benutzt: Rücksprung auf die **konfigurierte** Sulu-URL
   mit Meldung. Ein vorhandener Storefront-Warenkorb bleibt unangetastet, der Sulu-Warenkorb
   wird der aktive.

Aufräumen übernimmt ein Konsolenbefehl für benutzte und abgelaufene Schlüssel.

## Entscheidungen zu den Schlüsseln (#7)

- **Nur Hash gespeichert:** Ein Datenbankabzug enthält keine einlösbaren Schlüssel.
- **Einlösen als ein bedingtes `UPDATE … WHERE used_at IS NULL AND expires_at > now`:** Die
  Datenbank entscheidet atomar; zwei gleichzeitige Aufrufe können nicht beide gewinnen.
  Eine Prüfung in PHP vor dem Schreiben hätte genau dieses Zeitfenster.
- **Gleiche Meldung für alle Ablehnungsgründe** beim Besucher; der Grund (`unknown`,
  `expired`, `used`) steht nur im Protokoll — nie der Schlüssel, sein Hash oder der Warenkorb.
- **Signatur über Zeitstempel, Methode, Pfad und Body-Hash (HMAC-SHA256)** mit 60 s Toleranz;
  ein abgefangener Aufruf ist so nur kurz wiederholbar.
- **Reines DBAL statt ORM-Entity:** Die Tabelle braucht keine Objektabbildung; das Schema
  steht an einer Stelle (`HandoverKeyTable`) und speist Migration und Tests.

## Übergabe und Übernahme (#5, #6)

**Ablauf:** Sulu ruft `POST /wsc/sulu/handover` signiert auf (Body `{cartToken, channelCode}`,
Header `X-WSC-Timestamp`, `X-WSC-Signature`). Sylius prüft Signatur, Warenkorb und Channel und
antwortet mit der fertigen URL. Sulu leitet den Browser per 303 dorthin. `GET /wsc/sulu/handover/{key}`
löst den Schlüssel ein, trägt den Warenkorb über `CartStorageInterface::setForChannel()` in die
Sitzung ein und leitet per 303 auf `/{locale}/checkout/`.

**Entscheidungen:**

- **Der Sulu-Warenkorb wird der aktive Warenkorb der Sitzung; ein vorhandener Storefront-Warenkorb
  bleibt in der Datenbank unberührt.** Ersetzen ohne Löschen, weil der Kunde mit der Übergabe
  ausdrücklich „diesen Warenkorb kaufen" sagt. Zusammenführen hätte Mengen und Gutschein beider
  Warenkörbe vermischt; Nachfragen hätte den Weg in den Checkout um eine Seite verlängert.
- **Besitz des Tokens gilt als Besitz des Warenkorbs.** Die Shop-API kennt keinen weiteren Besitzer
  für anonyme Warenkörbe; der Schlüssel ist an den Token gebunden und wird nur dem ausgestellt, der
  den Token signiert nennt.
- **Channel muss zum Aufruf passen.** Die Sitzung führt den Warenkorb je Channel; ein Warenkorb für
  einen anderen Channel wäre unsichtbar. Das wird abgelehnt statt still ins Leere zu laufen.
- **Leere oder verschwundene Warenkörbe** führen zurück nach Sulu, nicht in einen leeren Checkout.
- **Fehlerfall:** immer 303 auf die konfigurierte `return_url` mit `?wsc_handover=failed`, ohne
  Fehlerseite und ohne Grund in der URL. Der Grund steht nur im Protokoll.
- **Antworten sind `no-store`, `Referrer-Policy: no-referrer`**, weil der Schlüssel in der URL steht.

**Geprüft im DDEV (`sylius-shop`, Channel `FASHION_WEB`):** per Shop-API angelegter Warenkorb
(2 Stück) erscheint nach der Übergabe im Checkout mit derselben Summe (156,99 $); ein zweiter
Aufruf mit demselben Schlüssel in anderer Sitzung führt zurück nach Sulu; ein falsch signierter
Aufruf liefert 401; eine fremde Sitzung sieht den Warenkorb nicht. Mit Gutschein `CHRISTMAS_SALE`
(8 Stück): API-Summe 410,67 $, Checkout zeigt Rabatt −175,30 $ und dieselbe Summe. Angemeldeter
Kunde: Kopfzeile der Storefront zeigt nach der Übergabe den übernommenen Warenkorb (3 Stück, 232,02 $).

## Rückkehr nach Sulu (#8)

- **Markierung in der Sitzung statt Parameter in der URL.** `HandoverMarker` setzt bei der
  Übernahme den Channel-Code in die Storefront-Sitzung. Nur wer über Sulu kam, wird zurückgeleitet;
  wer direkt im Shop einkauft, bleibt in der Storefront. Eine Zieladresse aus der Anfrage wird nie
  übernommen (Open-Redirect).
- **Abbruch = Aufruf der Warenkorbseite.** Die Storefront hat keinen eigenen „Abbrechen"-Weg; wer
  den Checkout verlässt, landet auf `sylius_shop_cart_summary`. Der Listener (`kernel.request`)
  fängt genau diese Route ab und schickt nach Sulu. Der Warenkorb bleibt unverändert, weil er
  in der Bestellung liegt.
- **Nach dem Kauf** wird `sylius_shop_order_thank_you` auf `thank_you_url?wsc_order=<Nummer>`
  umgeleitet. Die Bestellung kommt aus der Sitzung (`sylius_order_id`) und muss zum Channel der
  Markierung passen; danach wird die Markierung gelöscht.
- **Nur die Nummer wandert durch den Browser.** Die Bestelldaten holt Sulu selbst über den eigenen
  Token aus der Shop-API; die Nummer in der URL ist dort nur eine Gegenprobe.
- **Ziele je Channel** (`ReturnTargets`): zwei Channels kehren in ihre jeweilige Sulu-Domain zurück;
  nicht aufgeführte Channels nutzen die globalen Werte.

## Variantenlisting am Taxon (#16)

**Entscheidung: eine Spalte am Taxon über einen Trait, den der Shop einbindet.**
Die Taxon-Klasse gehört der Shop-Anwendung (`App\Entity\Taxonomy\Taxon`), ein Bundle kann sie nicht selbst ersetzen.
Deshalb liefert das Bundle `VariantListingTaxonTrait` mit Mapping und Serialisierungsgruppen und eine Migration;
der Shop bindet den Trait mit einer Zeile ein.

**Warum so:**
- Ein Wert, eine Spalte (`variant_listing`, bool, Standard aus). Schreibweg ist nur der Setter, die Administration
  und die Datenbank sehen denselben Typ.
- Der Wert hängt über `#[Groups]` an den Shop-Gruppen des Taxons (`index`, `show`, Baum). Sulu kennt ihn damit ohne
  Zusatzaufruf, auch beim Abruf von Unterkategorien.
- Die Migration arbeitet über die Schema-Schnittstelle (nicht roher SQL-Text) und prüft, ob die Spalte schon da ist;
  sie läuft vorwärts und zurück.
- Der Schalter sitzt per Twig-Hook am Allgemein-Reiter, im Anlegen- **und** im Bearbeiten-Formular (die beiden haben
  getrennte Hook-Namen).
- **Stolperfalle:** Nach dem Einbinden des Trait den Cache vollständig leeren (`cache:clear`); bis dahin fehlt das Feld
  in der API-Antwort ohne Fehlermeldung.

## Anonymisierte letzte Bestellungen (#17)

**Entscheidung: signierter, serverseitiger Abruf statt öffentlicher Shop-API.** Die Liste ist anonymisiert, aber ein
öffentlicher Endpunkt ließe sich beliebig oft abfragen, und aus dem Verlauf einer Abfrage lassen sich Bestellzeitpunkte
und Muster ablesen. Hinter der Signatur kann nur die Sulu-Website fragen; sie legt die Antwort selbst kurz in den Cache.

**Entscheidung: die Antwort ist ein Typ mit genau fünf Werten (`RecentOrder`).** Anonymisieren heißt nicht „Felder
weglassen", sondern „es gibt keinen Platz dafür": Ein später ergänztes Feld muss bewusst in den Typ gesetzt werden und
fällt im Test auf, der nach Name, Straße, Postleitzahl und Bestellnummer in der Antwort sucht.

**Warum der Zeitabstand aufgerundet und grob ist:** Eine genaue Minutenangabe plus Ort ließe sich mit dem
Bestelleingang vergleichen. Viertelstunden (mindestens 15 Minuten) bzw. ganze Stunden/Tage nehmen das.

**Warum zwei Zwischenspeicher-Ebenen nicht nötig sind:** `cache.app` im Shop (nur für den Fall, dass mehrere Sulu-Aufrufe
zusammentreffen) genügt; den eigentlichen Schutz der Bestelltabelle liefert der Cache der Sulu-Seite (#47).

**Stolperfalle:** Als „abgeschlossen" zählt der gesetzte Abschlusszeitpunkt der Kasse in Zustand `new` oder `fulfilled`.
Warenkörbe (`cart`) haben ihn nie; stornierte Bestellungen (`cancelled`) werden ausgeschlossen.


## Preisbasis je Variante (#27)

**Entscheidung: ein eigener signierter Endpunkt, weil die Shop-API die Steuer nicht nennt.** An der Variante stehen
`price`, `originalPrice` und `lowestPriceBeforeDiscount`, eine Steuerkategorie oder einen Satz gibt es dort nicht
(`/tax-categories` antwortet mit 404). Ohne diese Angabe sieht die Produktseite bei Artikeln mit aufgeschlagener Steuer
einen Nettopreis ohne Hinweis. Gemessen im Testshop (Sylius 2.2.9, Kanal `FASHION_WEB`): Kappen (`other`, 20 %) werden
aufgeschlagen, T-Shirts (`clothing`, 7 %) sind im Preis enthalten.

**Entscheidung: die Antwort enthält keinen Betrag.** Der Endpunkt sagt nur, *ob* und *mit welchem Satz* die Steuer
auf den Preis kommt. Gerechnet wird nirgends außerhalb von Sylius; die Sulu-Seite zeigt den Hinweis an und rechnet nichts um.

**Entscheidung: Satz der Standardsteuerzone des Kanals.** Der tatsächliche Satz hängt an der Lieferadresse und steht erst
an der Kasse fest (siehe `wsc_sulubundle_syliusheadless` #75). Die Angabe ist ein Hinweis für die Anzeige. Hat der Kanal
keine Standardzone oder gibt es keinen Satz, sind `rate` und `includedInPrice` `null`: lieber nichts behaupten.

**Entscheidung: das Produkt steht im Pfad.** Die Signatur (`RequestSigner`) deckt Methode, Pfad und Body ab, nicht die
Query. Ein Produktcode in der Query wäre unsigniert und ließe sich unterschieben.
