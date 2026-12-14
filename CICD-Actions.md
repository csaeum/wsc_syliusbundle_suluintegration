# CI/CD – Forgejo Actions

Pipeline: `.forgejo/workflows/ci.yml`, bei jedem Push und bei Tags `v*`. Stufe 1 nach `git.md`:
kein externer Action-Aufruf, Checkout per git, Werkzeuge mit fester Version und fest eingetragener SHA256-Prüfsumme.

| Job | Zweck |
|-----|-------|
| `php` | `composer audit`, PHP-CS-Fixer (`@PSR12`, AGPL-Header), PHPStan Level 8 gegen aufgelöstes Sylius, PHPUnit (ohne laufenden Shop) |
| `sicherheit` | Gitleaks über die komplette Historie (`.gitleaks.toml`: nur die Dummy-HMAC-Secrets der Tests), Trivy, Semgrep |
| `build-release` | nur Tags `v*`, nur bei grünen Gates; baut das Paket per `git archive` (Inhalt: `.gitattributes`), legt das Forgejo-Release an und hängt das ZIP an |

Stufe 2 (GitHub): `.github/workflows/release.yml` läuft nur bei Tags (CodeQL für die Workflow-Dateien, nur bei öffentlichem Repo),
`.github/dependabot.yml` meldet nur Hinweise, Updates werden auf Forgejo umgesetzt.

`composer audit`: Drei transitive, verlassene Pakete von `sylius/sylius` sind in `composer.json` unter `config.audit.ignore-abandoned` begründet ausgenommen.

Lokal vorab (Pflicht vor Push):

```bash
cd ~/Entwicklungsumgebung/ddev/sylius-shop
rsync -a --delete --exclude vendor --exclude .git --exclude .phpunit.cache \
  ~/Entwicklungsumgebung/Forgejo/Sylius-Bundles/wsc_syliusbundle_suluintegration/ \
  packages/wsc_syliusbundle_suluintegration/
ddev exec sh -c "cd packages/wsc_syliusbundle_suluintegration && composer update --no-interaction \
  && composer cs-check && composer phpstan && composer test"
```
