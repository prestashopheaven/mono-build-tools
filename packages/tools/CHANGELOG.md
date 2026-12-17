# Changelog

## [1.12.0] - 2026-12-17

### Toegevoegd (heavennewsletterbridge 1.0.0)
- `testing.json > multistore_configuration`: globale waarden van de eigen sleutels van de module die de multistore-ronde
  schrijft voordat hij het configuratieformulier per winkelcontext test (`ps-multistore-shop.php set-global`). Voor een
  module die eigen waarden per winkel alleen toestaat in een modus waarin hij niet start (Newsletter Bridge: standaard
  "shared", eigen waarden per winkel met `SHOP_MODE` = `per_shop`). Sleutels van andere modules worden geweigerd.

## [1.11.0] - 2026-12-03

### Gewijzigd (retro heavenblogtranscreator 1.0.0)
- `shops integration <versie>` zet eerst de code van de werkmap in de winkel (cache leeg, installeren als de module er
  niet is): de tests draaien nooit meer op een oudere kopie in de container.
- `shops run` maakt een slot van de gedeelde instantie dat nog draait opnieuw uit het sjabloon: een slot van een eerdere
  run kon modules hebben die een vers sjabloon niet heeft (PrestaBlog/ETS gaven een waarschuwing in de rooktest).

### Toegevoegd
- `translations check` waarschuwt bij core-teksten waarvan de vertaling iets anders betekent dan een module meestal
  wil (`resources/translations/ambiguous-core.json`: "Title" in Admin.Global = aanhef, "State" = provincie, ...).

## [1.10.2] - 2026-12-02

### Opgelost
- `publish demo` leegt na het installeren of upgraden van de module ook de samengevoegde CSS/JS (CCC) van het thema
  (`Media::clearCache()`: bestanden weg, versie omhoog, dus een nieuwe bestandsnaam voor browsers en de CDN). PrestaShop
  leegt bij een module-upgrade alleen de Symfony-cache; de demo bleef daardoor de oude CSS van een module tonen
  (heaveneventcalendar 1.0.1: de bundel van 1.0.0, lange titels liepen buiten hun dag).

## [1.10.1] - 2026-12-02

### Opgelost
- De multistore-check van de winkeltests ("values per shop and group", de keep-check na een upgrade en de reset)
  leest en schrijft een meertalige configuratiesleutel (rijen in configuration_lang, bijv. een bloktitel per taal) per
  taal. Eerst werd een gewone markering naast de taalrijen nooit teruggelezen en leek winkel 1 de globale waarde kwijt
  (gevonden in heavenproductfaq 1.0.0).

## [1.10.0] - 2026-12-02

### Toegevoegd
- De FAQ van elke module (DOCS-12): `docs/content/<iso>/faq.json` (`src/docs-faq.php`). `docs init` maakt het
  skelet en de kopieën om te vertalen, `docs status`/`check` controleert aantal (5-15), slugs, lengtes, TODO,
  contactgegevens, AI-vermeldingen en de vertaling, `docs mark-translated <iso> faq` legt een vertaling vast.
- `publish shop`: deel `faq` zet de vragen in de FAQ-module van de verkoopwinkel (Product FAQ & Rich Snippets,
  `heavenproductfaq_items`): eigen items op sleutel toevoegen, bijwerken, verwijderen; handgemaakte items blijven.

## [1.9.3] - 2026-11-21

### Toegevoegd
- `shops run|behat` geeft Behat de naam van de PrestaShop-container van de winkel mee in `PS_SHOP_CONTAINER`
  (`psh-shops-s<n>` voor een slot van de gedeelde instantie, anders `<module>-ps<versie>-prestashop-1`): een context die
  met `docker exec` PHP in de winkel draait (heavenproductstocksorting), vond de container van een slot niet.

## [1.9.2] - 2026-11-21

### Opgelost
- De multistore-controle van het configuratieformulier nam het filterformulier van een grid voor het
  instellingenformulier (`<form id="<grid>_filter_form">`; heavenfooterpaymenticons, waar Configureren de lijst met
  iconen opent): filterformulieren tellen niet meer mee, en opent Configureren een pagina zonder instellingenformulier,
  dan volgt de controle de link naar `/modules/<module>/settings` of `/configuration` op die pagina.

## [1.9.1] - 2026-11-21

### Opgelost
- De multistore-controle van het configuratieformulier (`shops run`, ronde multistore) faalde sinds 1.6.1/1.8.0 op
  modules die eerder groen waren (gevonden bij de overstap van alle modules naar 1.9, 2026-11-21): een getalveld met
  `min`/`max` kreeg 71..73 (heavencmsblog: 1-50) en de pagina bewaarde niets zonder foutmelding; een rode melding die
  de pagina altijd toont (heavenbingindexnow: het risico van versturen aan het eind van het verzoek) gold als fout van
  het opslaan. Nu: getalmarkers binnen `min`/`max` (max, max - 1, max - 2), een opslag die niets bewaart telt als
  geweigerd (het volgende veld wordt geprobeerd), en rode meldingen die er vóór het opslaan al stonden tellen niet.

## [1.9.0] - 2026-11-19

### Toegevoegd
- `publish shop` vult en ververst het hele verkoopproduct (George, 2026-11-19; `src/publish-shop-content.php`):
  de features van het thema (PrestaShop-versies, Multistore compatible, ondersteunde talen, overrides, demo-links; de
  oude feature "Multistore" gaat eraf), een korte unieke referentie (H + beginletters: HPDA), de categorie (voorstel
  uit de Addons-categorie, `docs.json > sales.category`, of nieuw met SEO-teksten uit `sales.new_category`), de
  changelog uit `CHANGELOG.md` (de Engelse regels onder elke versie, in elke taal; Product Changelog 1.4.0) en de
  extra velden van het thema (Features-lijst uit de omschrijving, documentatielink; heaventhemefields 1.7.0).
- `publish shop --update --only=texts,images,features,reference,category,changelog,extra` en `--all` (elke module).

### Gewijzigd
- `--update` verandert de vriendelijke URL van een bestaand product niet meer, vindt een product ook op zijn naam
  (handgemaakte producten met een eigen referentie), en de handmatige zip-stap is weg (Sales Sync doet dat).
- Een feature met meerdere waarden wordt maar één keer aangemaakt.

## [1.8.0] - 2026-11-19

### Gewijzigd (retro heavenbingindexnow 1.0.0)
- TST-07 telt alleen echte dispatches in code: `new <Naam>Command(` of een named constructor `<Naam>Command::forShops(`;
  een naam in een comment of docblock telt niet meer.
- `factory gate verify`: elk acceptatiescenario (A<n>) moet in de docblock of de naam (`testA<n>...`) van een
  testmethode staan; een klasse-docblock telt niet (`testAcceptanceIds()`).
- Multistore-ronde: een e-mailveld (EmailType) krijgt een e-mailmarkering (`ms-bo-all@example.com`), zodat een
  formulier zonder tekstveld toch getest wordt.
- Rooktests: alleen PHP-foutuitvoer ("Fatal error:" met dubbele punt, een uncaught exception, stack trace,
  "Invalid token") faalt, niet dezelfde woorden in een gewone tekst (`src/smoke-error.php`).
- Release-gate: een nieuw verkoopproduct dat op de pin van heavensalessync wacht, noemt die stap met het productnummer.
- `publish`: haalt de tags op voordat het een versie "niet gereleased" noemt; `publish demo` warmt de homepage op na
  het legen van de cache, voor de test (een koude eerste aanvraag gaf een 504 en een rollback).

## [1.7.1] - 2026-11-18

- De wijziging van 1.6.2 (hieronder), opnieuw uitgebracht boven 1.7.0: tag v1.6.2 kwam na v1.7.0, dus Composer koos 1.7.0 zonder deze fix.

