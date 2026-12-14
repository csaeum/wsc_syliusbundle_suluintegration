# CI/CD – Forgejo Actions

Pipeline: `.forgejo/workflows/ci.yml`, bei jedem Push und bei Tags `v*`. Aufbau, Gründe und
Runner-Voraussetzungen entsprechen dem Gegenstück `wsc_sulubundle_syliusheadless`
(manueller Checkout statt externer Actions, Container `php:8.4-cli`).

| Job | Zweck |
|-----|-------|
| `cs-check` | php-cs-fixer (`@PSR12`) und AGPL-Header-Prüfung |
| `phpstan` | statische Analyse Level 8 gegen aufgelöstes Sylius |
| `phpunit` | Unit-Tests ohne laufenden Shop |
| `build-release` | nur Tags `v*`, nur bei grünen Gates; baut das Paket per `git archive` |

Unterschied zum Sulu-Bundle: `composer update` läuft mit `--ignore-platform-reqs`, weil
Sylius `intl`, `gd` und `exif` fordert, die der CI-Container nicht hat — für Analyse und
Unit-Tests werden sie nicht gebraucht.

Lokal vorab (Pflicht vor Push):

```bash
cd ~/Entwicklungsumgebung/ddev/sylius-shop
rsync -a --delete --exclude vendor --exclude .git --exclude .phpunit.cache \
  ~/Entwicklungsumgebung/Forgejo/Sylius-Bundles/wsc_syliusbundle_suluintegration/ \
  packages/wsc_syliusbundle_suluintegration/
ddev exec sh -c "cd packages/wsc_syliusbundle_suluintegration && composer update --no-interaction \
  && composer cs-check && composer phpstan && composer test"
```
