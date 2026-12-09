# Kaleta

Open-source CMS pro **firemní weby** (stránky, novinky, builder, kolekce, formuláře, CRM) s napojením na jazykové
modely. Čisté PHP 8.3+ bez frameworku a Composeru (autoloader v `system/bootstrap.php`), MySQL/MariaDB přes PDO, serverové
HTML + trocha vanilla JS. Mapa kódu a „jak přidat …“: `docs/ARCHITECTURE.md`;
funkce: `docs/FEATURES.md`; testy: `tools/tests/README.md`.
Návrh a rozhodnutí: `../kaleta-interni/NAVRH.md`; co bude: `docs/ROADMAP.md`.

Jen závazná pravidla, strop **16 KB** (unit 3870); popisy do FEATURES/ARCHITECTURE.

**Veřejně (README, texty, commity) se na projekt, ze kterého jádro vzniklo, neodkazuje.**

## Zásady

- **Jednoduchost nad abstrakcí.** Kód přečte i laik. Žádné DI kontejnery, ORM, buildu ani npm. Závislost = silný důvod. Dělená i přesunutá třída bez přeposílačů.
- **Firemní web, ne magazín.** Žádné komentáře čtenářů, rubriky, předplatné, reklama ani push; žádný schvalovací ani
  korektorský krok (týmové komentáře ano; odpovědná osoba = jen odpovědnost). Newsletter = jedna šablona design
  systému. Produkt je jen „Kaleta“ (žádná podznačka).
- **Standardy webu 2026/2027:** CSS vrstvy, `clamp()`, container queries, `color-mix()`/OKLCH, `:has()`, Popover API, `<dialog>`,
  `<details>`, View Transitions. Raději bez JavaScriptu. Žádné polyfilly, CDN ani cizí písma.
- **Co se nevypisuje, nemá styl ani skript** (selektor ani `[data-…]`, co nikde nevzniká – unit test).
- **Anglicky:** identifikátory, komentáře, commity, dokumentace a zdrojové texty rozhraní. **Česky zůstává datový model** –
  starší tabulky a sloupce (`idc` = novinka, `tema`/`idt` = kategorie, `ido` = médium, `idu` = uživatel), klíče staveb (JSON)
  a design systému, CSS třídy a `data-` atributy administrace; na hranici MCP je překládá `Mcp\Translator` a `Mcp\Vocabulary`.
  **Tabulky ani sloupce se nikdy nepřejmenovávají**; nové tabulky, sloupce a nastavení jsou anglicky.
- **Parametry adresy (query) vždy anglicky** (`preview_key`, `build`, `page`…) v odkazech, GET formulářích, `Request::get*()`,
  JS i testech; POST zůstává. Dřívější české názvy jsou aliasy v `Request::LEGACY_QUERY` – záznam se nemaže (unit test).
- **Tabulky v kódu přes `{novinky}`** (nebo `{news}`, `Core\Names`); nová tabulka = záznam v `system/sql/names.php` (unit test).
  Některé tabulky smí jmenovat jen vyjmenované třídy (unit 2800, 3550).
- **Změna databáze = dva zápisy:** úplné `system/sql/schema.sql` + migrace `system/sql/migrace/NNNN-popis.sql` + zvýšit
  `KALETA_DB_VERSION` v `system/bootstrap.php` (od 4.0 nad `Migration::BASELINE`), pak `php tools/schema-doc.php`. Datová migrace je `.php`
  (vrací funkci `(Db, Settings)`, doběhne v jednom běhu) a má nejvyšší číslo svého vydání – starý kód aktualizace zná jen `.sql`. Běží se starými
  třídami (unit 5492): z `Db` a `Settings` jen metody 3.0.0, novější člen jen za `method_exists`/`defined` či
  `KALETA_MIGRATION_AS_OLD_CODE`. Přenositelně pro MySQL i MariaDB, bez odkazu na cílovou tabulku v ON DUPLICATE KEY UPDATE;
  každá projde `php tools/check-migrations.php` a `tools/test-migrations.sh` (z v3.61.0; čistá instalace je nespouští).
  4.0.x schéma jen rozšiřuje (po nezdaru na něm běží starý kód).