### Opgelost
- Multistore-ronde, "configuration page per shop context": ook een `<input type="number">` is een kandidaat-veld (met
  de numerieke markeerwaarde). Een formulier met alleen getalvelden en één e-mailveld (`heavenipriskdetector`) had
  anders geen veld dat de markeerwaarde aanneemt.

## [1.7.0] - 2026-11-18

### Toegevoegd
- Gedeelde instances voor winkeltests en docs met een wachtrij (`src/instance.php`, `src/queue.php`; werkruimte
  `docs/factory/queue.md`). `ps-module instance enable|disable` zet ze aan of uit (standaard uit, nooit in CI;
  `PS_TEST_INSTANCE=off|shops|docs|all` per commando). Aan: zware `shops`-commando's en de docs-screenshots wachten
  op hun beurt (lease: max N per pool, één per module, `testing.json > exclusive` alleen) en draaien op een slot
  `psh-<pool>-s<n>` van één gedeelde MySQL, gemaakt uit een sjabloon per PrestaShop-versie (9 s in plaats van een
  installatie van 41 s). De docs gebruiken een sjabloon met hun talen al geïnstalleerd.
- `ps-module queue` (submit, status, wait, result, list, cancel, set, pools) en `ps-module instance` (status,
  enable, disable, template, down).
- `ps_lock_at()` in `lock.php`: locks in een eigen map zonder `PS_MODULE_LOCK_DIR` van het proces te veranderen.

## [1.6.1] - 2026-11-18

### Opgelost
- Multistore-ronde, "configuration page per shop context": de check vulde altijd het eerste tekstveld met zijn
  markeerwaarde. Heeft dat veld eigen validatie (een e-mailadres, een drempel onder een andere), dan weigerde het
  formulier de waarde en faalde de check ("saving failed: One of the email addresses is not valid",
  `heavenipriskdetector` 1.2.0). Hij probeert nu de tekstvelden op volgorde tot het formulier er een opslaat
  (`msPickTextField()`, met tests); een geweigerde poging schrijft niets.

## [1.6.0] - 2026-11-18

### Nieuw
- `ps-module layout <ps-versie> <pad> [--selector=<css> ...] [--lang=<iso>] [--fo]` (`src/layout.php`): opent één pagina
  van de testwinkel van de module in Playwright (de docs-tools-container), in een taal naar keuze, en meldt per selector
  het aantal treffers, of het eerste element zichtbaar is en zijn positie; screenshot en JSON in `.cache/layout/`.
  Exit 1 als een selector ontbreekt of verborgen is. De runner (`resources/docs/runner.cjs`) kan daarvoor per shot
  `measure` meten.
- `ps-module factory abandon --reason=...`: beëindigt een gestopte run, archiveert de spec in
  `docs/ideeen/dropped/` en verwijdert `.factory/` (en een lege nieuwe repo-map).
- `publish status --check` toont de moduleversie per plek: de interne testwinkel, de demowinkel (laatste
  `publish demo`) en de verkoopwinkel (zip geleverd door de sales sync van de update-server).

## [1.5.1] - 2026-11-18

### Verwijderd
- `publish status` heeft geen stap "Addons upload" meer en `publish done addons` bestaat niet meer.
- `publish docs` en `publish demo` legen de Cloudflare-cache niet meer (`CLOUDFLARE_*` wordt niet meer gebruikt).
  Beide doet George zelf met de hand.
- `resources/factory/spec.schema.json`: `publish.addons` vervalt.

## [1.5.0] - 2026-11-18

### Verwijderd
- De CPU-bewaking (`src/cpu.php`, op verzoek van George): geen wachten op de CPU-belasting voor testwinkels en PHPStan,
  geen lock `shop-stack` (testwinkels van verschillende modules draaien weer naast elkaar), geen `cpus` per container,
  PHPStan weer met zijn eigen aantal workers. De instellingen `PS_MODULE_CPU_*` en `PS_MODULE_SHOP_CPUS` doen niets meer.

## [1.4.1] - 2026-11-18

### Opgelost
- Design-gate: een lege lijst is een keuze ("deze wijziging voegt geen tabel toe"). Elk veld van `design.json` moet er
  staan; alleen `covers` (en bij een nieuwe module `contexts`) mag niet leeg zijn. Gevonden in de pilot Cart Journey
  1.4.1 (alleen CSS).

## [1.4.0] - 2026-11-18

