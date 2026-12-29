# Kaleta – popis funkcí (česky)

Popis jednotlivých částí Kalety po funkcích, jak ho do vydání 3.42 nesl `CLAUDE.md`; ve 3.43 přesunut beze změny textu,
aby `CLAUDE.md` nesl jen závazná pravidla (strop 16 KB). Poznámky „(3.xx)“ říkají, ve kterém vydání pravidlo vzniklo –
co vydání přineslo, je v [CHANGELOG.md](CHANGELOG.md). Mapa kódu anglicky: [ARCHITECTURE.md](ARCHITECTURE.md). Kde se tento
popis a kód rozcházejí, platí kód a testy; závazná pravidla jsou v [CLAUDE.md](../CLAUDE.md).

## Web (front)

- `Front\Kernel`: `/` = úvodní stránka (nastavení `home_page`, v jazykové verzi její protějšek `preklad_z`), bez ní výpis novinek;
  úvodní stránka na své vlastní adrese přesměruje 301 na `/`. Novinky na `/novinky`, `/novinky/<seo>` (+ `.md`), `/novinky/kategorie/<seo>`,
  `/novinky/stitek/<seo>`. Stránky na `/<seo>` (+ `.md`, jen když jeho text nese vše podstatné, co návštěvník na stránce čte: `Seo::hasPageMarkdown`, rozhodnutí pro každý prvek `Front\PageText::ELEMENTS`) – vyhrazené adresy `Core\Routes::RESERVED_SLUGS`. Za cache stránek jsou veřejné adresy
  řádky tabulky `Front\Kernel::ROUTES` (3.50: metoda, cesta nebo vzor, obsluha; `null` = „není moje“, pořadí drží unit 4531); brány před
  cache (přesměrování, firewall, údržba …) zůstávají kódem v `handle()`.
- **Themeless (od 1.6):** rámec stránky je `system/views/front/base.php` + `image/sablona.css`, pohledy `system/views/front/` nejdou přepsat
  a vlastní PHP layouty (`layout/`) se nepoužívají – Stav systému na zbylou složku upozorní. Vzhled = design system, sdílené třídy, komponenty
  a části webu. `base.php` vypisuje `<?= $hlava ?>` před `</head>` a `<?= $pata ?>` před `</body>` (SEO, strukturovaná data, měření, cookie lišta – `Front\Seo`).
  Barvy, písma, škálu a rozměry ber z tokenů design systému (`--ka-barva-*`, `--ka-krok-*`, `--ka-mezera-*`, `--ka-sirka`…) s vlastní výchozí hodnotou.
  **Vrstvy kaskády** celého webu: `@layer tokeny, spolecne, sablona, stavitel, tridy, prvky;` (`DesignSystem::LAYERS`) – šablona píše do `sablona`,
  nic nevrstveného (to by přebilo vše) a bez `!important`.
- **Tmavý režim:** `<html data-tmavy>` podle `dark_mode`, v CSS `@media (prefers-color-scheme: dark) { :root[data-tmavy] { … } }`.
  Barva lišty prohlížeče (`theme-color`, `SiteIdentity::themeColor`) jde podle něj i podle volby návštěvníka (skript v hlavičce `base.php` a přepínač ve `web.js`).
- **Společné prvky** (galerie, prohlížečka fotek, video, osnova, sdílení, FAQ, úprava na webu) mají styl a skript v `image/web.css` a `image/web.js`
  (vkládá `Seo::head()`); pravidla v `:where()` s nulovou vahou, aby je šablona přebila. Doplňky textu novinky vkládá `Front\NewsText`.
  Video na pozadí sekce má od 4.0.9 tlačítko pauzy `.ka-video-pauza`, které přidá `web.js` (stav nese jen popisek, bez `aria-pressed` – 4.0.10); omezený pohyb a klidný režim `ka-klid` video zastaví a skryjí
  ho i s tlačítkem pravidla `web.css`, popisky tlačítka jsou v `Seo::SCRIPT_TEXTS`.
- **Texty webu přes `t('Česky')`** (`Core\Language`, slovníky `system/jazyky/<kód>.php`; administrace `admin-<kód>.php`, instalátor
  `install-<kód>.php` – úplnost hlídá `tools/unit-tests.php`). Jazyky: čeština a angličtina (`Language::AVAILABLE`, `Language::CODES`).
  Doplňuj nástrojem `tools/add-translations.py`. Hodnoty formulářů se nepřekládají.
- **Jazykové verze:** sloupec `jazyk` ('' = výchozí) mají stránky, kategorie a novinky (novinka ho přebírá z kategorie). Každý dotaz webu
  vypisující obsah filtruje `Language::siteColumn()`. `App::url()` přidává `/en/` jen adresám bez přípony (soubory, složky `image/` a `media/` – od 4.0.11 –, `api/`, `mcp` jsou společné).
- **Cache stránek** (`Core\PageCache`): jen pro nepřihlášené; POST v administraci volá `PageCache::clear()`, jen když může změnit web (3.24: `Admin\Kernel::clearsPageCache` –
  sekce `SITE_CHANGING_MODULES` / `SITE_NEUTRAL_MODULES`, akce `SITE_NEUTRAL_ACTIONS`, záložky `SITE_NEUTRAL_TABS`; MCP `Catalog::SITE_NEUTRAL`). Nová sekce nebo zapisovací
  nástroj MCP = zařazení do jednoho z nich (hlídá `tools/unit-tests.php`), v pochybnostech maže. `Auth::user()` nesmí na webu
  založit session anonymnímu návštěvníkovi. Lehké úlohy na pozadí spouští po odpovědi i `admin.php` (`Notifications::afterAdminResponse`).
- **Adresa webu je nastavení `site_url`,** ne hlavička Host – absolutní adresy ber z `$app->request->origin()`.
- **Obrázky:** varianty a WebP vznikají v `Core\Images::save()`, `srcset` doplňuje `Front\NewsRepository::prepare()`, v prvcích builderu `Context::lazySource()` (4.0.2), rozměry `Front\ImageHtml::complete()`.
- **Výpisy novinek nenačítají dlouhé texty** (`Front\NewsRepository::LIST_COLUMNS`) – nový sloupec pro výpis doplň i tam.
- **Úprava přímo na webu** (`Kernel::editInPlace()`, `views/front/upravit.php`): odkazy v rohu stránky („Upravit text“, „Otevřít v builderu“, „Nastavení“…, 4.2) pro přihlášené s právem; ukládají akce
  `uloz_text` v `Modules\News` a `Modules\Pages`.

## Builder stránek a design systém

- **Design systém** (`Builder\DesignSystem`, nastavení `design_system` JSON, admin Vzhled webu): pár rozhodnutí → tokeny v `@layer tokeny`.
  Fluidní škály přes `clamp()`, odstíny `color-mix(in oklch)`, kontrast WCAG počítá PHP (`contrasts()`). Starší `brand_*` se čtou jen jako záloha.
  Živý náhled ve Vzhledu i předvolby počítá jen PHP (akce `nahled`) – výpočet tokenů nikdy neduplikuj v JS.
- **Stavba** = `ka_stranky.stavba` (publikovaná) a `stavba_koncept` (editor, MCP): `{"v":1,"deti":[{id,typ,znacka,obsah,styl,tridy,kotva,popis,deti}]}`.
  Jeden prvek = jedna značka. **Jediný validátor** `Build::sanitize()` (editor, MCP, import – nikdy neukládej stavbu bez něj) a **jediný vykreslovač**
  `Build::render()`; CSS stránky jen z použitých typů, tříd (`ka_tridy`) a stylů prvků. Na webu se vadný prvek vynechá, nikdy výjimka.
- **Prvek** = třída v `Builder\Elements\` (dědí `Element`, zapsaná v `Build::ELEMENTS`): pole obsahu (`properties()`), povolené značky, základní CSS
  do vrstvy `stavitel` přes `:where()`. **Styl** (`Builder\Style::PROPERTIES`) má stavy `zaklad`/`tablet` (≤1023 px)/`mobil` (≤767 px)/`hover`; hodnoty
  jsou tokeny nebo bezpečné volné hodnoty. Vlastní CSS tříd projde `Style::customCss()` (bez `url()`, bloků, `@`).
- **Publikování** (`Builder\Publisher`, i z MCP): předchozí verze do `ka_stavba_revize` (20, `ids` stránky nebo `cast` = "typ:jazyk"), do `text` se uloží obsah bez rozložení
  (`Build::asText`) – z něj čerpá hledání, llms.txt, API i návrat k textu. Náhled konceptu `?build=koncept` jen s právem Stránky, `&editor=1` přidá `data-ka-id`.
- **Editor** `image/stavitel.js` + `stavitel.css` (samostatná stránka `akce=stavitel`): plátno je skutečná stránka v iframe (počítač vykreslený v 1280 px
  a zmenšený), průběžné ukládání konceptu (`stavba_uloz`, vrací vyčištěný strom), knihovna sekcí `Builder\Library`, verze.
- **Části webu** (`Builder\SiteParts`, tabulka `ka_casti` typ+jazyk, admin `Modules\SiteParts`, jen správce): záhlaví, patička a obálky `novinka`/`vypis`/`nenalezeno`
  (prvek `obsah` = místo pro obsah systému). Web je skládá v `Front\Kernel::siteParts()` se stavbou stránky v jednom `Context` → jedno CSS.
  Layout vypisuje `$casti['hlavicka']`/`['paticka']`, když nejsou `null`. Prvky `PARTS_ONLY` (logo, navigace, udaje, obsah) se nabízejí jen v částech.
  Záhlaví a patička mohou mít varianty (`ka_casti.varianta`, `stranky` = JSON čísel stránek; `SiteParts::variantFor`), prázdná varianta část skryje.
  Akce builderu sdílí trait `Admin\BuilderActions` (stránky i části), publikování a verze `Builder\Publisher`.
- **Pop-up okna** (`Builder\Popups`, tabulka `ka_popupy`, admin `Modules\Popups` pod Vzhledem, jen správce, MCP `seznam_popupu`, `uloz_popup`
  a stavba_* s parametrem `popup`): obsah je stavba (verze pod `popup:<id>`, podepsaný náhled `popup:<id>`), plátno builderu `/_popup/<id>?build=koncept&editor=1`.
  `Kernel::popups()` vloží zapnutá publikovaná okna podle pravidel serveru (`Popups::matches` – místa, jazyk, období; okno s obdobím vypne cache stránky)
  na konec `<body>`; spouštěč, zařízení, kampaň, odkud, počet stránek a četnost řeší `image/web.js` (sessionStorage/localStorage, bez cookies).
  Počitadla `POST /popup` (zobrazeni|zavreni|konverze), formulář v okně má zdroj `popup:<id>`. Starý prvek `okno` (okno uvnitř jedné stránky) převedla 2.0 na pop-up okna webu (migrace 0034); export z Kalety 1.x 4.0 odmítne – nejdřív přes 3.x.
- **Mailingové služby** (`Core\Newsletter`, Rozšíření → Newsletter: `newsletter_sluzba|klic|seznam|webhook`): potvrzení a odhlášení odběru (`Front\Subscription`)
  a smazání v Odběratelích zařadí úlohu do `ka_odber_fronta`, odešle ji `Notifications::runInBackground` (opakování 5 min → 12 h, pak `ka_odberatele.sync = chyba`).
  Adaptéry Brevo, MailerLite, Mailchimp, Ecomail, SmartEmailing a webhook jsou v `Newsletter::apply()`; testy je přesměrují na falešný server
  nastavením `newsletter_test_url` (jen `http://127.0.0.1:<port>`, jen přes databázi).
- **Newslettery** (`Core\Mailing`, modul `newsletters`, tabulky `ka_newsletters` a `ka_newsletter_queue`, anglické sloupce): jedna šablona
  `views/email/newsletter.php` (tabulky, inline styly z design systému) – žádný e-mailový builder. Odesílá jen SMTP (`mail_mode = smtp`) a jen
  cron: `/ulohy` zapíše `tasks_last_run` a pošle dávku (`Mailing::processQueue`, nejvýš 100 a `newsletter_hourly_limit` za hodinu); bez cronu
  do 30 minut odeslání odmítne. Při startu se vykreslený e-mail zmrazí (`html`, `text` s `{{unsubscribe}}`), každý příjemce dostane vlastní
  odkaz a `List-Unsubscribe` + `List-Unsubscribe-Post` (RFC 8058). Příjemci nejdou do `ka_posta` (`Mail::deliverNow`), fronta se den po
  dokončení smaže. MCP: `list_newsletters`, `draft_newsletter`, `send_test_newsletter`, `send_newsletter` (právo vydávat), `delete_newsletter` –
  jen anglicky (v `Translator::TOOLS` se stejným jménem na obou stranách). Testy: `tools/fake-smtp.php` v `tools/test.sh`.
  **Komu půjde (3.54, `Core\Audience`):** `ka_newsletters.audience` (all | language) a `audience_filter` ('' | customers – vyhraný obchod
  nebo nabídka přijatá zákazníkem, přes `contact_id`, jen se zapnutým obchodem nebo nabídkami); každý počet, stráž, pravidlo názvu kampaně
  i fronta jdou přes `Audience::where`, neznámá hodnota se odmítne (nikdy „všem“). Nový newsletter vždy začíná „všem potvrzeným“
  – i kopie (4.0.6, `Mailing::duplicate` přes `save()`: jen obsah a jazyk, nikdy zmrazený e-mail, plán, počty ani komu).
  Formulář vypíše vydané vybrané novinky první v uloženém pořadí, pak 40 nejnovějších – uložení je tak neztratí ani nepřehází (4.0.6).
  Stránka newsletteru ukáže počet teď a odešle ho jako `expected`; `send(…, $expected)` ho porovná před vykreslením i v transakci startu
  (`RecipientCountChanged` – nic neodejde, správce potvrdí nový počet). Naplánovaný má komu zamčené, při startu se počítá znovu (prázdný nebo
  nepovolený → zpět do konceptů s důvodem v historii změn a e-mailem autorovi); obnova zálohy ho vrátí do konceptů, když by komu rozšířila
  (`RestoreLedger::widens`). Úloha `contacts` propojuje potvrzené odběratele bez zákazníka (50 za běh). MCP: `draft_newsletter` bere
  `audience` a `customers_only`, kód `send_newsletter` váže komu a pro „teď“ i počet (souhrn `recipients`, `audience`, `customers_only`, `problem`;
  handler posílá s potvrzeným číslem `Confirmation::confirmed`), `list_newsletters` dává `audiences`, `recipients_now` a `results`.
  **Výsledky (`Core\NewsletterResults`):** odhlášení přes odkaz newsletteru (`unsubscribed_count`, odkaz nese `&newsletter=<id>`) a návštěvy
  z něj (`stat_kampane` podle `Mailing::campaignName`; null bez názvu kampaně, bez statistiky nebo po 400 dnech).