- **Nastavení:** klíč v `Settings::DEFAULTS` + řádek v `Settings::DECLARATIONS` (záložka, typ, příznaky) + `$field(...)`
  ve `views/admin/settings/<záložka>.php`. Výchozí texty webu v `Settings::TRANSLATED_DEFAULTS`.
- **Vrstvy kódu:** Core neodkazuje na Admin/Front/Builder/Fleet/Mcp, Mcp ne na `Admin\Modules`; pravidlo dat patří do Core
  (unit 3100, zmrazené výjimky jen ubývají).
- **Rozšíření** (`Core\Extensions::CATALOG`, `Module::EXTENSION`, `Element::EXTENSION`) jsou vestavěná; vypnuté = modul, prvek,
  sekce knihovny i trasy zmizí (404). Nové zapnuté předem chce migraci (weby s uloženým výběrem).
  **Doplňky** jiných vývojářů jen v `extensions/<slug>/` přes `Kaleta\Extension\Api` (`docs/EXTENSIONS.md`);
  kód se nikdy nenahrává z administrace ani nestahuje z internetu.
- **Role:** správce (2), editor (1 – veškerý obsah, vydává), autor novinek (0 – jen své, nevydává); `Auth::canPublish()`,
  `managedAuthors()`, `articleScope()`; práva k sekcím `ka_uzivatele_prava` (`Users::defaultModules()`); vlastní role (`ka_role`)
  přepisují práva a úroveň členů. Sekce s `Module::GRANTED_EXPLICITLY` se přidělují výslovně.
- **Administrace:** CSP `script-src 'self'` – žádné inline skripty ani `on*=`, chování do `image/admin.js` přes `data-`; nikdy
  `window.confirm()` (atribut `data-potvrdit="text"`); prázdný výpis přes `views/admin/empty.php`; jediný vzhled `image/admin.css`,
  kontrola ve světlém i tmavém režimu a v šířce telefonu; písmo Google Sans (SIL OFL, od 4.0.8, dřív Bricolage Grotesque)
  z `image/pisma/`, i nadpisy; logo není písmo (`views/admin/logo.php`, `image/kaleta-*`).
- **Značka:** „kaleta.“ se signální tečkou, ikona „k.“; Ink `#121212`, Paper `#F6F4EE`, Signal `#FF4F2E` (jen tečka a akcenty,
  nikdy malý text). Logo jen z `views/admin/logo.php` / `image/kaleta-*`, nikdy písmem ani na webech uživatelů.

## Texty a slovníky

- Texty přes `t('English')` (`Core\Language`): web `system/jazyky/<kód>.php`, administrace `admin-<kód>.php`, instalátor
  `install-<kód>.php`, skripty administrace `image/jazyky/admin-<kód>.js` (`T()`, `php tools/js-dictionaries.php --check|--fill`, unit 3680).
  Doplňuj `tools/add-translations.py <soubor>` (stdin `English|překlad`); `admin-de-du.*` ručně.
  Hodnoty formulářů nepřekládej.
- **Slovníky se slučují `merge=union`** (`.gitattributes`): jedna položka = jeden řádek a **každá končí čárkou, i poslední** před
  `];`/`};`. Duplicitní klíč či chybějící čárku hlídá unit 3860 – pusť ho po sloučení větví.
- Bez češtiny v rozhraní: `tools/find-czech.php` (`--js`), `tools/test-english.sh` (CI). Stránky startovacích webů projdou
  kontrolou před publikováním (unit test).

## Web

- **Themeless:** rámec `system/views/front/base.php` + `image/sablona.css` (pohledy nejdou přepsat, vlastní PHP layouty ne).
  Barvy, písma a rozměry z tokenů (`--ka-barva-*`, `--ka-krok-*`, `--ka-mezera-*`,
  `--ka-sirka`) s výchozí hodnotou. **Vrstvy** `@layer tokeny, spolecne, sablona, stavitel, tridy, prvky;` (`DesignSystem::LAYERS`) –
  nic nevrstveného, žádné `!important`. Tmavý režim `:root[data-tmavy]` v `@media (prefers-color-scheme: dark)`. Společné prvky
  v `image/web.css`/`web.js` v `:where()` s nulovou vahou.