### Nieuw
- `ps-module factory gate release` vraagt de update-server (`UPDATE_SERVER_URL`, standaard
  https://updates.prestahaven.com) of de versie geaccepteerd is en, als de spec naar de verkoopwinkel publiceert, of
  de sales-sync-job klaar is (`factory_release_status()`, `factory_release_problems()`). Het verzoek is ondertekend met
  de release-sleutel (`UPDATE_SIGNING_KEY`): geen extra geheim.

## [1.3.0] - 2026-11-18

### Nieuw
- `ps-module make cqrs [--dry-run]` (`src/make.php`, Module-Factory P7): schrijft uit `.factory/design.json` per command
  en query de berichtklasse (getypte read-only velden met getters) en de handler met `handle()`, en zet de tag van
  de handler voor de bus van de module in `config/common.yml`. Bestaande bestanden worden nooit overschreven; de
  logica en de tests schrijft de build-stage (de gates eisen ze).
- `ps-module find --pitfalls "<onderwerp>"`: zoekt in de valkuilen-index (build-pitfalls).

## [1.2.0] - 2026-11-18

### Nieuw
- `resources/factory/spec.schema.json`: het schema van `.factory/spec.json` (naam, bereik, needs, instellingen met
  scope, schermen, mails, data, externe diensten, randgevallen, multistore, compatibiliteit, acceptatiescenario's,
  marketing, logo, publiceren, buiten scope, en bij een wijziging `change`). De intake-gate controleert het
  (`factory_schema_problems()`), plus een acceptatiescenario per need.

### Gewijzigd
- Volgorde van de stages: content komt vóór verify (de definition of done bouwt de docs, dus de teksten moeten er
  eerst zijn).

## [1.1.0] - 2026-11-18

### Nieuw
- `ps-module factory init|status|gate|approve|review|wait-package` (`src/factory.php`): de pipeline van de
  Module-Factory per module-repo in `.factory/` (state, spec, research, design, reviews). Een gate slaagt alleen als
  alle eerdere gates op hun huidige invoer geslaagd zijn; een stempel hoort bij de hash van zijn invoer, dus een
  gewijzigde spec, design of code maakt hem (en de latere) verouderd. Geen commando om een gate met de hand af te
  vinken.
- CPU-bewaking (`src/cpu.php`, besluit F9: de pc nooit boven 80 % CPU): een testwinkel, PHPStan en docs-screenshots
  starten pas onder de startgrens (`PS_MODULE_CPU_START`, standaard 60 %); PHPStan met een beperkt aantal workers
  (`PS_MODULE_CPU_WORKERS`, standaard een kwart van de cores); elke container een CPU-limiet (PrestaShop
  `PS_MODULE_SHOP_CPUS`, standaard 2; database 1); één testwinkel-stack tegelijk over alle modules en sessies (lock
  `shop-stack`). `PS_MODULE_CPU_GUARD=0` zet het wachten uit (CI).
- `ps-module rules ...` start `bin/rules.php` van build-rules-core (mono-build-rules).

## [1.0.4] - 2026-11-17

### Opgelost
- Multistore-ronde, "configuration page per shop context": de formulierlezer (nu `msParseFormPage()`, met tests) liet
  elke `<input>` alles tot de volgende `</select>` of `</textarea>` opslokken. In een winkel- of groepscontext viel het
  veld na zijn multistore-vinkje daardoor weg, en de check meldde "the page does not show the own value with a ticked
  checkbox" terwijl de pagina het goed toonde (gevonden met `heavencategorysuggestions`, veel velden met selects erna).
  Alleen een textarea en een select hebben nu inhoud, zoals in `HtmlForm` van build-testing-php.

## [1.0.3] - 2026-11-07

### Nieuw
- `ps-module mono register` zet de Packagist-webhook (push, het Packagist-token als secret, via stdin) op elke
  split-repo die hem nog niet heeft. Zonder die hook toont Packagist het package als "not auto-updated". Bestaande
  hooks blijven staan; zonder `PACKAGIST_USERNAME`/`PACKAGIST_TOKEN` in de `.env` slaat hij de stap over.

## [1.0.2] - 2026-11-07

### Nieuw
- `PS_TEST_BASE_PORT` overschrijft `testing.json > base_port` voor de testwinkels (`shops`, `docs`). De monorepo-CI zet
  hem op 20000: de 5xxxx-poorten vallen in het ephemeral-bereik van de GitHub-runners, waar een poort soms al bezet is
  ("address already in use", gezien op core 9.2.0 en integration 8.2.8). De poortberekening staat nu op één plek
  (`src/shop-port.php`).

## [1.0.1] - 2026-11-07

### Opgelost
- `ps-module mono check`: de coverage-gate telt ook de `if (!defined('_PS_VERSION_'))` van de guard niet mee. PHP 8.1
  ziet die als statement en hij draait al als de klasse laadt, vaak voordat de coverage begint; daardoor faalde de gate
  in CI (PHP 8.1) op `runtime-core` terwijl hij lokaal 100 % gaf.

## [1.0.0] - 2026-11-07

### Gewijzigd
- `module-dev-tools` heet nu `prestashopheaven/build-tools` en staat in de monorepo `mono-build-tools` van de
  package-collectie (workspace `docs/packages/`). Licentie MIT (was AFL-3.0). Het commando blijft `ps-module`. Modules die
  nog `module-dev-tools` 1.x gebruiken, werken gewoon door; ze gaan over bij hun volgende update (D10).
- `ps-module link` koppelt ook de packages van de monorepo's (`libraries/mono-*/packages/*`), met de ene versie van
  elke monorepo.
- `ps-module phpstan` leest zijn config uit `PS_PHPSTAN_DIR` als die gezet is (monorepo's genereren hem).

### Nieuw
- `ps-module mono`: `new`, `package`, `validate`, `check` (de definition of done van elk package: regels, lint,
  coding standard, PHPStan per PrestaShop-versie, PHP-compatibiliteit, conventies, unit-tests met coverage-gate),
  `check-release`, `set-version`, `packages`, `matrix`, `register` (GitHub-repo's, deploy keys, secrets; repo-omschrijving op één regel, max. 350 tekens en `%` uitgeschreven).
- `ps-module find "<behoefte>" [--external]`, `ps-module ps find|check` en `ps-module external check|find`: de
  package-index, de PrestaShop-index en de externe check van `mono-build-knowledge`. `check` draait ook `ps check` als
  de module `build-prestashop-index` heeft.

## [1.26.0] - 2026-11-02

### Gewijzigd
- Multistore-ronde, upgrade vanaf een **legacy release** (een tag zonder `composer.json`: een module van vóór
  module-kit, bijvoorbeeld een Addons-module die als nieuwe major in de PrestaHaven-structuur is herschreven): de module
  hoeft na de upgrade alleen aan te staan in de winkels waar de oude versie aan stond (die installeerde via `bin/console`
  alleen in de standaardwinkel), en een nieuwe configuratiesleutel mag naast zijn globale waarde de winkel- en groepsrijen
  houden van een sleutel die bij de upgrade verdween (hernoemde sleutels houden de waarden per winkel van de winkelier).
  Hooks moeten nog steeds in elke winkel staan. Voor upgrades vanaf een module-kit-release blijft alles even streng.
  Nieuwe functie `msUpgradeStateProblems()` met tests. Gevonden met `heavendeliverycopy` 1.0.1 -> 2.0.0.

### Toegevoegd
- `testing.json > legacy_configuration_prefixes` (bijv. `["HEAVEN_DELIVERY_COPY"]`): de sleutelprefixen van een oudere
  versie van de module met een andere naamgeving. De snapshots van `ps-module shops` (`ps-probe.php`, dat nu een lijst
  prefixen aanneemt) zien die sleutels dan ook: de upgradetests zien dat ze hernoemd worden, en na een uninstall mag er
  ook van die sleutels niets overblijven.

## [1.25.4] - 2026-10-30

### Opgelost
- `ps-module publish status` noemde voor de Addons-upload `dist/<module>.zip`, de directe build met de
  updater-melding en zonder `module_key`. Het noemt nu de Addons-build `dist/addons/<module>.zip` (UPD-04,
  `publish_addons_zip()`). Gevonden met `heavenfooterpaymenticons`.

## [1.25.3] - 2026-10-28

### Opgelost
- Multistore-ronde van `ps-module shops run`: een configuratiepagina zonder instellingen (de module heeft geen
  configuratiesleutels, de pagina legt alleen uit) faalde op "no Symfony form found". De formuliertest draait nu alleen
  voor een module met configuratiesleutels (`msConfigurationFormTest()`); anders staat in de log waarom hij overgeslagen
  is. Gevonden met `heavenproductasnew`.

## [1.25.2] - 2026-10-25

### Opgelost
- `ps-module git pr --release … --publish` stopte met "Undefined constant GITFLOW_PS_LINES": de constanten stonden onder
  de opdrachtregelcode van gitflow.php en bestonden nog niet toen die draaide.

## [1.25.1] - 2026-10-25

### Gewijzigd
- Docs-screenshots verbergen de PrestaHaven Updater-melding van module-kit (`#prestahaven-updater-notice`): handleidingen
  en marketingbeelden zijn hetzelfde voor de directe en de Addons-versie.

## [1.25.0] - 2026-10-25

### Toegevoegd
- Twee builds (`ps-module build`, UPD-04): `dist/<module>.zip` (directe verkoop en update-server, met de
  updater-melding van module-kit, `module_key` leeg) en `dist/addons/<module>.zip` (Addons: zonder melding, met
  `module_key` uit `module.spec.json`, autoloader opnieuw gemaakt; de build stopt als er nog `updates.prestahaven.com`
  in staat). `distribution: own-clients` heeft geen Addons-build. `validate-zip` controleert beide, `validator-api`
  de Addons-build, en `shops run` installeert en test ook de Addons-zip.
- `ps-module update secret [--all | --repo=…] [--check]`: zet `UPDATE_SIGNING_KEY` als repository-secret (privé-repo's
  op GitHub Free kunnen het organisatie-secret niet gebruiken); `ps-module git pr --release` doet dat zelf als het
  ontbreekt.
- Conventiecheck UPD-01..03: de release-workflow ondertekent en hangt de Addons-build aan, geen `module_key` in de
  broncode, een eigen `hookDisplayAdminAfterHeader` heeft `insteadof ModuleBase`.

## [1.24.0] - 2026-10-24

### Toegevoegd
- Gratis modules in de docs: `docs.json > marketing.price` mag `0` zijn (een module die niet via Addons wordt
  verkocht, zoals de PrestaHaven Updater). Elke andere prijs blijft tussen 49.99 en 4999.99; het marketingblad toont
  "Free" in plaats van "€ 0.00".

## [1.23.0] - 2026-10-24

### Toegevoegd
- `ps-module sign <zip>`: ondertekent een release-zip voor de update-server (`<zip>.sig`, ed25519, sleutel uit
  `UPDATE_SIGNING_KEY`). De ondertekende verklaring bevat module, versie, sha256 en de publicatie-instructies;
  `--trailers-from=HEAD` leest de `Update-*`-trailers van de releasecommit (voor de release-workflow).
- `ps-module update-keys generate | public`: het sleutelpaar; de privésleutel gaat naar `.env` en het
  organisatie-geheim op GitHub (via `gh`, stdin) en wordt nooit getoond.
- `ps-module update backfill-signatures`: ondertekent bestaande GitHub-releases zonder `.sig` en zet de `.sig` erbij.
- `ps-module git pr --release X.Y.Z --notes=… --publish`: titel `Release X.Y.Z - …` en de `Update-*`-trailers in de
  PR (PrestaShop-lijnen uit `testing.json`, PHP vanaf `php_min`); `ps-module git merge` squasht met die trailers in de
  commit, zodat de update-server de release automatisch accepteert.
- Tests: ondertekenen, trailers, lijnbereiken, foutgevallen en de route PR-body → squash-commit → handtekening.

## [1.22.0] - 2026-10-24

### Toegevoegd
- `publish shop` (aanmaken en `--update`): afbeeldingen per taal. Heeft de verkoopwinkel de module Language-Specific
  Product Images (webservice-resource `heavenlangimages_images` met GET + PUT voor de sleutel), dan komt elke
  screenshot als frame per winkeltaal (`docs/framed/<iso>/<id>.png`, Engels voor een taal zonder eigen frame) en krijgt
  elke afbeelding na het uploaden zijn talen en zijn bijschrift (de titel van het frame; bij de cover de productnaam)
  via die resource. Een geweigerde PUT laat die afbeelding voor alle talen staan en wordt een handmatige stap. Zonder
  de resource werkt het als voorheen (cover + Engelse frames voor alle talen); het plan zegt waarom.
- Eigen tests: frames per taal met talen en bijschriften, zonder PUT-recht zoals voorheen, een geweigerde PUT als
  handmatige stap, het bijschrift (max. 128 tekens, zonder `< > = { }`) en de XML van de resource. De nep-webservice
  kent de resource (`image_languages_module`).

## [1.21.1] - 2026-10-24

### Opgelost
- `docs build`: een screenshot van een XML-pagina (een sitemap, een feed) faalde met "page.addStyleTag: Cannot read
  properties of null". De runner kijkt nu naar het Content-Type van de pagina: een niet-HTML-pagina krijgt geen
  verbergstijl en geen `page.evaluate()` (die komt in Chromes XML-weergave nooit terug) en wordt gefotografeerd zoals de
  browser hem toont. `click`, `wait_for`, `selector` en `scroll_to` op zo'n pagina geven een duidelijke fout in plaats
  van te blijven hangen. Gevonden in `heavenlangimages` (afbeeldingssitemap per taal); met de hand getest in de
  docs-image tegen een XML- en een HTML-pagina.

## [1.21.0] - 2026-10-24

### Toegevoegd
- Docs-site (`publish site`/`publish docs`): elke taal op de pagina met alle handleidingen heeft zijn vlag, voor de
  naam in de lijst en in de grote PDF-knop (bij rechts-naar-linkstalen rechts). De vlaggen staan als
  `flag-<land>.svg` naast `index.php` (flag-icons 7.6.0, MIT, in `resources/publish/flags/`); welk land bij welke taal
  hoort staat als `flag` in `resources/languages.json`. Een taal zonder vlag krijgt alleen zijn naam.
- Eigen tests: `PublishSiteTest` (elke taal heeft een vlag, de site krijgt de vlaggen en toont ze, een onbekende of
  vreemde vlagwaarde wordt niet gekopieerd).

## [1.20.1] - 2026-10-23

### Gewijzigd
- Onderhoud: teksten van de introductiepagina van de demo en de standaardnaam van de demowinkel bijgewerkt, metadata
  en bestandsheaders bijgewerkt.

## [1.20.0] - 2026-10-23

### Toegevoegd
- `ps-module demo-site apply <dir> [note] [--no-snapshot] [--dry-run]`: uploadt een map met `apply.php` naar de
  demoserver en draait `demo-site.sh apply`: `apply.php` in de winkel zoals hij is (met `DEMO_SITE_URL` en
  `DEMO_SITE_ADMIN_DIR`), met hetzelfde vangnet als `deploy`: test ervoor en erna, bij een fout (geen `APPLY-OK`, of
  pagina's die sindsdien kapot zijn) gaat de database terug, anders een nieuwe demo-snapshot en een VPS-snapshot. Voor
  de testgegevens van alle modules in de demo (`MODULES/test-site`, `php test-site/test-site.php demo`).
- Introductiepagina van de demo (`demo-settings.php`): per module een link "Things to try" naar `/test-site/#<module>`
  als de testgegevens van die module in de winkel staan, en `data-module`/`data-version` op elke module (leesbaar voor
  tools).
- Eigen tests: `PublishDemoApplyTest` (bestanden van de map, weigeren zonder `apply.php`, dry run, het serverscript).

## [1.19.0] - 2026-10-22

### Toegevoegd
- Meerdere modules tegelijk (andere terminals, andere Claude-sessies): commando's die iets gedeelds gebruiken wachten
  op elkaar met een lock (`src/lock.php`) in plaats van elkaar in de weg te zitten. `demo-server`: `publish docs`,
  `publish demo`, `publish vps-snapshot` en elk `demo-site`-commando (met `--env=<file>` een eigen lock per server);
  `sales-shop`: `publish shop`; `shops-<module>`: elk `shops`-commando en de screenshots van `docs`; `docs-image`: het
  bouwen van de docs-image. Een wachtend commando meldt elke minuut wie het lock heeft (commando, module, proces,
  sinds) en gaat verder zodra het vrij is; na `PS_MODULE_LOCK_TIMEOUT` seconden (3600) stopt het. De locks staan in
  `MODULES/.cache/locks/`; het besturingssysteem geeft ze vrij als het proces stopt, ook na een crash. Een commando dat
  door een lockhouder is gestart (de `shops`-commando's van `docs build`) wacht niet op zichzelf. `--dry-run` wacht niet.
- `shops up`/`run`: stopt met een duidelijke melding als een container van een ander project (of een ander programma)
  de poort van de winkel al gebruikt, in plaats van tegen de verkeerde winkel te testen.
- `demo-install.php` (`publish demo`): na de installatie of upgrade krijgt elk profiel behalve SuperAdmin dat rechten
  op de module heeft (de profielen die modules mogen beheren, zoals het beperkte demo-account) alle rechten op de
  back-office-pagina's van de module (PrestaShop geeft die alleen aan SuperAdmin), en verliest het het recht om de
  module te verwijderen. Bij elke upgrade opnieuw (nieuwe tabs). `php demo-install.php --rights <module>` doet alleen dit.
  Getest op PrestaShop 9.2.0.

### Gewijzigd
- `shops behat`/`run`: is `tests/behat/composer.json` gewijzigd sinds de laatste installatie (bijv. een hernoemde
  namespace), dan worden de Behat-dependencies en de autoloader eerst bijgewerkt; anders vond Behat de contexts niet
  ("FeatureContext context class not found"). Vastgelegd met een hash van `composer.json` in `tests/behat/vendor/`.
- `validate`: de cache van de validatorregels (in de temp-map, gedeeld door alle modules) wordt atomair geschreven.
- Eigen tests: `LockTest` (wachten, melding, timeout, vrijgave na een crash, kindprocessen).

## [1.18.0] - 2026-10-22

### Toegevoegd
- `ps-module publish shop --update [--dry-run]`: werkt het bestaande product in de verkoopwinkel bij voor een nieuwe
  versie (gevonden op de referentie; zonder product stopt het met exitcode 1). Naam, korte en lange omschrijving,
  meta-teksten en vriendelijke URL komen in elke taal van de winkel opnieuw uit de module, zoals bij het aanmaken; de
  afbeeldingen worden vervangen: eerst de nieuwe uploaden (cover, dan de screenshots in de volgorde van `docs.json`),
  dan de teksten opslaan, dan de oude afbeeldingen weg en dan de eerste nieuwe als cover. Een mislukte upload of een
  geweigerde opslag haalt de nieuwe afbeeldingen weer weg: het product blijft zoals het was. De features
  (Multistore: Ja) staan er daarna zeker op. Prijs, belastingregel, categorieën, actief/inactief, voorraad, het bestand
  van het virtuele product, zichtbaarheid en referentie blijven staan: de webservice-PUT krijgt het volledige product
  terug, zonder de velden die de winkel bij een PUT weigert (`manufacturer_name`, `quantity`, `new`,
  `position_in_category` en wat de synopsis read-only noemt), zonder lege velden (anders wordt NULL 0) en van de
  associaties alleen `product_features` (PrestaShop laat de andere dan staan; 8.1 weigert een lege `product_bundle`);
  na afloop wordt vergeleken. Een DELETE van een afbeelding wordt gecontroleerd door het product terug te lezen
  (PrestaShop 8.1 verwijdert en antwoordt dan HTTP 500). Toont per tekstveld in hoeveel talen het verandert en legt de
  stap `shop` vast. Extra webservicerechten: `products` PUT en `images` DELETE; die worden vooraf gecontroleerd.
  Getest op PrestaShop 8.1.0 en 9.2.0.
- Eigen tests van het package (`vendor/bin/phpunit`, ook in CI): `publish shop --update` tegen een nep-webservice die
  PrestaShops PUT-regels nadoet.

## [1.17.1] - 2026-10-22

### Gewijzigd
- `publish shop` maakt geen dubbel product meer: heeft de winkel al een product met dezelfde naam (in een van de
  talen, bijv. met de hand gemaakt met een andere referentie), dan stopt het en zegt het welk product; zet daar de
  referentie op de technische modulenaam, dan herkent `publish shop` het voortaan. `--force` maakt toch een nieuw
  product.

## [1.17.0] - 2026-10-22

### Toegevoegd
- `ps-module publish shop [--dry-run]`: de module als product in de eigen verkoopwinkel, via de PrestaShop-webservice
  (`SALES_SHOP_URL` + `SALES_SHOP_WEBSERVICE_KEY`, optioneel `SALES_SHOP_CATEGORY_ID` en
  `SALES_SHOP_TAX_RULES_GROUP_ID`). Alleen op commando. Het product komt er één keer, altijd **inactief** (teruggelezen
  ter controle), als virtueel product met naam, korte en lange omschrijving, meta-teksten en vriendelijke URL in elke
  taal van de winkel (teksten uit `module.spec.json`, `i18n/<iso>.json` en `docs/content/<iso>/marketing.json`; een
  taal zonder teksten krijgt Engels), de prijs uit `docs.json > marketing`, de cover en de Engelse framed screenshots
  als afbeeldingen en de feature Multistore: Ja (`resources/publish/shop-features.json`, bestaande wordt hergebruikt).
  Een bestaand product (zelfde referentie) wordt nooit aangepast. De zip blijft handwerk: PrestaShop heeft geen API
  voor bestanden van virtuele producten. Getest op PrestaShop 8.1.0 en 9.2.0.
- Publicatie-checklist: stap `shop` (Verkoopwinkel); `publish done shop` legt vast dat de zip van een nieuwe versie met
  de hand in het product staat.

## [1.16.3] - 2026-10-21

### Gewijzigd
- Demowinkel, introductiepagina `/start/`: elke module krijgt een link naar zijn docs-site
  (`<DOCS_SITE_URL>/<module>/index.php`). Zonder `DOCS_SITE_URL` is dat het eigen domein van de winkel, en dan alleen
  voor modules waarvan `<module>/index.php` in de winkelroot staat (geen dode links).
- `publish docs` schrijft daarna de introductiepagina van de demowinkel opnieuw (`demo-site.sh settings intro`, als
  `DEMO_SITE_SSH_HOST` gezet is), zodat de link meteen verschijnt en niet pas na de nachtelijke reset. Lukt dat niet,
  dan is het een waarschuwing.

## [1.16.2] - 2026-10-21

### Opgelost
- Multistore-ronde, upgrade-test "keeps shop values" (MS-03): een configuratiesleutel die de nieuwe versie bewust
  verwijdert (niet meer in `ModuleDefinition`, en na de upgrade in geen enkele winkel, groep of globaal meer aanwezig)
  telt niet meer als verloren winkelwaarde. Blijven er toch rijen van zo'n sleutel achter, dan meldt de check dat
  (INS-04). Gevonden bij `heavenproductlistorder` 1.1.0, dat `..._STOCK_FIRST` vervangt door `..._GROUP_ORDER`.

## [1.16.1] - 2026-10-21

### Gewijzigd
- VPS-snapshots (TransIP): de oudste snapshot blijft altijd (het beginpunt); vóór een nieuwe gaat de meest recente
  weg. `TRANSIP_SNAPSHOT_KEEP` is standaard 2 (minimaal 2): de oudste + de nieuwste. Na het verwijderen wacht het tot
  de VPS vrij is.

### Opgelost
- `TRANSIP_PRIVATE_KEY` (en andere sleutels) in `.env` over meerdere regels, tussen aanhalingstekens, met `\n` of met
  verloren regeleinden (gekopieerd van een webpagina) wordt nu gelezen; lukt het niet, dan zegt de melding waarom
  (zonder de sleutel te tonen).
- Een verkeerde `TRANSIP_VPS_NAME` (de omschrijving in plaats van de technische naam) noemt de VPS'en van het account.

## [1.16.0] - 2026-10-21

### Toegevoegd
- `-v` / `--verbose` voor elk commando (overal op de regel, of `PS_MODULE_VERBOSE=1`): elke stap, elk gestart programma
  met map, exitcode en tijd, gelezen instellingen, en bij `publish`/`demo-site` de SSH-login, elke upload, elk
  servercommando en elk HTTP-verzoek; `demo-site.sh`, `demo-install.php`, `demo-settings.php` en
  `demo-server-check.sh` melden op de server dan ook elke stap (`VERBOSE=1`). Op STDERR, geheimen als `***`
  (`src/verbose.php`, `src/publish-sftp.php`).
- `COMMANDS.md`: alle commando's met al hun parameters, opties en standaardwaarden, ook die van `demo-site.sh` op de
  server.
- `demo-site check`: controleert de demoserver zonder iets te wijzigen (commando's, PHP-versie en -extensies, webserver,
  winkelmap, databasevariabelen via de eigen `parameters.php`, wat PHP achter de webserver ziet, of de server de eigen
  site bereikt).
- `demo-site install-prestashop [<versie>]`: installeert PrestaShop op de demoserver vanuit de lokale cache, met de
  database uit `.db_credentials` (alleen via een privébestand, nooit op een opdrachtregel), de taalpakketten van de
  lokale demo en zonder demoproducten; een mislukte poging kan opnieuw.
- Alle uitvoer van `ps-module publish`/`demo-site` wordt gemaskeerd: host, gebruiker, wachtwoorden, sleutels en de
  database-instellingen verschijnen als `***`.
- Demowinkel: mappen die niet bij de demo horen (docs-mappen met `.docs-site`, `.well-known`, `DEMO_SITE_KEEP_PATHS`)
  zitten niet in snapshots en blijven bij een reset staan; `publish docs` zet de `.docs-site`-markering.
- Demowinkel: de rooktest zoekt zelf een route als de server de eigen site niet bereikt (127.0.0.1, eigen adressen).
- Demowinkel: HTTPS achter een proxy (Cloudflare "Flexible", load balancer): `HTTPS=on` uit `X-Forwarded-Proto` /
  `CF-Visitor` bovenaan de `.htaccess`, en de inlog-redirect gebruikt het https-adres van de winkel.
- `DEMO_SITE_CRON_INSTALL=no`: de nachtelijke taak niet in crontab (bij Hestia/Plesk in het paneel inplannen).
- `demo-site vps-snapshot --dry-run` logt echt in bij TransIP (alleen-lezen) en toont de VPS en snapshots.

- Cloudflare: na `publish docs` en `publish demo` worden de PDF's en de statische bestanden van de module (`logo.png`,
  `views/**`) uit de Cloudflare-cache gehaald (`CLOUDFLARE_API_TOKEN` met Cache Purge + `CLOUDFLARE_ZONE_ID`); zonder die
  instellingen staan de adressen in de uitvoer om met de hand te purgen. Ze houden in elke versie hetzelfde adres, dus
  Cloudflare bleef het oude logo tonen.

### Gewijzigd
- Rooktest op de server: de route naar de eigen site wordt gezocht met `robots.txt` (statisch) en 30 s in plaats van
  de homepage en 10 s. Vlak na het legen van de cache duurde de homepage langer, waardoor geen route gevonden werd,
  de test via Cloudflare HTTP 000 gaf en een geslaagde deploy werd teruggedraaid.
- `demo-settings.php` schrijft elk bestand via een tijdelijk bestand + rename en stopt als dat niet lukt. Op de server
  hoorde `start/index.html` bij root (een commando als root); de introductiepagina bleef zo stil op een oude versie staan
  terwijl de uitvoer "geschreven" meldde. Nieuw: `demo-site settings intro` (alleen de introductiepagina).
- `demo-site.sh deploy` test de winkel ook vóór de install en draait alleen terug op pagina's die daarna stuk zijn:
  instellingen die met de hand veranderd zijn (bijv. vriendelijke URL's of demomodus uit) houden een module niet meer
  tegen; ze staan wel in de uitvoer.
- `publish demo` (`demo-site.sh deploy`) installeert of upgradet alleen die module in de winkel zoals hij is: geen
  restore van de laatste snapshot meer vooraf (die zette de hele winkel terug en overschreef wijzigingen op de server),
  en alleen de introductiepagina wordt herschreven (`DEMO_SETTINGS_ONLY=intro`), niet de talen, medewerker, logo's en
  inlogregels. Faalt de install of de rooktest, dan komen alleen de modulemap en de database van vlak daarvoor terug.
  Daarna nog steeds een nieuwe snapshot, zodat de nachtelijke reset de module houdt.
- SSH: is `*_KEY` geen leesbare sleutel en staat er een wachtwoord, dan wordt met het wachtwoord ingelogd.
- Foutmeldingen en droge runs noemen geen hostnamen of gebruikers meer.
- `demo-site.sh` gebruikt `mariadb`/`mariadb-dump` als die er zijn, en logt de databasenaam niet meer.

## [1.15.1] - 2026-10-20

### Opgelost
- `publish`/`demo-site`: alle inloggegevens (ook die van `.db_credentials`) worden vóór de eerste uitvoerregel gelezen,
  zodat het masker ze vanaf het begin kent; `localhost` en loopbackadressen worden niet meer gemaskeerd.
- `demo-install.php` zegt bij een fout welk deel niet klopt (zip niet gevonden, modulenaam, geen winkelmap).
- `publish demo`: de installatie vond de zip niet (relatief pad, terwijl het installatiescript in de winkelmap draait);
  `demo-site.sh deploy` maakt het pad nu absoluut.
- Demowinkel: het legen van `var/cache` faalde ("Directory not empty") als een bezoeker tegelijk de cache vulde, en
  brak dan een herstel halverwege af. De map wordt nu eerst in één stap opzij gezet en daarna verwijderd; kan dat niet
  (een koppelpunt, zoals het Docker-volume van de lokale demo: "Device or resource busy"), dan wordt hij ter plekke
  geleegd.
- `publish demo`: de foutmelding zei altijd dat de server de vorige snapshot had teruggezet, ook als dat niet zo was;
  nu verwijst hij naar de serveruitvoer, waarin `demo-site.sh` dat zelf meldt.
- Demowinkel: inloggen in de backoffice gaf een fout (Doctrine `NonUniqueResultException`): `demo-settings.php` maakte
  bij een tweede run een tweede medewerker met `demo@demo.com` (`Employee::employeeExists()` geeft in PS 9 een bool, geen
  id). Nu op id opgezocht; dubbele medewerkers worden verwijderd (ook na het terugzetten van een oude snapshot).

### Toegevoegd
- Demowinkel: de inlog staat altijd ingevuld, ook bij het rechtstreeks openen van de admin-URL (blok bovenaan
  `<admin>/.htaccess`, Apache). Het merk uit `branding/` van de werkruimte (`publish demo`, `demo-site setup|config`
  sturen `logo.svg` en `brand.json > logo_png` mee): winkellogo, logo in de backoffice-kop en op het inlogscherm, en
  de introductiepagina in de merkkleuren met het logo.

## [1.15.0] - 2026-10-20

### Toegevoegd
- `ps-module docs logo <bestand>`: het gekozen logo (MKT-07) wordt het logo van de module: `docs/content/logo.svg`
  (of `.png`; de doos-cover gebruikt het) en `<module>/logo.png`, 512 x 512 met een transparante achtergrond, gerenderd
  via Docker of Chrome. Bedoeld voor ná de keuze van de gebruiker en vóór `docs build`.

## [1.14.0] - 2026-10-20

### Toegevoegd
- `ps-module docs cover` (ook in `docs build`): de productdoos van het merk in perspectief met het logo en de naam van
  de module (MKT-08): `docs/marketing/cover.png` (transparant) + `cover-1000.png`. De doos komt uit de werkruimte
  (`branding/box/box.json`: sjablonen, naambalken, logovlak, gemeten hoekpunten); logo en naam worden met een CSS
  `matrix3d` op de echte perspectieffoto gezet, zodat licht en schaduw van de doos blijven. Opties per module in
  `docs.json > cover`: `name`, `logo`, `logo_area`, `bar` (`fit`|`full`), `stripes` (`under`|`none`|`over`), `enabled`.
- `docs init` neemt het hoofdframe van de werkruimte over (`branding/frame/`: merkkleuren en fonts), met de
  gebruikte fonts en afbeeldingen in `docs/frame/assets/`.
- De frames-renderer kan transparante PNG's maken (Docker: `omitBackground`, Chrome: transparante achtergrond).

## [1.13.1] - 2026-10-20

### Opgelost
- `ps-module docs` zag de map `docs/content/logo-suggestions/` aan voor een taal die niet in `i18n.json` staat
  (waarschuwing bij elke module met logo-suggesties).

## [1.13.0] - 2026-10-20

### Toegevoegd
- `ps-module publish`: de release-checklist per versie (REL-08). `status [--check]` toont welke stappen open staan;
  `docs` bouwt de docs-site (`dist/docs-site/<module>/`: `index.php` met taalkeuze + de PDF-handleiding van elke taal) en
  zet die via SFTP op de server (`DOCS_SITE_*`), met een controle van de live pagina; `demo` installeert of upgradet de
  gecontroleerde zip in de demowinkel via SSH (`DEMO_SITE_*`: `bin/console prestashop:module install|upgrade`,
  `cache:clear`, terug naar de vorige versie bij een fout); `done addons` vinkt de handmatige Addons-upload af; `site`
  bouwt alleen de map. `docs` en `demo` publiceren alleen een versie met tag (of in CI, of met `--force`).
- `ps-module demo-site`: de demowinkel (één PrestaShop met alle modules, ook buiten een module-repo):
  `setup` (gereedschap uploaden, `demo-site.conf`, demomodus, eerste snapshot, nachtelijke cron), `status`, `snapshot`,
  `restore`, `test`, `nightly`, `demo-mode on|off`, `push <snapshot>` (een lokaal gemaakte snapshot wordt die van de
  server) en `vps-snapshot`. Op de server: `resources/publish/demo-site.sh` (snapshots van bestanden + database,
  elke nacht terug + rooktest, deploy = schone winkel → install/upgrade → test → nieuwe snapshot, terug bij een fout;
  de server houdt zijn eigen `parameters.php`, domein en `.htaccess` volgen de URL), `demo-install.php` en
  `demo-settings.php` (e-mail uit, demo-medewerker, introductiepagina met links naar winkel en backoffice met de
  inlog ingevuld en de modules met hun handleiding).
- `ps-module publish vps-snapshot`: TransIP-snapshot van de hele VPS via de REST-API v6 (`TRANSIP_*`), automatisch na
  `publish docs`/`demo`/`demo-site push` (behalve met `--no-snapshot`). De sleutel staat nooit op de VPS.
- `--env=<bestand>`: instellingen van een ander doel (de lokale Docker-demo). `DEMO_SITE_*`, `DOCS_SITE_*` en
  `TRANSIP_*` komen dan alleen uit dat bestand.
- Logo's (MKT-07): `docs/content/logo-suggestions/*.svg` (meerdere suggesties) komen als PNG op het marketingblad;
  `docs check` waarschuwt bij minder dan drie suggesties of zonder `docs/content/logo-prompt.md`. Het oude losse
  `logo-suggestion.svg` werkt nog.
- `resources/languages.json`: `native`, de naam van elke taal in die taal (voor taalkeuzes).
- Nieuwe dependency `phpseclib/phpseclib` ^3.0 (SFTP/SSH in pure PHP, met wachtwoord of key).

### Gewijzigd
- `ps-module link` zoekt de map `libraries/` zelf (ook vanuit `modules/<repo>/<module>`: `../../../libraries/*`);
  `unlink` en `verify` herkennen elk aantal `../`. Het werkruimte-overzicht (`context`) leest de module-repo's in
  `modules/` en, voor de oude indeling, direct in de werkruimte.
- `ps-module build` zet alleen de Engelse handleiding in de zip (`docs/readme_en.pdf`; ander keuze via
  `docs/docs.json > zip_manuals`). Met alle talen werd de zip te groot voor uploads (33 talen: 45 MB); de handleidingen
  van alle talen staan op de docs-site (`ps-module publish docs`).

## [1.12.1] - 2026-10-20

### Opgelost
- `ps-module validator-api`: validator.prestashop.com neemt maximaal 30 MB aan (daarboven HTTP 413). Een zip met veel talen
  kwam daarboven door de handleiding-PDF's (33 talen: 45 MB). De validator krijgt nu een tijdelijke kopie zonder
  `docs/*.pdf` (geen code); de release-zip zelf houdt de PDF's. Is ook die kopie te groot, dan stopt het commando met een
  duidelijke melding in plaats van de HTML van de 413.

## [1.12.0] - 2026-10-19

### Toegevoegd
- `docs/docs.json > shop.setup`: een PHP-script in `docs/` dat `ps-module docs build` in de testwinkel draait nadat de
  module is geïnstalleerd en vóór de screenshots (met PrestaShop en de Symfony-kernel geladen, en `$languages`). Zo
  tonen de screenshots demodata die de module nodig heeft (bijv. een changelog bij een demoproduct): `docs build` zet de
  module voor de screenshots opnieuw neer, dus data die je vooraf in de winkel zet, verdwijnt. Een gewijzigd script
  maakt de screenshots verouderd; een fout in het script stopt de build. Nieuw commando `setup <bestand>` in
  `resources/docs/shop-probe.php`.

### Opgelost
- Screenshots in het Sloveens en Vietnamees: de testwinkel kreeg de code uit `i18n.json` (`sl`, `vi`) in plaats van
  PrestaShops eigen code (`si`, `vn`). De taal werd dan niet geïnstalleerd en de screenshots kwamen uit de brontaal.
  Installeren, de taal van de medewerker, `id_lang` en de taal in de URL gebruiken nu `ps_iso` uit `languages.json`.
- Een taal installeren in een testwinkel met 30+ talen liep vast op de geheugenlimiet van 512M (PrestaShop laadt de
  catalogi van alle talen). `resources/docs/shop-probe.php` draait nu met 2048M.

## [1.11.0] - 2026-10-19

### Toegevoegd
- Uitzondering voor JavaScript van derden (TST-27): scripts in `views/js/vendor/<bibliotheek>/` hoeven geen tests en
  tellen niet mee voor `ps-module assets` en de DoD-stap `assets`. `ps-module conventions` eist per bibliotheek een
  eigen map met het licentiebestand (`LICENSE`, `LICENCE` of `COPYING`). De `_dev/`-template van de skill (build.mjs,
  vitest.config.mjs, eslint.config.mjs) slaat de map over; werk `_dev/` van bestaande modules daarmee bij.
  JavaScript in een andere `lib/`-, `libs/`-, `vendor/`- of `vendors/`-map is een fout (de validator slaat daar de
  licentiecheck over, dus eigen code hoort er niet).

### Gewijzigd
- `ps-module validate` volgt de online validator voor JavaScript (getest met twee testzips op validator.prestashop.com):
  - geen licentieheader en geen structuurcheck in mappen `lib`, `libs`, `vendor` en `vendors` (ook `views/js/vendor/`,
    dat eerder helemaal werd overgeslagen);
  - `eval(` in JavaScript is een fout, ook in libraries van derden en comments;
  - een library die PrestaShop meelevert is een fout (was waarschuwing), alleen op exacte bestandsnaam met `included`;
  - JavaScript zonder licentieheader en JavaScript buiten `views/js/` zijn fouten (waren waarschuwingen).

## [1.10.0] - 2026-10-19

### Toegevoegd
- Testcontrole in `ps-module conventions` (`src/test-check.php`, conventies TST-04..07): elke klasse, trait en enum in
  `src/`, `controllers/` en `classes/` heeft een eigen gespiegeld testbestand, elke publieke/protected methode wordt
  erin aangeroepen, elke exception die de klasse gooit wordt verwacht (`expectException`), en elke command/query wordt in
  een integratietest gedispatcht. Alleen voor modules.
- `ps-module coverage` (TST-08): de unit-tests voeren elke regel van `src/Domain`, `src/Application` en
  `src/Presenter` uit (PCOV of Xdebug, Clover). Draait ook in `ps-module check`.
- JavaScript/TypeScript-tests (TST-20..26): `ps-module assets` draait lint, typecheck, Vitest met 100 % dekking per
  bestand en de build; `assets check` faalt bij gewijzigde bronnen, tests of `views/js`, en bij JS zonder `_dev/`-tests.
  De DoD-stap `assets` geldt voor elke module met eigen JS. Node 22.13+.

### Gewijzigd
- `ps-module phpstan` analyseert standaard ook `tests/Unit` en `tests/Integration`.

## [1.9.0] - 2026-10-18

### Toegevoegd
- Architectuurcontrole DDD + CQRS in `ps-module conventions` (`src/architecture-check.php`, conventies
  ARCH-01..15): de lagen in `src/` (Domain, Application, Infrastructure, presentatie), wie wat mag gebruiken
  (geen PrestaShop in Domain/Application, geen `\Db`/`\Configuration`/repositories in hooks en controllers),
  commands/queries/results final en immutable, handlers met één `handle()`, query-handlers schrijven niet, elke
  handler geregistreerd in `config/*.yml` en elke tag geldig, de bus aanwezig, en een unit-test per handler.
  Alleen voor modules (niet voor de libraries).
- `ps-module assets build|check|status`: TypeScript/npm-build in `<module>/_dev/` (esbuild), met een
  versheidscontrole (hash van bronnen en uitvoer) die ook zonder Node werkt; DoD-stap `assets` als de module
  `_dev/package.json` heeft; `verify` draait eerst `assets check`.

### Gewijzigd
- PHPStan draait per PrestaShop-versie met een eigen resultaatcache (`.cache/phpstan/<versie>`): voorheen hergebruikte
  de tweede versie de resultaten van de eerste voor ongewijzigde bestanden.
- Release-zip laat ook TypeScript- en build-configuratie weg (`*.ts`, `*.map`, `tsconfig*.json`, `build.mjs`,
  eslint/prettier-config, lockfiles van yarn/pnpm); `validate` en `index` slaan `_dev/` over.

## [1.8.0] - 2026-10-18

### Gewijzigd
- Framesjabloon per module: `docs/frame/frame.html` + `frame.css` (plus eigen afbeeldingen en fonts). `docs
  init` maakt het één keer aan met een beginstijl; daarna wordt het met de hand aangepast en schrijft geen
  tool er nog in. Elke frame-render gebruikt het. De kleuren staan nu in `frame.css` (`:root`), niet meer
  in `docs.json > frame`; `docs init` verhuist ze (en een `docs/content/frame.html`/`.css` uit 1.7).
- `docs.json > frame` houdt alleen instellingen: `width`, `height`, `caption`, `address`, `logo`,
  `counter`, `manual`, `enabled`, `engines`.

### Toegevoegd
- `ps-module docs frames --preview`: voorbeeldpagina's die de echte `frame.css` laden (bewerken, verversen).
- Het docs-stempel (definition of done) hoort ook bij `docs/frame/`: een aangepast sjabloon vraagt een
  nieuwe `docs build`.

## [1.7.0] - 2026-10-18

### Toegevoegd
- Screenshots in een frame: `ps-module docs frames` zet elke screenshot in het frame van de module, met het
  bijschrift in de taal op het frame (`docs/framed/<iso>/<id>.png`). Sjabloon `resources/docs/frame/`,
  stijl per module in `docs/docs.json > frame` (beginstijl uit `styles.json` via `docs init`), eigen CSS of
  sjabloon in `docs/content/frame.css` / `frame.html`, bijschriften in `docs/content/<iso>/screenshots.json`.
- `docs build` maakt de frames na de screenshots; handleidingen, marketingbladen (sectie
  "Product images") en `docs/index.html` gebruiken ze. `docs status` en de validatie controleren stijl,
  contrast, bijschriften en vertalingen; `docs mark-translated <iso> screenshots`.

## [1.6.0] - 2026-10-17

### Toegevoegd
- `ps-module git`: `status [--remote]`, `start <naam> [--fix]` (branch vanaf de bijgewerkte default
  branch, neemt wijzigingen mee), `pr` (push + pull request via `gh`, of merge request op GitLab via
  push-opties), `finish` (terug naar de default branch, pullen, branch alleen verwijderen als hij echt
  gemerged is, ook na squash), `later`.
- `gitflow_state()` / `gitflow_advice()` / `gitflow_signature()` voor de hooks van het project: welke vraag
  (branch, commit, push + PR, merge, opruimen) aan de beurt is, één keer per stand van de repo.

## [1.5.1] - 2026-10-17

### Opgelost
- Handleidingen en marketingbladen gebruiken per taal de vertaalde modulenaam (uit `i18n/<iso>.json`).
- `ps-module status` meldt als de online validator niet geconfigureerd is (geen API-sleutel gevonden),
  in plaats van stil "Complete" te geven.
- `ps-module context`: YAML-comments in `routes.yml` komen niet meer in het overzicht.

## [1.5.0] - 2026-10-17

### Toegevoegd
- `ps-module context`: `<repo>/CONTEXT.md` met Notes (door Claude) en een uit de code gegenereerd
  overzicht (identiteit, hooks met implementatie, configuratie, tabs, codekaart, routes, services,
  bestanden, database, vertalingen, docs). Weigert als de code veranderde maar de Notes niet.
  `--generate` en `--status`; `ps-module status` toont de contextstatus.
- `context_workspace()`: overzicht van alle modules en packages in een werkmap.

## [1.4.1] - 2026-10-17

### Opgelost
- Multistore-ronde: configuratievelden met een getal (NumberType/MoneyType renderen `type="text"`)
  krijgen numerieke testwaarden; veldfouten van het UI-kit-formulierthema worden gemeld.
- Testwinkels: Windows-junctions (`ps-module link`) worden ook gekopieerd als `is_dir()` ze niet herkent.
- `ps-module link`/`unlink` op Windows: geeft het `composer update`-commando om zelf te draaien, omdat
  Composer module-dev-tools niet kan vervangen terwijl `ps-module` draait.

## [1.4.0] - 2026-10-17

### Toegevoegd
- `ps-module translations`: teksten extraheren (PHP, Smarty, Twig), catalogus per taal in
  `<repo>/i18n/<iso>.json`, XLF voor PS 8 en 9, mails per taal, glossary met 33 talen, DeepL optioneel.
  `translations check` hoort bij `composer checks`.
- `ps-module docs`: handleidingen (HTML + PDF), Addons-marketingbladen en screenshots per taal in
  `<repo>/docs/`; definition-of-done-stap `docs` (verloopt bij code- en contentwijzigingen).
- Multistore-ronde in `ps-module shops run` (`testing.json: "multistore": true`) en
  `ps-module shops multistore <versie>`; probe met `module_shops`, `hook_shops`, `configuration_scopes`.
- `ps-module index`: `index.php` in elke map zonder, zonder `vendor/` of symlinks te volgen.
- `resources/languages.json` (33 talen) en `resources/addons/` (categorieën, voordelen, multistore).
- `ps-module validate`: `ps_versions_compliancy` max mag geen `_PS_VERSION_` zijn (MOD-02), de constructor
  moet `multistoreCompatibility = MULTISTORE_COMPATIBILITY_YES` zetten (MS-01), overrides geven een
  waarschuwing voor `own-clients`.
- `ps-module build`: handleiding-PDF's als `docs/readme_<iso>.pdf` in de zip; gescopete imports worden
  opnieuw gesorteerd (online validator: `ordered_imports`).

### Gewijzigd
- `ps-module verify`: check, validate, docs, build, validate-zip, shops, validator-api.
- De testwinkels kopiëren Windows-junctions (`ps-module link`) correct.
- Twig-licentieheaders in de stijl van header-stamp (`{# # …`) worden geaccepteerd.

## [1.3.0] - 2026-10-17

### Toegevoegd
- `ps-module link` / `unlink`: tijdelijk de lokale `../../libraries/*` gebruiken in plaats van Packagist.
- `ps-module verify` weigert zolang libraries gekoppeld zijn.

### Gewijzigd
- De testwinkels volgen gekoppelde (symlink/junction) mappen bij het kopiëren van de module.

## [1.2.0] - 2026-10-17

### Toegevoegd
- `ps-module validate`: het bestandscommentaar van elk PHP-bestand moet een `/**`-docblock zijn
  (de online validator keurde `/*` 246 keer af in een echte module).

### Gewijzigd
- `index.php`-bestanden krijgen ook de licentiecontrole, net als bij de online validator.

## [1.1.0] - 2026-10-17

### Toegevoegd
- Back-office rooktest in `ps-module shops run` (login, Module Manager, configuratiepagina, menu-links, productpagina).
- `ps-module shops deploy`; release-zip wordt in de testwinkels geïnstalleerd; overrides in de opruimcontrole.
- Validator: leest het echte rapportformaat van validator.prestashop.com, eist `.htaccess`, Addons-regel voor overrides.
- Build zonder `composer.lock` installeert zonder `require-dev`.
- CI- en release-workflows (Packagist-update bij elke release).

### Gewijzigd
- Cache van de testwinkel wordt na elke module-actie geleegd (PS 8.1-container).
- Jaarbereik in de licentieheader is een waarschuwing (de online validator meldt het niet).
- Docblocks op alle functies (DOC-01).

## [1.0.0] - 2026-10-17

### Toegevoegd
- Eerste versie.