- **Firma** (`Front\Company`, Nastavení → Firma, klíče `firma_*`): prvek `udaje` (Údaje firmy) je vypisuje na webu, `Seo` z nich skládá
  Organization/LocalBusiness (`@id` …#firma) s adresou, otevírací dobou a geo. Otevírací doba se píše lidsky po řádcích, `Core\Hours::parseOpeningHours()` ji rozebere.
- **Kolekce** (`Builder\Collections`, tabulky `ka_kolekce` + `ka_kolekce_polozky`, admin `Modules\Collections`, MCP `seznam_kolekci`, `vytvor_kolekci`,
  `uloz_polozku_kolekce`): prvek `kolekce` (Výpis kolekce) zopakuje svůj vnitřek pro každou položku a `{{pole}}` v obsahu nahradí přes `Collections::fill()`
  podle typu cílového pole (text se escapuje až prvkem, inline/html hned, odkaz se znovu ověří). Prvky uvnitř výpisu dostávají styl přes třídu `s-<id>`,
  ne přes id. Detail `/<kolekce>/<položka>` kreslí šablona z builderu (`ka_kolekce.stavba`, `Front\Kernel::showCollectionItem`).
- **Mapa poboček (4.0.13):** Výpis kolekce seskupí položky podle hodnoty pole (`skupina_pole`, typy `CollectionList::GROUP_FIELD_TYPES`; nadpis
  `skupina_znacka` h2–h4 nebo řádek textu, drobný text nad nadpisem, nadpis položek bez hodnoty – ty jsou vždy poslední, třídy skupiny, nadpisu a textu
  počítá přejmenování a „kde se používá“ tříd, export stránky i knihovna přes `CollectionList::contentClasses`); skupiny vznikají v PHP z nejvýš
  `Collections::MAX_ITEMS` (500, i „Nejvýš položek“) položek, obal `.ka-skupiny`, styl prvku přes `.s-<id>` na mřížce každé skupiny. Sekce knihovny
  `mapa-pobocek` (`Library::storeMap`) = Vyhledávač poboček s bočním panelem + výpis podle pole `region`; `Library::section()` s databází ji naváže
  (`bind()`) na nejstarší kolekci s presetem `branches`, jinak na jedinou kolekci s polem polohy, adresa `address`/`adresa`. Preset Pobočky má pole
  Oblast (`region`) a nové kolekci dá mapu jako svou stránku výpisu (klíč presetu `page`). Kontrola stavby hlásí výpis bez kolekce, neplatné pole skupiny,
  přes 500 položek a vyhledávač bez kolekce nebo bez polohy. Import CSV/JSON i z WordPressu spojí sloupce šířky a délky do jednoho pole polohy
  (`ItemImport::locationTargets`, `WpTypes::locationPairs`, `joinLocation`); poloviční nebo neplatná poloha nikdy nepřepíše uloženou a hlásí se.
- **Polohy z adres (4.0.14):** `Core\Geocoder` – jen OpenStreetMap Nominatim, jen HTTPS bez přesměrování, nejvýš 200 kB, 8 s, jeden dotaz
  za 1,1 s pro celý web (zámek `storage/geocode/zamek`), User-Agent `Kaleta/<verze> (+https://kaletacms.com)`, Referer = `site_url`, `countrycodes`
  z `company_country`; mezipaměť `storage/geocode/cache.json` (nalezené navždy, nenalezené 30 dní, nejvýš 5 000), přesnost z `place_rank`
  (address/street/town), druhý pokus (poslední část za čárkou, jinak bez čísla domu; jen s písmenem) má vlastní klíč v mezipaměti
  a platí jen jako sídlo (`place_rank` 13–25, `Geocoder::FALLBACK_RANKS`) – vždy `town`; mezipaměť se čte jednou za požadavek;
  403/429, nedostupnost, odpověď, která není seznam, i nezapsaná mezipaměť (`NO_CACHE`) běh zastaví, 400/404/414 = nenalezeno. `Builder\Geocoding` vezme první pole polohy
  a pole adresy `address`/`adresa`, vyplněnou polohu nikdy nepřepíše, první běh (správce) přidá volbu `location_accuracy`
  (address/street/town/checked; klíč obsazený polem jiného typu = `taken`, nic se nepřidá); zápis přes verze položky, hledání,
  ChangeLog a vyčištění cache. Poloha již nalezená v mezipaměti se počítá do `left` (ne „nenalezeno“); ručně vymazaná poloha je
  `checked` a prázdná a další běh ji nevyplní (jen s polem přesnosti – bez něj ji další běh vyhledá znovu a tabulka to řekne); kontrolní tabulka ukládá jen řádky změněné proti zobrazené hodnotě (jedno skryté pole `puvodni` s JSON, ať 500 řádků zůstane pod `max_input_vars`). Administrace `Admin\PositionActions`
  (`positions`, `positions_run` po dávkách s `data-auto-odeslat`, `positions_save` = ručně „checked“), MCP `geocode_collection_items`
  (jen plné připojení, `dry_run`, jedna dávka na volání, `left`). Nic automatického, žádné nastavení. Vypínač pro všechny weby:
  `"geocoding": false` v podepsaném manifestu aktualizací (podpis v4 `podpis4`; `tools/release.php` ho podepíše do každého manifestu 4.x
  podle `tools/channel/geocoding-off`, `--geocoding-off` soubor založí, `tools/check-channel.php` ho kontroluje) → nastavení `geocoding_off`;
  manifest bez podepsaného pole nastavení nemění.
  Testy jen proti falešnému `tools/fake/nominatim.php`. `MediaStaging::buildClasses` od 4.0.14 počítá i třídy skupin a hodnot Výpisu kolekce.
- **Stránky položek bez děr (3.56):** podmínka `podminky.vyplneno` = seznam 1–5 klíčů (jen seznam, `Collections::KEY_PATTERN`,
  `Collections::filledKeys`), splněná, když je vyplněné aspoň jedno pole `$k->item` (`Collections::anyFilled`: trim po U+00A0 → mezera;
  `0` je vyplněné, neznámý klíč ne, bez položky se prvek nevykreslí); vyhodnocuje se před `prihlaseni`, v editoru se přeskočí, stránku nechá
  v cache (`conditionsBypassCache` – bezpečné `jazyky` a `vyplneno`), v `conditionsNarrower` jako `jazyky`. MCP `filled` (`Vocabulary::CONDITIONS`;
  `conditions()` mapuje ano/ne jen u `prihlaseni`). Editor: Pokročilé → Podmínky zobrazení, zaškrtávátka polí `elementCollection()` + Název,
  klíč odjinud zůstane zaškrtnutý navíc. `Collections::defaultTemplate` dává `vyplneno` větvím „Popisek: hodnota“ a `html`/`radky`.
  Filtr `{{pole}}` výpisu přímo v šabloně zobrazené položky (`itemPage !== null && inLoop === 0`, bez `filtry`) s prázdnou hodnotou nevypíše nic
  (`CollectionList::unfilledFilter`, nevyplněnou šablonu předá `Build::renderElement` jako 4. argument `repeat()`); řádek jiného výpisu,
  komponenta, stránka kategorie a obyčejná stránka beze změny. `filtr_pole` `nazev`/`seo` filtruje sloupce `nazev`/`seo_link`
  (`Collections::FILTER_COLUMNS`). Filtr, který nic nevyplní, hlídá `Builder\ListFilters::unfillable()` – v `Check::collections` (nálezy
  `check` při uložení stavby přes MCP, audit) a v řádku Stavu systému „Filtry výpisů kolekcí“ (`ListFilters::refresh` zapíše líný klíč
  `list_filters_watch`, Stav systému s 0, `get_health`/`status.json`/heartbeat nejvýš jednou za hodinu; `Core\Health` jen čte uložený výsledek).
- **Komponenty** (`Builder\Components`, `ka_komponenty`, admin `Modules\Components`, v editoru „Uložit jako komponentu“): prvek `komponenta`
  vloží publikovanou stavbu komponenty s hodnotami `{{vlastností}}` (stejné `Collections::fill`); uvnitř bez značek editoru a se stylem přes třídu,
  ochrana proti zanoření (`Context::$nesting`). Náhled pro editor `/_komponenta/<id>` (jen správce).
- **Formuláře** (prvek `formular`, `Front\Forms` na `POST /formular`): pole a příjemce se berou z PUBLIKOVANÉ stavby podle `zdroj` + id prvku,
  nikdy z požadavku. Ochrana `Core\Antispam` (podpis času, honeypot, limit na IP) – bez cookies, stránka zůstává v cache. Výsledek jen jako kód
  v adrese (`?form=<id>&result=ok|pole|limit|overeni`), text hlášení nikdy z adresy. Poptávky v `ka_poptavky` (admin `Modules\Enquiries`,
  CSV, samy se mažou po `enquiries_months`), upozornění přes `Mail::send` s Reply-To návštěvníka. **Souhlas s novinkami (3.54)** je vlastnost
  formuláře `souhlas_novinky` (ne pole): jedno nezaškrtnuté, nepovinné políčko `ka_news` nad tlačítkem, jen když je text vyplněný, Newsletter
  zapnutý a nejde o formulář uchazeče (`Form::newsConsentText`, totéž pro vykreslení i server). Zaškrtnutí jen pošle potvrzovací e-mail – obě
  cesty přihlášení (prvek Newsletter i formulář) jdou přes `Subscription::request` (double opt-in; z formuláře nic adrese z registru a nejvýš
  jeden e-mail za 7 dní) a uloží doklad `consent_text|consent_source|consent_element` z publikované stavby (Odběratelé, CSV, export osobních údajů).
- **Čeká na vaši odpověď (4.3.3):** záložka Poptávek, řádek nástěnky i nepřidělené poptávky v Moje práce mají jednu podmínku `MyWork::UNANSWERED` –
  bez odpovědi z Kalety a bez odeslané nabídky z poptávky (`Quotes::ANSWERS_ENQUIRY`), nebo je znovu řada na nás: **Zákazník odpověděl** a e-mail,
  který pošta vzdala (`ReplyGivenUp`). Ten okamžik stojí před odpověďmi v `ka_poptavky.replies` (`["2026-12-21 10:00:00", {odpověď}, …]`,
  `EnquiryWaiting::RETURNED`), další odpověď ho smaže; dny i hranice 30 dnů běží od `EnquiryWaiting::OUR_TURN_SINCE`.
- **Čeká na zákazníka (3.55, migrace 0143, `Core\EnquiryWaiting`):** `ka_poptavky.waiting_since` (NULL = nečeká, jinak od kdy, čas webu).
  Jediný význam „čeká“ je `EnquiryWaiting::OPEN` (`stav < 2 AND waiting_since IS NOT NULL`) – vyřízený řádek se značkou nikdy neukáže.
  Nastaví ho volba **Po odeslání** odpovědi (`after` = resolved | waiting | open; `keep_open=1` bez `after` = open) jen u opravdu odeslaného
  e-mailu (ne ve frontě pošty), tlačítko **Čekat na zákazníka** (akce `waiting`) a MCP `update_enquiry waiting`; `set()` posune `stav` 0 → 1
  a nepřidělenou poptávku přidělí tomu, kdo značí (pravidlo odpovědi). Konec: **Zákazník odpověděl**, každé vyřízení (i hromadné a MCP),
  návrat na novou, anonymizace, spam, rozhodnutí zákazníka na odkazu nabídky z poptávky (ruční zápis rozhodnutí ne), každá další odpověď
  bez volby Čeká a nová poptávka ze stejné adresy (`clearForAddress` ve `Front\Forms` za
  posledním háčkem, v `try/catch`). Záložka **Čeká na zákazníka** s počtem, nejdéle čekající první; **K vyřízení** = `stav < 2 AND
  waiting_since IS NULL`. Počty otevřených (nástěnka, Moje práce, přehledy, flotila) se nemění; odznak menu počítá jen nové, takže označení nové ji z něj ubere. Odpověď s volbou Čeká u vyřízené poptávky ji znovu otevře. MCP `list_enquiries status=waiting`
  (česky `ceka`) a `waiting_since` u čekajících řádků, `my_work` ho nese. `Enquiries::STATUSES` má anglické klíče `new|read|resolved`.
- **HTML → stavba** (`Builder\HtmlConverter`, MCP `stavba_z_html`): sémantické HTML + `<style>` s pravidly jedné třídy → prvky a třídy; `.trida:hover` a `@media (max-width: 1023px|767px)`
  se převedou na stavy třídy (`Style::fromCss` – deklarace s obdobou ve stylu builderu; bezpečná deklarace bez obdoby zůstane od 4.0.2 ve vlastních deklaracích stavu – klíč `css` stylu třídy, `{"css":{"mobil":"float: none;"}}`, `Style::STATE_CSS`, jen u tříd, bez `!important` – odebrání se nahlásí; `transform` jednoho stavu ruší `scale`/`translate` převedené ve stavu pod ním, `Style::withTransformResets`; koncept vzhledu nad 64 kB se odmítne, `Core\LookDraftFull`). Prvek se stylovanou třídou nedostane výchozí styl typu (vrstva `prvky` je
  v kaskádě za `tridy` a přebila by ji). Co převést nejde (mobile-first `min-width`, složité selektory), se nahlásí.
  3.58 (C4): `saveToSite` vezme výchozí styl i prvku, jehož třídu web už stylovanou má (i v konceptu vzhledu, `withoutDefaultStyle`), a řekne to jednou;
  `var(--ka-…)` se na token mění jen jako celá hodnota nebo celá část zkratky, nikdy uvnitř `calc()`/`min()`/`clamp()`; `text-decoration` je vlastnost `podtrzeni`.
- **Obrázky a pozadí (3.58):** `Style` `velikost_pozadi` (cover | contain | auto | vzor) a `poloha_pozadi` (ohnisko | strany a rohy), po stavech; obrázek pozadí bez
  polohy bere ohnisko z Médií (`Context::focalPoint` – jen média webu, varianta = originál, jednou za požadavek; `Style::css(..., $focal)`, `Style::focalValue`),
  jinak střed. **Telefon (4.0.9):** stav `mobil` dostane variantu 1200 px (`Style::css(..., $phone)`, `Context::phoneImage` – jen když soubor
  existuje a je opravdu 1200 px široký, portrét si nechá originál; `Style::phoneImage` vrací null při `vzor` nebo `auto` v kterémkoli stavu)
  a přednačtení první sekce (`Style::backgroundPreload`) jmenuje stejný soubor. MCP `update_media` `focal_point`, `list_media` ho vrací. Obrázek `dekorativni` (alt="" vždy, bez nálezu alt, ale nález u obrázku s odkazem;
  import a převod HTML ho nenastaví). Text `odkazy` ('' | jemne | barva_textu – třída na obalu, pravidla `:where()` ve vrstvě `stavitel` přes `Context::$baseCss`,
  jen na stránce, která je použije). Výpis kolekce `trida_pole` + `tridy_hodnot` (`CollectionList::classMap`, nejvýš 20, jen třídy webu, hodnota položky nikdy
  do atributu). Lišta formátování na plátně (`canvasFormatBar` v `image/stavitel.js`, okno odkazu `window.kaletaOdkazDialog` z `image/editor.js`).
  `save_collection_items` bere `categories` (adresy, `[]` vyprázdní, `unknown_categories`).

## Obsah a služby

- **Novinky** (`Modules\News`): koncept / vydaná (i naplánovaná), koš 30 dní, revize (20 posledních) s porovnáním, rozepsaný stav na serveru,
  kontrola nefunkčních odkazů, AI asistent a překlad. Změna adresy vydané novinky, stránky nebo kategorie zapíše přesměrování (`Core\RedirectStore::add`).
- **Hledání** přes `ka_novinky.hledani` (`Core\Search`): kdo ukládá novinku jinudy než administrací nebo MCP, volá `Search::index()`.
- **Hledání (3.52):** seznamy administrace i jejich nástroje MCP přes `Db::likeWords` (slova v libovolném pořadí, bez ohledu na diakritiku,
  `likeJson` pro JSON); paleta Ctrl/⌘K a MCP `search` přes `Core\RecordSearch` (každý druh za podmínkou svého seznamu, skupiny po 5, „+ N dalších“);
  web `/hledani` a MCP `search_site` přes `Core\SiteSearch` (předvýběr v SQL, řazení v PHP, tvary slov `Search::stem`, úryvky s `<mark>`); prvek Hledání
  s podobou „ikona“ (Popover API); hledané výrazy v `ka_search_queries` jen se zapnutou statistikou, 400 dní, ve Statistice a `get_stats`.
- **Uložený text pro hledání (3.53):** `ka_stranky.hledani` a `ka_kolekce_polozky.hledani` (`MEDIUMTEXT utf8mb4_bin`, migrace 0141; FULLTEXT
  nad novinkami zrušen) drží normalizovaný text jako novinky (`Search::normalize` verze 2 – všechna písma, `Search::fold` pro latinku všech
  evropských abeced a vietnamštinu). Text skládá `Core\SearchIndex::text()` (stránka: titulek, SEO titulek, popis a publikovaná stavba přes
  `Core\SearchText` – i komponenty, vlastní HTML, popisky galerií; položka: název, popis a pole typů `SEARCH_TYPES`; řez 200 KB).
  `NULL` = k zaindexování: `Db::update` obsahu (sloupce `SearchIndex::CONTENT`) ho vynuluje sám, `Db::insert` klíč zahodí, změna typů polí
  kolekce (`Collections::searchFieldsChanged`) a publikovaná, změněná či smazaná komponenta (`SearchIndex::componentChanged`) vynulují
  dotčené řádky. Uložení v administraci a přes MCP indexuje hned (`SearchIndex::page/item`), zbytek doplní úloha `search_index` (po poště
  a webhoocích; cron 20 s, návštěva 1,5 s) po dávkách 25 a s kurzorem; změna `Search::VERSION` přeindexuje novinky (`search_index_at`).
  Zápisy `hledani` jdou mimo deník agenta (`Db::unjournaled`), deník sloupec nenese, export (`SiteExport::EXCLUDED_PAGE_COLUMNS`) ani balíček
  stránky také ne; vrácení relace agenta vynuluje položky kolekce s obnovenými poli (`SearchIndex::fieldsChanged`), import exportu
  Kalety na konci stránky s komponentami (`SearchIndex::componentPagesChanged`). Komponenty a pole kolekce čte index až po zámku řádku,
  nikdy z předchozího řádku. Úsek CJK se v textu odděluje od latinky a číslic (Hangul od latinky a číslic), apostrof v dotazu dělí slovo
  („l'hôtel“ hledá „hotel“). Stav systému ukáže, kolik čeká, a varuje, jen když poslední běh úlohy nic nedoplnil (`waiting:done`). Web (`SiteSearch::find`) čte jen index: jedno čtení na druh, počet všech shod (do 50 000 na druh), nejlepších 300
  na druh do řazení, „Zobrazeno nejlepších N z M“. Od 3.54 řádek bez textu na webu nenajde (žádné hledání postaru ani náhrada pro novinky
  při přeindexování); `SiteSearch::waiting()` (jedno `SELECT 1 … LIMIT 1` na druh se stejným rozsahem jako hledání, i před 0141 a při přeindexování
  novinek) dá `find()` příznak `indexing` – `/hledani` vypíše „Některé stránky se ještě indexují…“ a předtím doplní 0,3 s (`SearchIndex::heal`, zámek
  bez čekání), `search_site` vrátí `indexing: true`; dávka importu (WordPress, web, jiný systém) končí `SearchIndex::afterBatch` (≤ 2 s), změna
  komponenty či polí kolekce doplní vynulované hned (`soon()`, 1 s na požadavek). Admin seznamy stránek a položek, paleta
  a `list_pages`/`list_collection_items` přes `Search::indexWords` (`SearchIndex::pageWords/itemWords`) – řádek bez textu jen podle názvu a adresy. Jeden práh délky `Search::longEnough`
  (dva znaky, nebo jeden znak CJK); tvary slov i pro pl, hu, es, pt, fr, it, ru, uk (`Search::NO_STEMMER` pro ostatní); nejvýš 2000 různých
  hledaných výrazů za den a jazyk (`SiteSearch::DAY_QUERIES`). Oprava indexu = `UPDATE … SET hledani = NULL` a úloha.
- **Oznámení o vydání** (webhook, IndexNow) jen přes `Core\Notifications::process()` a sloupec `oznameno`.
- **Webhooky** (1.8, `Core\Webhook`): volání se uloží do `ka_webhook_deliveries` a odejde po odeslání odpovědi (`Webhook::afterResponse` v index.php
  a admin.php), opakování `Webhook::RETRY_DELAYS` z úloh na pozadí a cronu. Podpis `X-Kaleta-Signature: sha256=HMAC(timestamp.body, webhook_secret)`;
  adresy a klíč nikdy přes MCP. Testy přesměrují volání na falešný server přes `webhook_test_url`.
- **Položky kolekcí jako stránky** (1.9): sloupce `seo_titulek`, `popis`, `obrazek`, `noindex`, `zverejnit_od` (`Collections::pageFields`, plán v `Notifications::process`),
  verze v `ka_stavba_revize` pod `cast = 'polozka:<idp>'` (`Collections::saveVersion/loadVersion`); noindex a koš mimo sitemap, llms.txt a hledání.
  Strukturovaná data kolekce `ka_kolekce.schema_org` (`Builder\CollectionSchema`, uzel v `Seo::structuredData` přes `$meta['polozka']`).
- **Audit webu** (1.9, `Core\Audit`, modul `audit`, MCP `site_audit`): interní odkazy přes `Audit::resolves`, popisy, titulky, menu, `Check::builds`, 404.
- **Statistika bez cookies** (`Front\Stats`; od 3.29 počítá jen zobrazení potvrzená prohlížečem: `image/vitals.js` pošle po zviditelnění stránky `POST /hit` s cestou podepsanou serverem, `Stats::hit` znovu ověří roboty, prefetch, původ, přihlášení a limit `DAILY_VIEWS`/`BURST_VIEWS` – vykreslení ani cache nic nepočítají; od 3.29.1 je `Front\Stats::spansSwitch`/`recentSwitch` jediné pravidlo všude, kde se návštěvy porovnávají nebo kreslí (přehled, měsíční report, MCP, konzole Flotily): pokles přes přechod na počítání potvrzené prohlížečem se označí („počítání se změnilo …“), nikdy šipka dolů ani upozornění; heartbeat nese `stats_confirmed_since` (ohraničené `Fleet\Console::day`); `Core\Report` je jeden přehled pro admin Statistiky i MCP `get_stats`): žádné
  identifikátory, jen součty po dnech, zapnutí = rozšíření `statistika` + nastavení `stats` (`Core\StatsGate::isOn`). **Rychlost u návštěvníků** (2.8, `Core\WebVitals`,
  `image/vitals.js`): LCP, CLS a INP přes `PerformanceObserver`, jeden beacon na zobrazení (`navigator.sendBeacon` na `POST /vitals`) jen se zapnutou statistikou,
  nikdy v náhledech (noindex) ani pro přihlášené; skript je samostatný a `defer` (ne `web.js`, který se na stránkách bez prvků s JS vynechává). Ukládá se histogram
  s pevnými přihrádkami – `ka_web_vitals` (den, cesta, metrika, přihrádka, počet; `WebVitals::BUCKETS`, hranice Googlu jsou hranami přihrádek), p75 = horní hrana
  přihrádky s 75. vzorkem. Přijmou se jen cesty, které statistika za poslední dva dny viděla. Audit (`speed`) hlásí zhoršení p75 LCP o > 25 % proti předchozím
  30 dnům při ≥ 30 měřeních v obou obdobích. Data starší 400 dní se mažou.
- **Rychlost stránky** (2.8): CSS zůstává – tokeny design systému a styl stavby inline v `<style>`, `image/sablona.css` a `image/web.css` externí s `?v=`
  (cache sdílená mezi stránkami); Lighthouse na startovacích webech ukázal úsporu inliningu 0–40 ms při skóre 99–100, kritické CSS ani build krok se proto
  nezavádí. Vlastní písma (`vlastni_pisma`, WOFF2 z médií) mají `font-display: swap` a `Seo::head()` předem načítá (`DesignSystem::fontPreloads`) jen soubor
  textového a titulkového řezu (titulky = tučný soubor, když existuje); systémová písma se nenačítají, žádný jiný řez se předem nenačítá.
  **Google Sans** (4.0.8, SIL OFL) je jediné písmo, které Kaleta nese (`image/pisma/`, řez 400–700, podmnožiny Google Fonts: latinka, latinka rozšířená, vietnamština, cyrilice, řečtina, hebrejština a arabština – prohlížeč stáhne jen soubory, jejichž znaky text má, latinka je deklarovaná poslední; čínština, japonština, korejština a hindština v něm nejsou a kreslí se písmem zařízení, Vzhled webu to říká u výběru písma – 4.0.9): písmo administrace
  a volba v design systému (`DesignSystem::BUNDLED`), výchozí u nových webů (předvolby, startovací weby); `@font-face` vypíše jen web, který ho
  používá, a předem se načítá jen jeho latinský soubor. Administrace ho má v `image/pismo.css`, které stránky odkazují s `?v=` (žádný `@import` – ten verzi nenese). Web bez uloženého design systému dál kreslí systémovým písmem.
- **2.0 bez vrstev kompatibility:** žádné aliasy tříd (`class-aliases.php` je od 2.0.1 pryč, od 4.0 ho nenese ani balíček), žádné staré adresy administrace ani
  pomocné funkce, veřejné API pryč. Staré klíče nastavení jen v `Core\OldSettingsKeys` (migrace, MCP `update_settings`, import). **Datová migrace** je
  `system/sql/migrace/NNNN-*.php` (vrací funkci `(Db, Settings)`) a musí mít nejvyšší číslo svého vydání – starý kód aktualizace zná jen `.sql`.
- **Obchody** (3.31, `Core\Deals`, tabulky `ka_deals` + `ka_deal_stage_history`, migrace 0117, admin `Modules\Pipeline` ve skupině Workspace, MCP
  `list_deals`, `save_deal`, `move_deal`, `pipeline_summary` – mimo ESSENTIALS): jedna pipeline, etapy v nastavení `pipeline_stages` (open | won | lost),
  hodnota jen číslo + měna, žádné prognózy. Každý přesun do historie; won/lost uzavře, lost chce důvod (`LOST_REASONS`); etapa, ve které jsou obchody,
  mění druh jen tehdy, když mu všechny už odpovídají (3.31.1, `Deals::dealsFitKind`). Měsíční report a souhrny jen počty – nikdy hodnoty. Cíl `deal:<id>` pro komentáře, úkoly, upozornění a odpovědnost
  (`Assignment::KINDS['deal'] = 'pipeline'`); zvonek a e-mail jmenují obchod jen číslem, kdo nemá Pipeline, vidí u zákazníka jen „obchod“ (3.31.1).
  Nový druh cíle = `Inbox::TARGETS`, `Inbox::parse`, `Tasks::cleanTarget` + `sweep`, `Assignment::KINDS` a popisek v `my_work/list.php` i `team.php`
  (hlídá `tools/unit-tests.php`). Retence: poptávka obchodu se drží, dokud je otevřený, a po uzavření ještě po dobu retence; zákazník s otevřeným
  obchodem se neanonymizuje. Smazání/anonymizace zákazníka nechá obchod bez osoby (`Deals::unlinkContacts`) a komentáře na jeho obchodech jdou stejně
  jako jeho vlastní (smazání → pryč, anonymizace → bez textu). Obchody se nežurnálují pro undo.
  Uzavřený obchod nabídne vyřídit svou otevřenou poptávku (4.0.6, `resolve_enquiry` přes `Enquiries::setStatus`); sám ji nikdy nevyřídí.
- **CRM pro každý den (3.32):** `Core\RecordTitle` je jediný zobrazovaný název záznamu (poptávka = kdo – co; `Inbox::places` nese `name`
  jen pro toho, kdo má sekci; e-maily, MCP `my_work` a protokol změn ho nepoužívají). Slova Workspace drží `Core\Glossary` + unit test.
  Hodnota obchodu na obrazovce jen přes `Deals::formatValue`/`moneyFormat` (MCP nechává čísla); výchozí měna `Deals::defaultCurrency`
  (`default_currency`, '' = automaticky: země firmy → nejčastější měna obchodů webu → CZK na českém webu, jinak EUR; časové pásmo ne).
  Obchod z poptávky ji nepřežije s osobou: každá cesta, která poptávku maže nebo anonymizuje, volá `Deals::forgetEnquiries`
  (resp. `forgetEnquiryWords`) PŘED smazáním – název s kým/čím se změní na „#<id> – <téma>“ (`Deals::neutralTitle`). Předmět
  s osobou (upozornění z formuláře: jméno nebo firma, nikdy e-mail) jde jen do e-mailu – `Mail::send(…, $logSubject)` drží v `ka_posta.predmet`
  a `mail.failed` jen „<formulář>: <web>“. Mé práce: nepřiřazená nezodpovězená poptávka jen nová nebo do `MyWork::UNASSIGNED_DAYS` (30).
  Kdo nevidí žádnou sekci obsahu, přistane na Mé práci (`Admin\Kernel::landsOnMyWork`); lišta vzhledu jen na nástěnce a ve Vzhledu.
- **Žádosti o místo (3.34, `Core\Applications`, tabulka `ka_applications`, migrace 0119 + datová 0120, rozšíření a sekce `applications`
  ve skupině Workspace):** žádost není druh poptávky – žádný zákazník, obchod, triáž, webhook ani událost poptávky. Formulář je uchazečský,
  když je zapnuté rozšíření a leží v šabloně položky kolekce pracovních míst (`Jobs::sources`) nebo má vlastnost Účel `ucel = uchazec`
  (`Applications::PURPOSE`, `isApplicationForm`; měnit ho smí jen člověk se sekcí – `Build::$purposeAllowed`, jinak se drží předchozí
  hodnota); pozici hledá server (`position()`), importovaný formulář zůstává poptávkový. Sekce má
  `Module::GRANTED_EXPLICITLY` – po aktualizaci ji má jen správce, dál ji dává v Uživatelích nebo hotová role HR (Applications, Collections,
  Requests). Životopisy: úzký seznam typů s kontrolou obsahu (`checkUpload`), každý soubor šifrovaný vlastním klíčem do `storage/applications/`
  (Apache ho neservíruje díky `.htaccess`, nginx potřebuje pravidlo z `nginx.example.conf`), seznam klíčů zapečetěný klíčem `Vault` účelu
  `applications` (`Vault::SEALED`); seznam, který klíč neotevře, je „životopisy nejdou otevřít – šifrovací klíč“ (`attachmentsLocked`,
  nikdy „bez příloh“, úklid ho nemaže), ve stavu `missing` se pečetí klíčem z databáze s předponou `db:` (`resealHeld` po návratu klíče;
  nový podpisový klíč je nejdřív zapečetí znovu, jinak odmítne); každý soubor nese svůj klíč zabalený klíčem `Vault` (hlavička `KCV1`, zápis
  vedle a přejmenování) a sloupec `attachment_paths` říká, kde soubory jsou (jen náhodná jména) – smazání a výmaz je najdou i u zamčeného
  seznamu, žádost bez něj zůstane a hlásí se (`applications_held`). Přesunutý životopis se pečetí po krocích (`sealEntry`: kopie pod jménem
  odvozeným ze staré cesty, zápis do seznamu, ověření uloženým klíčem, teprve pak smazání prostého souboru; přerušený běh dokončí další),
  `.part` maže úklid po 7 dnech, starý šifrovaný soubor bez řádku jen odloží (`.orphan`, čas = teď) a smaže ho, až 7 dní
  zůstane bez řádku – obnova starší zálohy tak životopis nesmaže hned; řádek, který ho zase uvádí, nebo otevření ho vrátí (`sweepOrphans`, jednou denně); pečetění i přesuny drží jeden zámek (`lockFiles`);
  životopis, který nejde uložit, formulář odmítne s hlášením (`ulozeni`, víc než `MAX_FILES` = `soubory`). Stahuje jen člověk se sekcí,
  MCP soubor nikdy nedostane. Odpovědi jdou strojem poptávek (`EnquiryReply`: jen SMTP, podpis, historie) se šablonami received/interview/rejection
  (`application_templates`); formulář bez vlastního potvrzení pošle uchazeči „received“ bez textu návštěvníka (jméno jen přes `safeName`). `ka_posta.predmet` a log drží jen
  „Reply to application #N: <web>“, upozornění kolegům jen číslo a pozici – nikdy jméno. Přesun poptávek formuláře tam a zpět a jedné poptávky
  („Přesunout do žádostí o místo“ pro toho, kdo má obě sekce) jen přes `Core\ApplicationMove` (opakovatelné díky `source_enquiry_id`;
  zpět jen po ověřené kopii životopisu a jen se stejným seznamem, jaký se přečetl, jinak žádost zůstane; zpět nikdy to, co by retence
  poptávek hned smazala, přijaté a se souhlasem pro budoucí místa jen po zaškrtnutí – `backReason`, potvrzení s počty předem). Migrace 0120
  (3.x, i s pokračováním po dávkách) je od 4.0 pryč; přesunuté skryje lidem, retencím i asistentovi `EnquiryVisibility::visible` – jediná podmínka každého čtení řádků poptávek (i dvojčete žádosti
  po obnově zálohy – smaže ho `Applications::forgetTwins` se žádostí i v denním úklidu; unit test hlídá každý dotaz); zákazníka jen z žádostí maže podle dat (`source_contact_id`) po dávkách, kontrolou je
  sám DELETE v transakci (záznam, jehož jiná poptávka už prošla retencí, se smaže).
  MCP `list_applications`, `get_application`, `update_application`, `reply_to_application` (mimo ESSENTIALS) jen pro uživatele se sekcí
  a se zapnutým `applications_claude`. Cíl `application:<id>` pro komentáře, úkoly, upozornění a odpovědnost (`Assignment::KINDS`,
  `Handover::KINDS`; `deletion_due` a přesunutá upozornění jen lidem se sekcí). Retence `applications_months` (od rozhodnutí,
  nerozhodnutá od poslední aktivity; aktualizace ji nikdy nezkrátí – `startingRetention` = `job_applications_months`, jinak
  `enquiries_months`), přesunuté žádosti se nemažou, dokud správce neuloží nastavení (`applications_retention_confirmed` = nejvyšší
  potvrzené id, pozdější přesun čeká jen se svými řádky; Stav systému po 30 dnech čekání podle `moved_at`); obrazovka obnovy varuje
  u zálohy starší než první zašifrovaný životopis (`applications_files_since`); souhlas pro
  budoucí místa `applications_pool_months`, `applications_notify_full`; MCP úkoly respektují `applications_claude` na všech cestách;
  osobní údaje jen podle vlastního e-mailu žádosti. Žádosti se nikdy nežurnálují pro undo a nejdou do exportu webu ani heartbeatu.
- **Pohovory u žádostí (4.0.8, `Core\Interviews`, `Core\InterviewMail`, `Admin\InterviewActions`, migrace 0148, tabulky `ka_interviews`
  a `ka_interview_people`):** nový stav `invited` („Invited to interview“) mezi reviewed a interview; `interview` znamená, že pohovor proběhl
  nebo se po něm rozhoduje. Jediný automatický posun: první sdělení pozvánky (e-mail odeslaný či ve frontě, nebo „The applicant already
  knows“) posune new/reviewed na invited (`InterviewMail::statusAfter`); plánování, přesun, zrušení ani uplynulý čas stav nemění. Uložení nic
  neposílá; e-mail sestaví `InterviewMail::compose` v jazyce žádosti (pozvánka, změna, zrušení – `kind()`), pošle ho jen `send()` přes
  `ApplicationReplies::reply` s přílohou .ics (`Mail` klíč `method` REQUEST/CANCEL; stejné UID, `sequence` + 1 při každé změně času,
  délky, místa, odkazu a při zrušení). Odeslání chrání `sequence` + `told_count` (nikdy dvakrát, nikdy jinak, než se ukázalo); stav e-mailu
  drží řádek pohovoru (`told_state`), dorovná ho úloha mail (`settle` – i e-mail, který fronta doručila, když už byl vzatý zpět), nedoručený
  oznámí odesílateli. ORGANIZER souboru je adresa webu (`mail_reply_to`, `site_email`, `mail_from`) zvolená prvním e-mailem a pevná pro celou
  řadu – odpověď kalendáře uchazeče nikdy nejde osobě; Reply-To e-mailu zůstává odesílatel. Kolize (jiný pohovor, rezervace,
  nepřítomnost) jen varují a nikdy nejmenují zákazníka. Kolegové = libovolný aktivní účet; bez sekce Applications vidí čas, místo, pozici
  a číslo žádosti, nikdy jméno (`forUser`, Moje práce `interviews`, upozornění `interview_added|moved|cancelled` – nikdy autorovi změny –
  a `interview_due` jednou na osobu a začátek od 07:00 předchozího dne, `Interviews::remind` v úloze tasks). Rozhodnutá žádost pohovor
  neruší (`stillPlannedText` ve hlášení, MCP `interview_still_planned`). Mazání žádosti, retence a návrat do poptávek volají `forget`;
  kolegové plánovaného pohovoru, který neskončil, dostanou `interview_removed` (bez cíle – začátek a pozici nese výňatek, `Inbox::accountPlace`,
  takže upozornění i jeho e-mail přežijí smazání; nikdy tomu, kdo maže, a nikdy uchazeči);
  nerozhodnutá žádost s budoucím pohovorem se retencí nemaže. Počty: sloupec `interview` v `ka_application_counts` nově počítá pozvání
  (`ApplicationCounts::column` – jednou na žádost; interview bez pozvání jako dřív), v Statistikách „Invited“. Migrace 0148 obě tabulky
  zahodí a založí znovu (běží znovu jen po obnově zálohy z doby před 4.0.8). MCP: `list_interviews`, `save_interview`, `get_application`
  klíč `interviews`, `reply_to_application` s `interview` (potvrzení vázané na text, datum a místo), `my_work` `interviews` bez jmen.
  **4.0.9** (bez migrace a beze změny MCP): změna časového pásma v Nastavení → Obecné (obě volby) volá `Interviews::afterZoneChange` – plánované
  budoucí pohovory, o kterých uchazeč ví nebo jejichž e-mail čeká ve frontě a jejichž okamžik se mezi pásmy opravdu liší (`zoneMoves`, začátek
  i konec zvlášť), dostanou novou verzi (nabídnou „Write to the applicant“ s opraveným souborem), čekající e-mail se vezme z fronty, nic se
  nepošle a časy se nepřepisují. Kalendář pohovorů odkazuje na `#interview-<id>` u žádosti, ukáže místo nebo „Video call“ a Změnit jen
  u plánovaných budoucích pohovorů nerozhodnutých žádostí. **Move to Interview** (`Interviews::advanceOffered`): na posledním skončeném
  pohovoru žádosti ve stavu invited bez dalšího plánovaného kola; posílá stávající akci `status` s `advance=<id>` a ta nabídku ověří znovu
  (jinak `Applications::ADVANCE_STALE`, stav se nemění; `Applications::setStatus` a MCP beze změny). Pole data `min`/`max` = `Interviews::dateLimits`
  (dnes až za rok jako při uložení; uložený den mimo zůstává volitelný).
- **Záchranná síť (3.32):** zastaralá funkce PHP se loguje, nehází (`App::handleError`; `Core\ErrorLog` je jediný zapisovatel `chyby.log`;
  testy definují `KALETA_STRICT_DEPRECATIONS`; rotace pod zámkem s novou kontrolou souboru). Žádné mazání při GET – úklid patří do úlohy
  Scheduleru (`trash`, `cleanup`; Stav systému varuje, když `cleanup` neuspěl přes 2 dny – `Scheduler::cleanupStale`). Nová migrace
  musí projít `tools/check-migrations.php`.
- **Bezpečnost 3.31.2:** třídy `ka-…` jsou vyhrazené Kaletě (`Build::CLASS_PATTERN`, `Build::userClasses` i při vykreslení; hlídá unit test háčků
  tříd ve web.js). `/ulohy` běží i v režimu údržby. Automatická aktualizace má tři pokusy (`Updater::RETRY_DELAYS`, `update_attempt` = `verze` nebo
  `verze|pokusy|další`; drží-li zámek jiná instalace, záloha se nedělá a pokus se odloží o `Updater::BUSY_WAIT`). Token a zapnutí 2FA v Můj účet chtějí současné heslo; změna hesla ruší osobní tokeny, pokud formulář nepošle `zrusit_tokeny=0`.
  Každé „současné heslo“ jen přes `Auth::confirmPassword` (stejné počítadlo a zámek jako přihlášení, sezení zůstává); v Uživatelích se vlastní
  e-mail, heslo a reset 2FA ignorují (odkaz na Můj účet) a heslo či reset 2FA jiného účtu chce heslo správce. `Html::safe` zahazuje třídy `ka-…` (`Html::textClasses`).
- **Zálohy 3.31.1:** poslední záloha = `Backup::listLocal()` (nahraná kopie `.enc` se nepočítá); rotace drží 10 místních a zvlášť 10 nahraných kopií
  (`Backup::prunable`), obnova drží soubor vlastní značkou `.hold-<název>.<token>` (`Backup::hold`/`release`, 1 h); neúspěšná kopie mimo server =
  `backup.failed` s textem `RemoteBackup::failureText` (bez hesla, uživatele, e-mailů a cest). Flotila: připomínky certifikátů
  `fleet_certificate_reminders` (14,7), domény `fleet_expiry_reminders` (30,7); zadržený rollout > 3 dny = položka Dnes (`Rollout::heldItem`).
- **Zálohy mimo server** (`Core\RemoteBackup`): záloha databáze i přírůstková kopie `media/` (`syncMedia`, manifest `storage/zalohy/media-kopie.json`)
  na FTPS nebo S3; automatická záloha denně při změně (`ka_protokol`, nové poptávky), jinak týdně. Testy: falešné S3 přes `backup_test_url`.
  Média i soukromé soubory nahrává `copyFiles` (4.0.4): chyba jednoho souboru (výjimka s kódem `FILE_REFUSED`) frontu nezastaví, soubor jde na konec
  a po `COPY_TRIES` pokusech se zkouší jen jednou denně (`GIVEN_UP_PAUSE`) do změny velikosti nebo času (klíč manifestu `nezkopirovano`, starší verze ho ignorují); chyba spojení nebo
  tři odmítnuté soubory po sobě běh ukončí a pokusy se počítají, jen když úložiště přijme zkušební `kaleta-check.tmp`. Stav čte `copyState`.
- **Strop migrací podle verze na disku (4.0.12):** `Migration` spustí jen migrace s číslem nejvýš `KALETA_DB_VERSION` ze `system/bootstrap.php`
  na disku (`.sql` i datové `.php`), takže pozůstatek novějšího vydání po nahrání mezilehlé verze neproběhne; `InterruptedUpdate::finish()` po úplném
  nahrání třetí verze uklidí soubory přerušeného vydání. Zabitý návrat (značka restore-failed) ohlásí `MaintenanceReport` jen přes adresu úloh s `tasks_token`
  (`watch()` + `Alerts::run`, nic jiného), web otevře až při shodě všech souborů. Databáze napřed = řádek Stavu systému `ok` s poctivým textem.
- **Přerušená aktualizace podle souborů na disku (4.0.10):** `InterruptedUpdate` bere verzi webu ze `system/bootstrap.php` na disku
  (`versionIn`, `diskVersion`, rozhodnutí `filesUnfinishedFor`), ne z konstanty `KALETA_VERSION`, kterou může OPcache držet starou – na hostingu
  s `opcache.validate_timestamps=0` tak migrace napůl nahraného vydání nespustí návštěva ani administrace. `Updater::rollBack` po obnově volá
  `opcache_reset()`. Návrat přerušený s novým vydáním na disku se dokončí sám (`resumable`), když je nové vydání zase celé a `udrzba.lock` je pryč.
  Ochrana platí pro aktualizace z 4.0.10 dál.
- **Úlohy na pozadí bez odpovědi předem (4.0.4):** kde `Notifications::answersFirst()` neplatí (mod_php, CGI), má návštěva 2 s místo 8, pošta 2 zprávy
  a `media_sync` běží jen z cronu (`Scheduler::leftToCron`); bez cronu varuje Stav systému a záložka Zálohy (`RemoteBackup::waitsForCron`).
- **Obnova z kopie mimo server (3.57, `Core\OffsiteRestore`):** spojení `RemoteBackup::open()` umí i stáhnout soubor složky (`$get`, nejvýš
  `OffsiteRestore::DOWNLOAD_LIMIT`, cURL `downloadOptions`: velikost, 30 s na spojení, pod 1 kB/s minutu = konec, do `.fetch-<hex>.part`) a vypsat složku
  s velikostmi (`$scan`: '' = kopie databáze `kaleta-…`, `media`/`private` rekurzivně; S3 ListObjectsV2 `parseS3Keys`, FTPS MLSD `parseMlsd` – cURL
  `CURLOPT_CUSTOMREQUEST`, rozšíření FTP `ftp_mlsd`; `walkFolder`, `remotePath`). Nastavení → Zálohy: `remote_list` (seznam `listBackups`, kopie
  jiného webu = jiná značka `s<8 hex>`), `remote_fetch` (`fetchBackup`: jen jméno ze seznamu a `Backup::path`, hlavička `BackupEncryption::inspect`,
  pak běžná obnova `restore_backup` s klíčem, bezpečnostní zálohou a `RestoreLedger`), `remote_files` + `remote_files_next` (`restoreFiles`: stav
  `storage/zalohy/obnova-souboru.json`, dávky 20 s, `data-auto-odeslat`; chybějící soubory jen pod `localTarget` – média přes
  `SiteImport::mediaTarget`/`contentMatches`/`Svg::sanitize`, soukromé jen do `PRIVATE_FOLDERS` dešifrované klíčem webu; existující soubor se nikdy
  nepřepíše – `link()`, nic se nemaže; událost `backup.files_restored`). Další dávka je mezi výjimkami `FreshProof`; MCP nic (obnova přepisuje web).
- **Rozšíření PHP (3.57, `Core\PhpExtensions`):** `KALETA_REQUIRED_EXTENSIONS` / `KALETA_RECOMMENDED_EXTENSIONS` v bootstrapu = jediný seznam pro
  instalátor (`Installer::extensionLabels`), Stav systému (`Health::extensionPurposes`, řádek „Rozšíření PHP verze X“) i aktualizace. `tools/release.php`
  je zapíše do manifestu jako `rozsireni` pod podpis v3 (`podpis3`, `Signature::manifestMessageV3`; v2 beze změny, takže weby do 3.56 ověřují jako dřív);
  bez platného v3 se pole zahodí (`Updater::verified`). `Updater::choose` nenabídne vydání, kterému chybí povinné rozšíření (`vyzaduje_rozsireni`),
  `install()` to zkontroluje v manifestu i v konstantě balíčku před zápisem souboru.
- **Pošta** vždy přes `Core\Mail::send()` (fronta `ka_posta`). **Nahrávání:** obrázky `Core\Images`, přílohy `Core\Files` (whitelist přípon).
- **Čas:** pásmo `time_zone` (`App::applyTimezone()`); databáze drží čas webu (wall time). Nový kód zapisuje přes `Core\Clock` (`now()`, `toDb()`, `fromDb()`, `at('-1 hour')` místo `NOW() - INTERVAL`) – do 4.1 dává totéž co `date()` (návrh `docs/design/4.0-data-model.md` §6). Stav systému hlídá, že PHP, nastavení a relace databáze počítají čas stejně.
- **AI asistent** (`Core\Assistant`): poskytovatel `ai_provider` (anthropic | openai | google | mistral, pevné adresy v `PROVIDERS`),
  uvnitř se pracuje s tvarem Claude API a `call()` ho převádí (`naOpenAi`/`zOpenAi`). V builderu `suggestSection()` (HTML → `HtmlConverter::saveToSite`) a `rewrite()`.
  Klíč `ai_key` je typ `tajne`; odpověď modelu je nedůvěryhodný vstup. Překlad (`Assistant::translate()`) bere od modelu
  jen text úseků, značky z originálu; výsledek je vždy koncept. Adresa API jen konstantou `KALETA_AI_URL` v `config.php`.
- **MCP** (`Mcp\Server`, `Mcp\Tools`, `/mcp`, OAuth nebo token z Můj účet) je hlavní cesta, jak se na Kaletě stavějí weby – co jde v editoru, musí jít i tady:
  stránky (i builder: `stavba_schema` – stručný přehled `Build::overview`, `stavba_z_html`, `stavba_nacti` – `Build::compact`, `stavba_uloz`, `stavba_uprav` –
  dílčí operace `Builder\Edits`, `vloz_sekci`, `publikuj_stavbu`, `nahled_odkaz`), třídy (`seznam_trid`, `uloz_tridy`), design systém, média
  (`nahraj_soubor` přes `Images::saveFile` / `Files::saveFile` / `Gallery::saveSvgContent`), nastavení (`uprav_nastaveni` – jen klíče s příznakem `mcp` v `Settings::DECLARATIONS`,
  validace `Core\SettingsRules::verifyValue`), přesměrování, koš stránek, novinky a kategorie. Vlastní PHP šablony přes MCP nevznikají ani se nemění (od 1.1). Výstup je kompaktní JSON bez výchozích hodnot.
  **Rozhraní je anglické** (od 1.1, `Mcp\Translator`): tools/list, parametry, klíče výsledků, stavy, hlášení a pokyny serveru anglicky (`create_page`,
  `build_from_html`, `save_build`…); `Tools` dál implementuje nástroje česky a `Translator` překládá vstup i výstup. České názvy jsou skryté aliasy
  a chovají se jako dřív – existující napojení se nerozbijí. Datový model builderu (JSON stavby, `stavba_schema`, klíče design systému) se nepřekládá.
  Nový nástroj nebo parametr = záznam v `Translator::TOOLS`, nové hlášení = `MESSAGES`/`MESSAGE_PATTERNS`; hlídá to `tools/unit-tests.php`.
  **Slovník builderu anglicky (od 1.6, `Mcp\Vocabulary`):** stavby, obsah prvků, styly a `builder_schema` jdou přes MCP anglicky (`type`, `content`,
  `style`, `children`, `button`, `mobile`, `primary`…), uložené stavby zůstávají české; na vstupu projde i česká podoba. Nový prvek, pole, vlastnost
  stylu nebo token = záznam ve `Vocabulary` (jinak selže unit test, který převádí všechny sekce knihovny tam a zpět).
  **Parita:** každá akce administrace je v mapě `unit_admin_parity()` v `tools/tests/unit/fixtures.php` – čtení, nástroj MCP, nebo „admin: důvod“.
  **Sady nástrojů (3.36):** každý nástroj z `Catalog::TOOLS` patří aspoň do jedné z `ESSENTIALS`, `WORK`, `MIGRATION`, `FLEET`,
  nebo do `ON_DEMAND` (jen sada all), nikdy do `ON_DEMAND` a zároveň jinam; ESSENTIALS nové nástroje neberou. Každá sada se vejde
  do `Catalog::BUDGETS` (hlídá unit 2550), Fleet se nabízí jen se zapnutým rozšířením (`SET_NEEDS`), nová spojení začínají na essentials.
  Pokyny serveru: `Translator::instructions` + `INSTRUCTION_TASKS`/`INSTRUCTION_FEATURES`. **3.44:** sada Work vypisuje navíc
  `Catalog::WORK_FEATURES` (nástroje nabídek `list_quotes`, `get_quote`, `save_quote`, `mark_quote`) jen se zapnutým rozšířením; rozpočet
  Work se všemi funkcemi 54 000 B, s jedinou z přihlášek a nabídek pod 49 000 B (unit 3960). Blok `quotes` v `INSTRUCTION_FEATURES`
  a prompt `office_day` (Moje práce, poptávky s koncepty odpovědí, připravené nabídky, připomínky; nic se neodešle bez výslovného ano).
- **Koncept vzhledu (od 1.7, `Core\Look`):** design system, změny a mazání existujících tříd a menu jdou do jednoho konceptu (`look_draft`
  v nastavení) – z Vzhledu webu, builderu, editoru menu i MCP (`update_design_system`, `save_classes`, `save_menu`); nová třída platí hned.
  Publikuje `Look::publish` (admin lišta `admin/look_bar`, MCP `publish_look`), předchozí vzhled jde do `ka_look_versions` (20), zpět
  `restore_look_version`. Koncept se vykresluje jen při `Look::activate()`: náhled celého webu (`Preview` cíl `web`, cookie `ka_nahled`,
  `?preview_end=1`) nebo správce v builderu (`?build=koncept`); háčky jsou v `DesignSystem::load`, `Build::css` a `Menu::load`.
  Zápis stavby vrací podepsaný náhled (`Core\Preview`, `?build=koncept&preview_key=`, HMAC `secret_key`, jen jeden cíl, omezená platnost). Nová novinka
  je koncept, nová stránka skrytá; vydat/zveřejnit jen na výslovný pokyn a s právem. **Hranice (bezpečí na prvním místě):** žádný nástroj nesmí zapisovat mimo obsah
  spouštět kód ani dotaz (statickou kontrolu PHP nejde udělat neprůstřelnou, proto MCP žádné PHP šablony nemění).
- **Přihlášení (3.35):** hesla `password_hash`, TOTP, passkeys (`Core\Passkey`) – přihlášení klíčem bez jména a hesla (`Auth::signInWithPasskey`,
  tlačítko i automatické vyplnění, discoverable klíč s ověřením uživatele, neprůhledný `passkey_handle` (vzniká compare-and-swap), limity hesla, jedna odpověď
  pro každé selhání; zámek po chybných heslech platný klíč nikdy neblokuje – přihlášení, druhý krok i potvrzení klíčem ho ukončí, zablokovaný účet zůstává zavřený). Pravidla jen v `Core\SignInPolicy`: účet s klíčem potřebuje po hesle vždy druhý krok (kód z aplikace, klíč, záložní kód);
  „jen klíčem“ (účet `passkey_only`, web `signin_passkey_only`) platí až s funkčním klíčem a po hesle bere jen klíč nebo záložní kód;
  `KALETA_PASSKEY_ONLY_OFF` v `config.php` ho vypne a správce, jehož jediným druhým krokem je klíč (bez aplikace a záložních kódů), pustí samotným
  heslem; každá stránka administrace i Stav systému pak varují (dokumentace `config.sample.php`, README, návod). Klíč nese svého hostitele
  (`ka_uzivatele_klice.rp_id`); pravidla počítají jen klíče hostitele `site_url` (`SignInPolicy::keysForHost`, `Auth::workingKeys`) – po přesunu
  na jiný hostitel heslo a aplikace/záložní kódy, nikdy slepá ulička; nový hostitel v `site_url` chce zaškrtnuté potvrzení a čerstvý důkaz
  (`Settings::signInChangeRefusal`, i vypnutí `signin_passkey_only` a změna `require_2fa`); `site_url` se ukládá bez výchozího portu, tečky a lomítka
  (`normaliseSiteUrl`). Klíče jen na hostiteli `site_url` (`hostMatches`), starší klíč = „jen druhý krok“,
  „Zaregistrovat znovu“. Klíč se počítá jako druhý faktor pro `require_2fa` (i MCP). Obnova: záložní kód, reset v Uživatelích, e-mail mění jen heslo.
  Přidání/odebrání klíče, „jen klíčem“ a „Nové záložní kódy“ (účet s klíčem bez aplikace) chtějí čerstvé potvrzení (`Auth::isFreshlyVerified`
  nebo současné heslo ve formuláři); obnova hesla `Admin\PasswordReset`. Záložní kódy jen přes `Core\BackupCodes` (64 bitů, HMAC se solí
  seznamu, starší seznam sha256 platí dál) a compare-and-swap (`Auth::consumeBackupCode`, `replaceBackupCodes`).
- **Bezpečnost 3.35:** čerstvý důkaz je jeden pojem v `Core\Auth` – zapisuje jen `markVerified(bool $strong)`, jedno okno `VERIFIED_WINDOW`
  (10 min): `verified_at` = každé dokončené přihlášení, správné současné heslo, potvrzení klíčem (`recentlyVerified` – souhlas OAuth s plným
  přístupem; jen-klíčový účet dostane „Potvrdit klíčem“, `confirmWithPasskey`); `strong_at` = jen krok klíčem nebo záložním kódem, nikdy kód
  z aplikace (`isFreshlyVerified`). Každá citlivá změna jde přes `Auth::freshProof($heslo, 'password'|'strong'|'recent')` – jen-klíčový
  účet (`isPasskeyOnly`) heslem nic nepotvrdí, jen silným důkazem nebo „Potvrdit klíčem“ (Můj účet `krok=passkey_confirm*`, formuláře
  Nastavení a Uživatelů na něj míří přes `data-klice`). E-mail jiného účtu i nový správce (úroveň, povýšení, všechny sekce – `Users::elevates`)
  v Uživatelích chtějí důkaz správce. `Catalog::mayFetch`: adresu stahuje jen plné spojení
  (`upload_file` url, nová média `save_collection_items`, `migration_report` a `read_old_page` v `Catalog::NEEDS`, nástroj doplňku s `openWorld`).
  Text zvenku jde do MCP s jedním `Mcp\Untrusted::mark([klíče])` – nový výsledek s textem návštěvníků, uchazečů či cizích webů ho musí nést.
  **3.44:** `Untrusted::TOOLS` vyjmenuje nástroje, jejichž výsledek takový text nese (i text, který mohlo napsat spojení jen na koncepty –
  interní soubory), nástroj novější než 3.44 se zapíše tam nebo do `Untrusted::NONE` (unit 3960); přesun interního souboru do složky
  s širším publikem chce dvoukrokové potvrzení (`Confirmation` režim `widens`) a čtení textu dokumentu přes MCP jde do protokolu změn.
  `PersonalData` bere jen celou adresu (`ofEnquiry`, poznámka sloučení – značka `ka_contact_activities.merged_email`, starší podle znění
  `Contacts::mergeNoteNames` –, žádosti vlastní adresou); mezery všech druhů a velikost písmen nerozhodují (`PersonalData::cleanAddress`). Role bez práva
  vydávat pracuje v Kolekcích jen s koncepty (`Collections::isDraft`, i MCP přes každé spojení) a štítky nepřejmenuje ani nesmaže (`Tags::LIVE_ACTIONS`).

## Import z WordPressu a export

`Modules\Transfer` obsluhuje formuláře, práci dělají `Core\WpFile` (proudové čtení WXR), `Core\WpContent` (čištění obsahu, bloky Gutenbergu),
`Core\WpImport` (zápis) a `Core\ImageDownloader`; `Core\SiteExport` dělá otevřený archiv obsahu.
- Příspěvky → novinky, stránky → stránky (skryté v navigaci), kategorie → kategorie (strom se zplošťuje), štítky → štítky, **přesměrování všech starých adres**
  (hezké i `/?p=123`). Komentáře se nepřenášejí. Účty se nezakládají – novinky patří tomu, kdo importuje.
- Dávky (`WpImport::BATCH`, `SECONDS`) se stavem v `storage/import/`, idempotence přes `ka_import_mapa` (převedené se nepřepisuje).
- **Bezpečnost, která se nesmí rozvolnit** (hlídá `tools/unit-tests.php`): XML s DOCTYPE/entitou se odmítá, `LIBXML_NONET`; obsah projde jen povolovacím seznamem
  značek; `ImageDownloader` jen z domény starého webu, jen veřejné IP, připnuté spojení, limity velikosti a času, SVG nikdy.
- Export vybírá nastavení z povolovacího seznamu `Settings::keysWith('export')`; účty, hesla ani klíče do něj nikdy nepatří. Formát `obsah.json` má verzi
  `SiteExport::FORMAT_VERSION` (3 od 4.0: anglická hlavička s `time_zone` a anglické klíče tabulek, sloupce česky; formát 2 z 1.8–3.61 se dál čte,
  formát 1 z 1.0–1.7 a export z 1.x se odmítne – `ExportFormat`, `SiteImport::refusal`); jeden řádek = jeden záznam.
- **Import exportu Kalety** (1.8, `Core\SiteImport`, Import a export → Import z Kalety, v instalátoru „Začít z exportu“ = prázdný web): jen do prázdného
  webu (`SiteImport::siteContent`), záznamy si nechají svá čísla (žádné přemapování), každý řádek prochází sanitizéry (`Build::sanitize`, `Style`,
  `Menu::sanitize`, `Collections`, `Popups`, `DesignSystem`), nastavení jen z `Settings::keysWith('export')` (bez `site_url`). Kroky: příprava (rozdělení
  `obsah.json` po tabulkách do `storage/import/kaleta-<hash>/`), náhled, data (první dávka = záloha `predimportem` + vyprázdnění obsahu), média
  (`SiteImport::mediaTarget` – jen do `media/`, jen povolené typy, SVG přes `Svg::sanitize`). Dávky posílá formulář s `data-auto-odeslat` (image/admin.js).
- **Ukázkové stránky (3.33, `Core\StarterPages`):** instalátor zapíše otisk každé ukázkové stránky do nastavení `starter_pages`;
  „Začít z exportu“ a import exportu Kalety zapíšou prázdný záznam `{}` (žádné ukázkové stránky, nikdy starší pravidlo). Web z 3.20–3.32
  bez záznamu má starší pravidlo (`legacyRows`), které musí dokázat řádek instalátoru: k-tá nejnižší stránka má k-tý titulek a adresu,
  jedno společné `zmeneno` do 60 s po `potvrzeno` prvního účtu, bez popisu/SEO titulku/obrázku/noindex, bez verzí, překladu, řádku
  v `ka_import_mapa` a importu exportu – v pochybnostech není ukázková. Volba instalace „Prázdný web pro stěhování“ (`web=move`)
  založí jen zástupnou Úvodní stránku a skryté zásady ochrany soukromí. Nedotčená ukázková stránka (bez `zmenil`, bez konceptu
  a překladu, stejný otisk) na adrese importované stránky jde do koše pod adresou `-sample` (`makeRoom`, `retire` – podstránky
  odpojí, `linkParents` je napojí na importovanou) a importovaná stránka převezme adresu; upravená se nikdy nenahrazuje. Stránka
  poznaná jen starším pravidlem (`how` = legacy) se ve výchozím stavu nenahrazuje: v administraci nezaškrtnutá, přes MCP jen
  jmenovitě v `replace_starter_pages`; „Přesunout ukázkové stránky do koše“ zveřejněnou takovou nechá. Ukázková Úvodní se nahradí
  (a `home_page` přepne) jen za viditelnou importovanou – importy přinášejí skryté, takže zůstává a výsledek nese `home_waiting`.
  Volba v náhledu: zaškrtávátka v administraci, MCP `keep_starter_pages` (`["*"]` = všechny), výsledek `starter_pages`/
  `starter_pages_result`. Import WordPressu analyzovaný před 3.33 (bez `cile_stranek`) nenahradí nic.
- **Vnořené adresy (3.33, `Core\ImportPath`):** oba importy drží starou cestu i s rodiči (`target`, `plan`), nadřazenou stránku propojí
  i dodatečně (`linkParents`); přes 120 znaků se zkrátí poslední část (nejméně 20), první část, kterou používá systém, spadne na
  poslední část. Přesměrování jen při změně adresy, změněné adresy ve výsledku (`addresses_changed`, `zmenene_adresy`).
- **Kontrola přesunu a blok Stěhování (3.33):** `MigrationReport` hlásí adresu na nedotčené ukázkové stránce jako chybu `sample_page`
  (stav `sample`), formulář na většině starých stránek jednou jako formulář celého webu (`siteWideForms`), změnu titulku jako
  poznámku a nedostupný starý web otevřeně (`old_site_reachable`). `Core\MoveStatus` skládá blok Stěhování v Auditu webu a MCP
  `site_audit` (`move`) jen z toho, co už vědí importy a poslední kontrola – počty a odkazy, nic nového se neukládá; „nepřestavěné“
  stránky počítá `ImportLayout::pending`.
- **Kontrola přesunu a známé meze (3.56):** výpis novinek, výpis kategorie a štítku (`/novinky/stitek/<seo>` – nově) i úvod bez úvodní
  stránky berou `formular` z publikované obálky `vypis` (`MigrationReport::wrapper`, přímý dotaz na `{casti}`, cache po dávce) a nehlásí
  `fewer_images`; novinka počítá `<img` v textu + `ka_novinky.obrazek` + obrázky obálky `novinka`, `form_missing` u novinek zůstává vypnutý
  (komentářové formuláře). Prompt `migrate_site` má na konci oddílu 9 blok „Known limits of a move“ (co se nestěhuje, co se změní, co
  kontrola neporovná, `dropped`/`errors`/`notes`); SKILL.md pluginu z `tools/build-plugin.php --skills`.
- **Pevné mezery (3.56, `WpContent::noBreakSpaces`):** `allowedHtml` už nemění každé `&nbsp;` na mezeru; průchod DOM po `sanitizeNode`
  a `normalizeRoot` nechá U+00A0 jen mezi dvěma neprázdnými znaky (soused přes vložené značky a–code, `INLINE_TAGS`), vedle mezery, v řadě,
  na kraji bloku, u `<br>` a obrázku, v `<pre>` a v bloku z Wordu (≥ 5 a víc než mezer) z něj je mezera; v atributech mezera jako dřív.
  Uloženo jako `&nbsp;`, druhý průchod nic nemění. Totéž pravidlo bez Word pojistky má `tidy()` v `image/editor.js`. Čtenáři prostého
  textu (`plain_text`, hledání, llms.txt, newsletter) entitu dekódují.
- **Co sanitizér vynechal (3.56, `Builder\Dropped`):** `Build::sanitize` vrací `[$build, $errors, $dropped]`; `Tools::saveBuild` (save_build,
  edit_build, build_from_html, insert_section, restore_build_version) a `save_classes` (`HtmlConverter` `vynechano`) přidají `dropped`
  (`{id, path, field, why, value, class, state}`; `why` = `unknown_key` | `declaration` | `cut` | `replaced` | `html_tags`) a `dropped_more`
  nad 50, jen když něco vypadlo, s `untrusted: ["dropped"]` (`Untrusted::TOOLS`). `field` s předponou (`content.<klíč>`, `conditions.<klíč>`,
  `tag`, `css`) přeloží `Vocabulary::droppedToEnglish`. `errors` beze změny; importy `dropped` zahazují.
- **Widgety starých stránek (3.33, `Builder\HtmlWidgets`):** rozpoznává se obecně podle struktury a významu (ARIA tlačítko
  s `aria-controls` a panel, `role=tab`/`tabpanel`, `<details>`, adresy rámců map a videí, přehrávače kreslené skriptem, počitadla
  v data atributech) – žádný builder nemá vlastní cestu kódu. `WebImport` je vyjme před čištěním (značky `<kaleta-widget>`),
  `HtmlConverter` z nich udělá prvky Formulář, FAQ, Záložky, Video, Mapa, Vložení a Počitadlo; formulář kreslený skriptem = viditelný
  zástupný text. Odkazované soubory do Médií (`files`), starý `<title>` → `seo_titulek`, `og:image` → `obrazek`. Výsledek `kept`
  a `attention` (`pozor` ve stavu drží anglickou šablonu + hodnoty, překládá `WebImport::attentionLines` až při zobrazení).
  Odkazované soubory nejvýš 10 na stránku a 200 souborů / 300 MB na běh importu (`filesLeft`); `<video>`, jehož soubor není
  v Médiích, se vynechá s upozorněním (`localVideosOnly`); pole honeypotu a captchy se do formuláře nepřevádějí (`HtmlWidgets::trapField`);
  `<video>` s autoplay/loop/muted zůstane správci jako Vlastní HTML.
  `build_from_html` používá stejné rozpoznávače. Testy: `tools/fixtures/builder-pages/` (Elementor, Divi, WPBakery, Gutenberg,
  Breakdance, Squarespace, Webflow, Wix).
- **MCP `read_old_page` (3.33, `Core\OldPage`):** stará stránka po sekcích (záhlaví, bloky obsahu, patička) jako vyčištěné HTML
  s pozadím, barvami a písmy a paletou celé stránky, pro přestavbu rozložení. Čte jako `import_website` (`ImageDownloader`,
  robots.txt, rozestup), jen správce s právem importu (`Catalog::NEEDS` – jiné spojení ho ani nevidí); odpověď je nedůvěryhodná
  data (`untrusted`). CSS lineárně (`declarations`, tělo pravidla nad 20 KB se přeskočí), styly a rozestupy sdílí 20 s – pak `partial`.
- **Fronta přestavby (3.33, `Core\ImportLayout`):** import si do `ka_import_mapa` (zdroj `layout`, `cizi_id` = „<ids>:<sha256 stavby>“,
  bez migrace) zapamatuje uloženou stavbu (`remember`, u druhého průchodu WordPressu `replaced`); `pending` = publikovaná stavba se
  stejným otiskem a bez konceptu. Štítek „rozložení zatím nepřestavěné“ a záložka „Nepřestavěné rozložení“ (`status=layout`)
  ve Stránkách, MCP `list_pages` `layout_not_rebuilt`; každá úprava stavby příznak zruší. Otisk přestavěné stránky maže úloha
  `cleanup` (`ImportLayout::prune`, nikdy při GET).
- **Interní soubory** (3.42, `Core\InternalFiles`, migrace 0131): knihovna dokumentů týmu, nikdy veřejná – soubory v `storage/internal-files/`,
  stahování jen akcí administrace (příloha, no-store, nosniff); sekce se přiděluje výslovně, složka pro všechny se sekcí, vybrané role
  nebo oddělení (`audienceMatches`, i pododdělení); tabulky jmenuje jen `Core\InternalFiles` (unit 3550); MCP `list_internal_files`,
  `get_internal_file`, `save_internal_file` na vyžádání, bajty nikdy, spojení jen na koncepty píše koncepty.
- **Hierarchie týmu** (3.42, migrace 0132): `Core\Departments` (API all/ofUser/withChildren/userIn), `Core\Absences` (pevné REASONS,
  nikdy zdravotní údaje); kdo je dnes pryč, tomu `Inbox::record` přidá kopii pro `Absences::standIn` (zástup → nadřízený, jeden krok,
  musí záznam otevřít), `standing_in_for`; poptávky z formuláře oddělení jdou vedoucímu; `Tasks::escalate` po 3 dnech; vlastnictví
  záznamů se nikdy nemění; organigram v Můj účet; `list_colleagues` ho nese.
- **Jedna nepřítomnost (3.49 B):** nepřítomnost účtu (jakýkoli důvod) zavře volné termíny rezervační osoby propojené s účtem
  (`ka_booking_staff.user_id`) – `Booking::calendar` čte `Absences::between` (celé dny v čase webu, nic se nekopíruje), takže
  všechny cesty (prvek, `/_booking/*`, návrh termínů, přijetí návrhu, MCP `booking_availability`) i `book()`; `confirm()` ne.
  Existující rezervace a nabídnuté termíny se nemění: hláška po uložení je spočítá (`Booking::duringAbsence`), detail rezervace
  má štítek „člověk je nepřítomen“; formulář osoby ukazuje nepřítomnosti z účtu (jen dny); „Propojit podle e-mailu“
  (`Booking::linkByEmail`, jen jednoznačná shoda s aktivním účtem). Smazání účtu odpojí jeho rezervační osobu a smaže jeho
  nepřítomnosti (`Booking::forgetAccount`); odkaz na dřív smazaný účet se počítá jako nepropojený a propojení ho opraví.
- **Rezervace v denní práci (4.0.6):** žádost čekající na odpověď má jedinou podmínku `Booking::WAITING` (`waitingCount`, `waiting`)
  pro odznak, obrazovku Rezervace, dlaždici nástěnky, Moji práci (`bookings`) i hlášení flotile. MCP `my_work` ji vrací jako
  `bookings_waiting` – číslo, služba a čas, nikdy jméno zákazníka. Nová rezervace bere `contact=` nebo `enquiry=` (`Bookings::newUrl`):
  jen s právem na danou sekci, nikdy spam ani anonymizovaný záznam; cokoli jiného dá stejný prázdný formulář.
- **Žádost o termín bez odpovědi (4.0.6, rozhodnutí vlastníka):** hodinová úloha `booking_reminders` (`Booking::closeExpired`, i s vypnutými
  připomínkami, 200 na běh) uzavře žádost, jejíž termín i poslední navržený skončily aspoň před 24 hodinami – bez e-mailu zákazníkovi,
  nikdy přes `decline()`. V databázi je `status = declined`, `cancelled_by = expired` (4.0.5 ten stav zná); co se ukazuje a počítá, bere
  `Booking::shownStatus()` / `SHOWN_STATUS` (administrace, časová osa zákazníka, měsíční přehled, výpis osobních údajů), MCP `list_bookings`
  a `get_contact` nechají uložený stav a přidají klíč `expired`. Filtr „odmítnuto“ v administraci uzavřené žádosti nevypisuje. Událost `booking.expired` je jedna na běh (počet a čísla). `propose()` čte stav znovu pod zámkem.
- **Předobjednávky k vyzvednutí (4.1.0, funkce `preorders`, migrace 0149, `Core\Preorders`):** objednávky jídel z kolekce s menu
  (`preorder_collection`, pole s cenou `preorder_price_field`) na čas výdeje v dalších dnech, placené u pultu kartou, QR platbou
  nebo hotově. Prvek **Předobjednávka** (`predobjednavka`, `POST /_preorder`, antispam a CAPTCHA jako formulář); časy výdeje
  z hodin výdeje nebo otevírací doby a zavřených dnů, kapacita jednoho času hlídaná zámkem řádku `ka_preorder_slots`, uzávěrka
  den předem (`preorder_cutoff_time`). Zákazník dostane potvrzení s číslem a odkazem na zrušení (`/_preorder/cancel/<token>`).
  Pracoviště → Předobjednávky: den s tím, co připravit, objednávky podle času, tisk pro kuchyni, stavy Nová / Připravuje se /
  Připraveno, výdej s obaly a skutečně přijatou částkou, Nevyzvednuto, Zrušeno (e-mail zákazníkovi). Hodinová úloha `preorders`
  označí nevyzvednuté a po půlnoci pošle seznam dne kuchyni. Uchování jako poptávky (ode dne výdeje), výpis a výmaz osobních
  údajů. Nastavení jen v administraci (žádné `update_settings`), žádné nástroje MCP. 4.1.1: jídla řadí pod kategorie i skryté
  (přednost má viditelná), bez odkazů; při pozastavení (`preorder_paused`) vidí návštěvník jen text, celý formulář s upozorněním
  správci webu, editor a podepsaný náhled (`Context::$signedPreview`), `place()` odmítá vždy; odeslání z náhledu se vrací do
  náhledu (`Front\Preorder::previewQuery`), nepublikovaný formulář odpoví kódem `preview` a nic neuloží. 4.1.2: omylem zapsaný
  výdej (i „nevyzvednuto“, dokud neskončil čas výdeje) vrátí detail objednávky zpět na Připraveno (`Core\PreorderUndo`, akce `undo`):
  obaly a platba se vymažou, součty dne klesnou, historie drží oba kroky; objednávku s odstraněnými osobními údaji vrátit nejde.
- **Soubory u záznamu (3.49 B, `Core\InternalFileLinks`, migrace 0136):** interní soubor připojený k zákazníkovi, firmě, obchodu
  nebo nabídce (`KINDS`); jedno pravidlo – soubor vidím, sekci záznamu smím otevřít se zapnutou funkcí, záznam existuje (neznámý
  a zakázaný dávají stejné hlášení); box na stránce záznamu (`views/admin/internal_files/box.php`, výběr hledáním) jen se sekcí
  Interní soubory a jen soubory, které divák smí otevřít (nepočítají se ostatní); stránka souboru „Připojeno k“; odkazy jdou při
  smazání souboru či záznamu, anonymizaci kontaktu a nabídky a výmazu osoby (`kept` výmazu), sloučení kontaktů je přesune;
  tabulku jmenuje jen `InternalFileLinks` (unit 4435); MCP `save_internal_file` link/unlink (živá změna, ne pro spojení na koncepty,
  bez deníku; celé volání se ověří před prvním zápisem a odkazy jdou poslední), `get_internal_file` `links`, `list_internal_files`
  `linked_to` (s filtry složky, hledání, štítku a stavu – `InternalFiles::matching`), `get_contact`/`get_quote` `internal_files`.
  Anonymizovaný kontakt či nabídka je pro nový odkaz neexistující záznam; stránka souboru se sekcí vypnutou jmenuje firmu jen tomu,
  kdo má právo sekce (jinak „záznam, který nemůžete otevřít“).
- **Uložené odpovědi, jeden odesílatel, přílohy (3.49 A, migrace 0137):** `Core\SavedReplies` (`ka_saved_replies`, záložka na jazyk,
  nejvýš 30, píší správci a editoři, Poptávky → Uložené odpovědi; paleta jen pro ty, kdo vydávají) s `{{name}}`, `{{topic}}`,
  `{{company}}` (`ReplyMail::fill`, `EnquiryReply::send` plní pro každého odesílatele); formulář odpovědi nabízí jen jazyky zapnuté
  (`SavedReplies::activeLanguages`), jazyk vypnutý později si drží záložku „(vypnuto)“, dokud texty nesmažete; Claude je čte
  v `get_email_signature`, nikdy nepíše. `Core\ReplyMail` = jeden odesílatel odpovědí na poptávky a přihlášky (From web, Reply-To
  člověk, podpis, citace), e-mail nabídky bere `sender()`. `Core\ReplyAttachments`: přílohy vybírá jen člověk v administraci
  (interní soubory, které smí otevřít – hotové, ne SVG – a nahrané), nejvýš 5 souborů a `Mail::MAX_ATTACHMENTS`, nikdy do fronty
  `ka_posta`; skript je změří předem (i soubor nalezený hledáním – `search_json` nese `size`).
- **Odpověď, kterou fronta pošty vzdala (4.0.4):** `Core\ReplyGivenUp::settle` (úloha `mail`) čte události `mail.failed` za kurzorem
  `reply_failed_event`; zvoneček `reply_failed` dostane odesílatel odpovědi na poptávku nebo nabídky, když ji už neotevře, tak odpovědný;
  poptávka se vrátí z vyřízených, jen když po odpovědi nikdo nenapsal poznámku ani nezměnil stav. Starší než dva dny nezvoní.
- **Výběr hledáním (3.49 C, `views/admin/pick.php`):** obyčejný select je hodnota a bez skriptu celé pole; `image/admin.js` nad ním
  combobox (šipky, Enter jen se zvoleným řádkem – s napsaným hledáním formulář neodešle, Escape, živý region), pod dva znaky filtr
  možností, od dvou čtecí adresy `search_json` (kontakty, firmy, otevřené obchody, produkty, hotové interní soubory); formulář
  obchodu, editor nabídky, formulář kontaktu; „Nový zákazník…“ na formuláři obchodu (existující kontakt podle e-mailu se použije).
- **Ctrl+S / ⌘S (4.0.9):** formulář novinky (od 4.7.0 „Save“) a položky kolekce („Save and continue“) – tlačítko má `data-save-shortcut` a `aria-keyshortcuts`;
  `image/admin.js` ho stiskne přes `requestSubmit` jen s fokusem uvnitř toho formuláře a bez otevřeného dialogu, zakázané tlačítko nechá
  prohlížeči a druhý stisk po odeslání (formulář označený jako odeslaný, zrušeno na `pageshow`) nic neudělá.
- **Blok Přílohy nabízí soubory záznamu (3.49):** odpověď na poptávku nabídne soubory připojené k zákazníkovi poptávky, e-mail
  nabídky soubory nabídky – nezaškrtnuté řádky téhož seznamu (`AttachmentBox::data` s `records`, `InternalFileLinks::ofRecords`).
- **Souhrn týmu (3.41, `Core\TeamSummary`):** Moje práce → Souhrn a MCP `team_summary` (sada Work) – jen počty za období pro sekce,
  které člověk smí otevřít; po lidech jen správce, ostatní vlastní řádek a součty (součty pro nesprávce i v měsíčním reportu až od `TeamSummary::MIN_PEOPLE` = 3 lidí s počítanou prací); měsíční report jen součty týmu bez jmen. Karta
  obchodu: dní v etapě (`Deals::stageSince`) a další krok (`Tasks::nextFor`).
- **Bezpečnost 3.41:** odkazy na obnovu hesla a pozvánky končí změnou e-mailu nebo hesla a přihlášením (`PasswordReset::cancel`); pošta
  s odkazem předává `expires`. Každá změna druhého faktoru volá `Auth::newEpoch` (migrace 0130). Kořenový .htaccess drží pravidla Kalety
  v bloku `# BEGIN Kaleta` … `# END Kaleta sha256:` – úprava bloku = nový otisk (hlídá unit test). Zdroj aktualizací jen https (http jen
  na testovací kopii). Odpovědi konzole nesou `site_id` a `ts`. Vložené skripty náhledů přes `Csp::attribute()`, kód správce přes
  `Csp::withNonce()`.
- **Nabídky II a přihlášky II (3.40, migrace 0128 a 0129):** PDF nabídky vlastním `Core\Pdf` (standardní písma, WinAnsi +
  Differences, ToUnicode; bez cizí knihovny), `Front\QuotePdf` ze snapshotu; `/quote/<token>.pdf` a admin akce `pdf` vždy jako příloha,
  bez cache; písmo, které PDF nenakreslí (řečtina, cyrilice, CJK, RTL) = jen tisková stránka; přílohy jen přes `Mail::send(..., $attachments)`.
  Ceník zákazníka (`price_list_id` u kontaktu a firmy), Přijmout/Odmítnout zákazníkem (`quote_customer_decision`, `Front\QuoteDecision`)
  a „poprvé otevřeno“ (`quote_track_opened`) – obojí výchozí vypnuto; cíl `quote:<id>` pro úkoly; sady řádků `Core\QuoteLineSets`.
  Přihlášky: počty `ka_application_counts` (`Core\ApplicationCounts`, nikdy osoba), hromadné zamítnutí, nástěnka pozice, zásoba uchazečů
  `Core\TalentPool` (`/application-consent/<token>`), webhook `webhook_applications` jen číslo a pozice.
- **Flotila 3.39:** Dnes po kontrolách (`Fleet\Health::groups`); přijetí stavu (`Fleet\Acceptances`, `ka_fleet_acceptances`, migrace 0125):
  jedna kontrola jednoho webu, poznámka + poslední den, jen v konzoli; platí do dne nebo do změny stavu; upozornění, připomínky a souhrn
  ho přeskočí; MCP značí `accepted` aditivně. Šest sekcí `Fleet::SECTIONS`, dřívější záložky zůstávají jako pohledy.
- **Bezpečnost 3.39:** tajná nastavení (`Settings::keysWith('secret')`) a TOTP semínka jsou zapečetěná (`kaleta-sealed:`) jen s klíčem
  v config.php – čti a zapisuj přes Settings / `Vault::openSecret`/`sealSecret`; nové pole typu `tajne` má v `Settings::DECLARATIONS` příznak `secret` (unit 3050, 4541).
  Nástroj MCP, který posílá e-mail mimo tým nebo trvale maže, patří do `Mcp\Confirmation::TOOLS` (první volání vrátí kód, druhé nese
  `confirmation`); smoke používá `mcp_call`. Poznámky ze spojení jen na koncepty jsou návrhy (`via`/`access`), nikdy připnuté.
- **Tabulky ani sloupce se nikdy nepřejmenovávají do angličtiny** (rozhodnutí 21.–22. 10. a 10. 11. 2026, ROADMAP „Path to 4.0“);
  `Core\Names` jsou jen anglické aliasy. **Vrstvy kódu** (`docs/design/code-layers.md`, unit 3100): Core neodkazuje na
  Admin/Front/Builder/Fleet/Mcp, Mcp ne na `Admin\Modules`; zmrazený seznam výjimek jen ubývá.
- **Kolekce v ceníku a připravené nabídky** (3.42): libovolná kolekce v ceníku (`quote_price_collections`, `Prices::mapping` – pole kódu,
  jinak adresa položky; pole variant), předvolba Produkty vždy. `linesFromEnquiry` bere i položku stránky poptávky a hodnoty polí
  jmenující produkt. `quote_auto_draft` (výchozí vypnuto) = koncept po odpovědi (`QuoteIntake::afterResponse`), jeden na poptávku, zvonek
  `quote_prepared` bez částky.
- **Košík pro kolekce v ceníku a nabídky v Moje práce** (3.44): `Products::fields($kolekce, $db)` a `basketLines()` berou i kolekci
  napojenou na ceník (`Prices::mappedFields`, čteno jednou za požadavek) – „Přidat do poptávky“ v její šabloně položky, množství
  v košíku, bez Porovnat (žádné parametry); adresa položky bez kódu je její kód. Řádky košíku jen z pole košíku formuláře
  (`Products::basketLabels` z publikované stavby; poptávka bez formuláře webu se čte jako dřív, N163). Nejvýš
  `QuoteIntake::AUTO_DRAFT_DAILY_MAX` připravených konceptů denně, první odmítnutí = jedna událost `quote.auto_draft_limit` (N168 a);
  změna adresy položky s cenou, jejíž adresa je kódem, varuje v administraci i v `save_collection_item` (`price_warning`, N168 b).
  Moje práce a MCP `my_work`: `quotes_drafts` (moje a připravené bez odpovědné osoby), `quotes_waiting` (odeslané týden bez
  rozhodnutí), `quotes_expiring` (platnost do 7 dní) – číslo a titulek, nikdy částka (`Quotes::forMyWork`). Obchody: filtr
  „Bez dalšího kroku“ (`next=none`, MCP `list_deals` `next_step`).
- **Zkopírovat jako novou nabídku (3.55, `Quotes::duplicate`, admin akce `duplicate`):** stránka s výběrem zákazníka (předvybraný
  zákazník zdroje), postaveno na `save()`. Stejný zákazník: blok zákazníka, titulek, slevy, režim DPH a ručně zadané ceny (při stejném
  ceníku); jiný zákazník: blok z `customerFrom()`, bez titulku a slev, výchozí DPH, řádky přeceněné ceníkem nového zákazníka
  (`QuoteLineSets::stored()/inputs()`), volný řádek v jiné měně bez ceny. Nikdy se nekopíruje `enquiry_id`, `deal_id`, `revision_of`,
  vlastník, platnost, číslo ani token; mrtvé produkty se vynechají s varováním; historie `duplicated`. MCP: `get_quote` + `save_quote`.
- **Interní ceník a nabídky (3.38, migrace 0123):** `Core\Money` (jen celá čísla), `Core\Prices`, `Core\Quotes`, `Core\QuoteDelivery`;
  rozšíření a sekce `quotes` (přidělují se výslovně), oblast `prices_edit`. Ceny jen v `ka_prices`, nikdy v položce; pět tabulek smí
  jmenovat jen třídy z povolovacího seznamu (unit 2800). Číslo nabídky vzniká při prvním odeslání nebo Dokončení, počitadlo po rocích.
  Dokument zákazníka `/quote/<token>` (`Front\QuotePage`, HMAC, uložen jen sha256, nikdy v cache, robots Disallow); odeslání jen přes
  `QuoteDelivery::send` (SMTP, vlastní adresa zákazníka). Protokol změn, zvonky ani reporty nikdy nenesou částky. MCP nástroje nabídek
  a cen jsou na vyžádání; `mark_quote` bere `decline_reason` (`reason` je ochranný argument serveru). `send_quote` odmítne adresu, kterou zapsalo
  spojení Clauda (`ka_contacts.email_by_agent_at`, migrace 0124) nebo importovaná poptávka; odkaz na nabídku je náhodný a znovu se ukáže
  jen v relaci, která ho vytvořila. **3.44:** cena od Clauda pod ceníkem je sleva pod stejným stropem `quote_max_discount`
  (`QuoteLines::impliedDiscount`), nižší sazbu DPH ani nabídku bez DPH od plátce Claude nenastaví; spojení jen na koncepty mění jen koncepty
  svého uživatele; změnu e-mailu zákazníka zapíše historie (`customer_email`, `via` mcp) a dialog Odeslat varuje (`Quotes::emailByClaude`);
  e-mail nabídky i obnovy souhlasu v Přihláškách nese `expires`, stažení odkazu, smazání a anonymizace vyprázdní čekající kopii (`Mail::withdraw`).
- **Stránky záznamů (3.37):** poptávka, obchod a zákazník mají jednu šablonu (lišta `.zaznam-lista`: zpět, stav, jedna hlavní
  akce, vedlejší, Další; `.zaznam` = hlavní sloupec + boční panely, na telefonu jeden sloupec). Poptávka má jeden formulář Vyřízení
  (`actionTriage`; třídění se stane osobním jen při změně). Karty na nástěnce skládají fázi a Přesunout za ⋯ jen pro myš.
- **Kolegové a podpisy (3.37, migrace 0122):** `ka_uzivatele.phone` + `pozice` (Můj účet, Uživatelé); Můj účet → Kolegové
  (`Core\Colleagues`, jen aktivní účty, nikdy v heartbeatu ani reportu); podpis každého je `Builder\UserSignature::forUser` – záznam
  v Týmu, jinak záložní z účtu a údajů o firmě (šablona `email_signature_template`), vzniká při každém čtení; nese ho
  `EnquiryReply::signature`, MCP `get_email_signature` bez kolekce a `list_colleagues` (sada Work).
- **Přesun z libovolného builderu (3.36):** `read_old_page` s `format: semantic` (`Core\SemanticHtml`) vrací sekce staré stránky
  jako čisté HTML pro `build_from_html`, widgety ve tvarech převodníku, `widgets` u sekce; nic podle konkrétního builderu.
  Fronta rozvržení: `ImportLayout::markRebuilt` (Stránky „Layout done“, hromadně `rebuilt`) a MCP `layout_queue` (`old_url` je jen nápověda).
- **Export stránky** (`kaleta-stranka` verze 2) nese sdílené třídy a komponenty (`Builder\PagePackage`); import doplní chybějící třídy (existující
  nepřepíše) a komponenty, stejnou komponentu (název, vlastnosti, stavba bez id) použije znovu.
- **Návod ke kanceláři (3.45, `Admin\Guide::CHAPTERS`, `Admin\GuidePage`, `admin.php?action=guide`):** kapitola pro Moji práci a tým,
  Zákazníky, Obchody, Nabídky a interní ceny, Žádosti o místo, Interní soubory a Konzoli webů – krátké kroky a „dobré vědět“, texty
  přes `t()` ve slovnících administrace. Odkaz „Jak s tím pracovat“ těchto sekcí otevře kapitolu ve stejné záložce
  (`Guide::forScreen` vrací relativní adresu), kapitola s článkem na webu (`online`) na něj odkáže. Rejstřík i paleta ukazují jen
  kapitoly sekcí, které člověk smí otevřít. Rychlé akce palety jsou v `Admin\Palette` (sekce, jen pro správce, POST – „Nová nabídka“
  odejde formulářem s tokenem z `data-csrf`). `update_settings` bere i anglické hodnoty (`Mcp\Translator::SETTING_VALUES`: dark,
  allow/block, without/with, none/built_in/external; ano/ne i yes/on), uloží a vrátí české.
- **Dluhy a měření (3.50):** každé nastavení je deklarované jednou – `Settings::DECLARATIONS` vedle `DEFAULTS` (záložka, typ formuláře
  a příznaky `secret`, `export`, `mcp`, `per_language`, `lazy`; čte se přes `Settings::fields()`, `keysWith()`, `claudeMaySet()`); dřívější
  zrcadla `Vault::SECRET_SETTINGS`, `SiteExport::SETTINGS`, `Settings::PER_LANGUAGE` a `LAZY` jsou od 4.0 pryč (unit 4541). `Html::safe` má povolovací seznam prvků: neznámý prvek se rozbalí a jeho text zůstane
  (`src`/`poster` jen u médií, `href` jen u `a`/`area`). Import webu: stránka, na které dvakrát skončí dávka bez postupu, se přeskočí a vyjmenuje;
  kontejner s víc než `HtmlWidgets::MAX_TRIGGERS` spouštěči zůstane textem; stará adresa, kterou tu už něco používá, nedostane
  přesměrování (`WpImport::redirectRefusal`). Konzole Flotily má ke každé kontrole stránku opravy jen ke čtení
  (`fleet&action=fix&check=<id>`, `Fleet\Checks::HELP`: co kontrola znamená, jak ji opravit, weby, které neprošly).