- **Jazykové verze:** každý dotaz webu vypisující obsah filtruje `Language::siteColumn()`; `App::url()` přidává `/en/` jen adresám bez přípony.
- **Cache stránek** (`Core\PageCache`) jen pro nepřihlášené; `Auth::user()` nesmí na webu založit session anonymnímu návštěvníkovi. Nová sekce
  administrace nebo zapisovací nástroj MCP = zařazení do `Admin\Kernel::SITE_CHANGING_MODULES`/`SITE_NEUTRAL_*` resp.
  `Catalog::SITE_NEUTRAL` (unit test); v pochybnostech maže.
- **Adresa webu je nastavení `site_url`,** nikdy hlavička Host (`$app->request->origin()`). Trasy za cache = řádky `Front\Kernel::ROUTES` (unit 4531).
- **Výpisy novinek nenačítají dlouhé texty** (`Front\NewsRepository::LIST_COLUMNS`). Kdo ukládá novinku mimo admin a MCP, volá
  `Search::index()`. Oznámení o vydání jen přes `Core\Notifications::process()`; změna adresy zapíše přesměrování (`RedirectStore::add`).
- **Hledání** v seznamech admin i MCP přes `Db::likeWords`, stránky/položky/novinky `SearchIndex::pageWords`/`itemWords`/
  `Search::newsWords` (žádný ruční LIKE); paleta a MCP `search` jen `Core\RecordSearch` s podmínkou seznamu; web
  i `search_site` jen `Core\SiteSearch`, jen z indexu (čekající řádky `SiteSearch::waiting()`, dávka importu
  končí `SearchIndex::afterBatch`). **`hledani` stránek a položek** (`Core\SearchIndex`) odvozené: `Db::update` obsahu
  ho vynuluje, raw SQL měnící obsah píše `hledani = NULL`, zápis přes `Db::unjournaled` (unit 4930).
- **Statistika** bez cookies a identifikátorů, součty po dnech (`POST /hit`); **rychlost** bez kritického CSS a build kroku.
- Kořenový `.htaccess` drží pravidla v bloku `# BEGIN Kaleta` … `# END Kaleta sha256:` – úprava bloku = nový otisk (unit test).

## Builder

- **Jediný validátor `Build::sanitize()`** (editor, MCP, import – nikdy neukládej stavbu bez něj) a **jediný vykreslovač `Build::render()`**;
  na webu se vadný prvek vynechá, nikdy výjimka. Jeden prvek = jedna značka. Třídy `ka-…` jsou vyhrazené Kaletě (`Build::CLASS_PATTERN`);
  `Html::safe` pouští jen povolené prvky, neznámý rozbalí.
- **Prvek** = třída v `Builder\Elements\` zapsaná v `Build::ELEMENTS`, základní CSS do vrstvy `stavitel` přes `:where()`; nový prvek,
  pole, vlastnost stylu nebo token = záznam v `Mcp\Vocabulary` (unit test převádí knihovnu tam a zpět).
- **Tokeny design systému počítá jen PHP** (`DesignSystem`, akce `nahled`), nikdy JS. Vlastní CSS tříd přes
  `Style::customCss()` (bez `url()`, bloků, `@`).
- **Publikování** přes `Builder\Publisher` (verze v `ka_stavba_revize`, text bez rozložení `Build::asText`). Koncept vzhledu (`Core\Look`):
  změny design systému, existujících tříd a menu jdou do `look_draft`, publikuje `Look::publish`.
- **Formuláře:** pole a příjemce vždy z PUBLIKOVANÉ stavby, nikdy z požadavku; výsledek jen jako kód v adrese, text hlášení nikdy
  z adresy; `Core\Antispam` bez cookies. Souhlas s novinkami = vlastnost `souhlas_novinky` (`Form::newsConsentText`), odběr
  jen přes `Subscription::request` (double opt-in, doklad z publikované stavby). Formulář žádosti o místo bez sekce Žádosti
  nejde změnit, skrýt, zastínit ani smazat (`Publisher::guard`, `guardRemoval`).
- **Kolekce a komponenty:** `{{pole}}` jen přes `Collections::fill()` (escapuje podle typu cílového pole); ochrana proti zanoření.

## Obsah, služby, bezpečnost

- **Pošta vždy přes `Core\Mail::send()`** (fronta `ka_posta`; osoba v předmětu jen do e-mailu, ne do logu); newslettery jen SMTP
  a z cronu; komu jen `Core\Audience::where` (nikdy vlastní `stav = 1`; neznámá hodnota se odmítne,
  nikdy nerozšíří), start s potvrzeným počtem `send(…, $expected)`. Nikdy skutečný e-mail z testu.
- **Kratší doba uchování** jen přes potvrzení v Nastavení (`action=retention`).
- **Nahrávání:** obrázky `Core\Images`, přílohy `Core\Files` (povolené přípony), SVG přes `Svg::sanitize`.
- **Čas:** databáze drží čas webu; nový kód přes `Core\Clock` (`now()`, `toDb()`, `fromDb()`, `at('-1 hour')`, nikdy `NOW() - INTERVAL`).
- **Tajné hodnoty** (příznak `secret`, typ `tajne`, TOTP semínka) zapečetěné klíčem z `config.php` – čti a zapisuj přes
  Settings / `Vault`. Nikdy nečti `tools/klice/*.key` ani nevypisuj `config.php`.
- **Přihlášení:** pravidla jen v `Core\SignInPolicy`; každá citlivá změna přes `Auth::freshProof(…)`, „současné heslo“ jen přes
  `Auth::confirmPassword`; každá změna druhého faktoru volá `Auth::newEpoch`; záložní kódy jen `Core\BackupCodes`.
  POST správcovského modulu hlídá `Admin\FreshProof`; výjimky jen v `FreshProof::EXEMPT`.
- Obnova zálohy nevrátí, co drží `Core\RestoreLedger` (nikdy v záloze); soukromé soubory jen `Core\SealedFiles`.
- **Akce administrace jen v kanonickém tvaru** (`Module::methodFor`); brána vydávání `Module::LIVE_ACTIONS` porovnává metodu, ne text.
- **Webhooky** jen `Core\Webhook` (fronta, HMAC); adresy a klíče nikdy přes MCP. Testy jen na falešné servery (`*_test_url`,
  `http://127.0.0.1:<port>`, jen přes databázi).
- **AI asistent:** odpověď modelu je nedůvěryhodný vstup; překlad bere od modelu jen text, výsledek je vždy koncept; adresa API
  jen z `KALETA_AI_URL`.
- **Náhledy konceptů** jen podepsané (`Core\Preview`, jeden cíl, s platností).
- **Import z WordPressu a webu — co se nesmí rozvolnit** (unit testy): XML s DOCTYPE/entitou se odmítá, `LIBXML_NONET`; obsah jen
  přes povolovací seznam značek; `ImageDownloader` jen z domény starého webu, jen veřejné IP, připnuté spojení, limity, nikdy SVG.
  Export jen nastavení s příznakem `export` (nikdy účty, hesla, klíče); import Kalety jen do prázdného webu a každý řádek přes sanitizéry.
- **Poptávky:** `EnquiryVisibility::visible` je podmínka každého čtení řádků poptávek (unit test). Žádosti o místo nejsou poptávky;
  životopisy MCP nikdy nedostane.
- **CRM a reporty:** souhrny jsou počty, nikdy hodiny ani částky; ceny jen v `ka_prices`.
- **Flotila:** konzole nikdy nesahá do webů, odkazy jsou obyčejné odkazy; heartbeat nese počty, data, výčty a krátké systémové texty,
  nikdy osobní údaje; konzole ohraničí každý nový klíč. Stránka opravy (`action=fix`) jen čte.
- **Žádné mazání při GET** – úklid patří do Scheduleru.

## MCP

- MCP (`/mcp`) je hlavní cesta stavby webů – **co jde v administraci, musí jít i tady** (`unit_admin_parity()` v testech:
  čtení, nástroj, nebo „admin: důvod“). Žádné PHP šablony ani kód přes MCP; žádný nástroj nesmí zapisovat mimo obsah,
  spouštět kód ani dotaz.
- **Rozhraní je anglické** (`Mcp\Translator`, `Mcp\Vocabulary`); české názvy jsou skryté aliasy. Řádek v `Translator::TOOLS`
  jen pro český alias nebo mapu parametrů (3.60); hlášení do `MESSAGES`/`MESSAGE_PATTERNS`. Nový nástroj do sady z `Catalog`
  (nikdy `ESSENTIALS`), sady se vejdou do `Catalog::BUDGETS` (unit 2550). Kontrakt `php tools/contracts.php` jen přibývá – spojení se nerozbijí.
- Text zvenku (návštěvníci, uchazeči, weby) jde do výsledku s `Mcp\Untrusted::mark`; adresy stahuje jen plné spojení (`Catalog::mayFetch`).
  Každý nový nástroj MCP deklaruje v `Untrusted::TOOLS` (nebo `NONE`), zda vrací text zvenku (unit 3960).
- Nástroj, co posílá e-mail mimo tým nebo trvale maže, patří do `Mcp\Confirmation::TOOLS` (`send_newsletter` posílá
  s počtem z `Confirmation::confirmed`, nikdy nepřepočítává). Nová stránka je skrytá, novinka koncept; vydat jen na výslovný
  pokyn a s právem. Spojení jen na koncepty píše koncepty.
- `update_settings` jen klíče s příznakem `mcp` (`claudeMaySet`), hodnoty přes `SettingsRules::verifyValue`.

## Testy a vydání

- Po změně: `tools/test.sh` (smaže `kaleta_test`), `tools/test-english.sh`, `tools/test-migrations.sh`,
  `tools/test-browser.sh`, `php tools/contracts.php`; jen unit: `php tools/unit-tests.php [číslo|část názvu]`. Část sady
  `ONLY=`/`START=` není brána.
- **Příručka:** `docs/guide.md` a `docs/prirucka.md` mají stejné kapitoly, text má každý modul i záložka (unit 4650).
- Nové téma = nový soubor `tools/tests/unit|smoke/NNNN-tema` s dalším volným číslem, nikdy připisovat do cizího.
- **Žádné nové kontroly zdrojového textu** (`[source-pin]`, strop v unit 2610) – testuj chování. `catch (\PDOException $e)` volá
  `Db::rethrowUnlessMissing($e)` nebo řekne proč (unit 2600). Testovací přepínače jen `Core\TestSeams`; unit testy
  `Clock::freeze()`; smoke používá `background_jobs` a nikdy nezapisuje `notification_check`; zámky MySQL přes `$db->lockName()`;
  rozpočty dotazů `X-Kaleta-Queries` (smoke 2610).
- **Kouřový test:** jeden falešný SMTP celé sady (PORT+21, sada PORT…PORT+46), `mail()` v sadě selže; sekce, která ho
  zkouší, ho nastaví a vrátí `$MAIL_SINK_VALUES`. Nikdy holé `wait`, jen `wait "$PID"`/`await_pids` (unit 3830).
- Žádné tokeny ani klíče tvaru tajemství v testech (gitleaks) – skládat za běhu. Nikdy nezastavovat MySQL.
- Vývoj: `php -S 127.0.0.1:8095 system/dev-router.php`, DB `kaleta_dev`, `config.php` není v gitu.
- **Vydání:** `KALETA_VERSION` v `system/bootstrap.php`, `php tools/release.php` (`docs/RELEASING.md`), záznam
  nahoru do `docs/CHANGELOG.md`. Veřejné klíče `system/aktualizace.pub`, soukromé jen mimo repozitář. Co starý
  aktualizační požadavek volá po kopii, nemizí ani nemění podpis (unit 5522). 4.x jen přes 3.61; **3.x zmrazená**
  (opravy 3.61.N bez migrací).
