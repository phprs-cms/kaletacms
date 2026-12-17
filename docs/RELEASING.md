# Vydávání Kalety a podpisové klíče

Instalace Kalety přijmou aktualizaci jen tehdy, když ji podepsal vydavatel. Bezpečnostní vydání se při výchozím nastavení
instalují **sama, bez kliknutí správce** – podpisový klíč je proto nejcitlivější věc v celém projektu. Tenhle dokument říká,
kde klíče leží, jak se vydává a co dělat, když se klíč ztratí nebo unikne.

## Dva klíče

| klíč | soubor (soukromý) | kde má ležet | k čemu |
| --- | --- | --- | --- |
| **provozní** | `tools/klice/vydavatel.key` | počítač vydavatele + šifrovaná záloha | podepisuje každé vydání |
| **záložní** | `tools/klice/zalozni.key` | **jen offline** – správce hesel a druhá kopie na papíře nebo USB mimo počítač | nepoužívá se; slouží k výměně provozního klíče |

Veřejné protějšky jsou v `system/aktualizace.pub` (na řádek jeden, za klíčem volitelný popis, řádky s `#` jsou poznámky).
Podpis platí, když sedí na **kterýkoli** z nich (`Core\Signature`). Soubor je součást balíčku, takže ho každá aktualizace přepíše –
tím se nové klíče dostanou do instalací a odvolané z nich zmizí.

Podepisuje se řetězec `verze|sha256 balíčku|bezne nebo bezpecnostni` a zvlášť seznam souborů jádra (`system/soubory.json`).
Příznak bezpečnostního vydání je tedy krytý podpisem: kdo by ovládl jen web s manifestem, nemůže běžné vydání prohlásit
za bezpečnostní a vynutit jeho automatickou instalaci. Od 3.9 nese manifest navíc **podpis v2** přes všechna pole, podle
kterých web jedná – i kanál a `min_php` (viz [Podpis manifestu v2](#podpis-manifestu-v2-39)).

Soukromé klíče **nikdy** nepatří do gitu (hlídá `.gitignore`), do balíčku ani do cloudové synchronizace. Pozor: pokud složka
projektu leží v synchronizované složce (iCloud Drive, Dropbox), synchronizuje se i `tools/klice/` – přesuňte klíče jinam
a do `tools/klice/` dejte jen symbolický odkaz, nebo klíč předávejte proměnnou prostředí `KALETA_KLIC`.

## Před prvním veřejným vydáním (1.0)

- [x] Repozitář `phprs-cms/kaletacms` na GitHubu, veřejný od vydání 1.0 (rozhodnutí vlastníka).
- [x] Git identita KaletaCMS <info@kaletacms.com>, historie přepsaná, první push.
- [x] Provozní i záložní klíč vygenerované (24. 9. 2026, id 3c68e740 a 1b2b7bea) v `~/.kaleta-klice` mimo iCloud (`tools/klice` je na ně odkaz), `system/aktualizace.pub` commitnutý. **Záložní klíč uložit do správce hesel a z disku smazat.**
- [ ] Web kaletacms.com běží a vystavuje `aktualizace.json`; v `.github/workflows/denni-kontrola.yml` zapnuté kontroly (`if: false` pryč).
- [x] V `SECURITY.md` kontakt info@kaletacms.com, na GitHubu zapnuté soukromé hlášení (Security → Private vulnerability reporting).
- [x] V `README.md` (anglicky) a `README.cs.md` odstraněná věta „před vydáním 1.0 … nepoužívejte na produkčních webech“.
- [x] Kandidát `1.0.0-rc1` nainstalovaný na kaletacms.com (Blueboard, Apache, PHP 8.4): instalace, HTTPS, 2FA a přihlašovací klíče ověřené.
- [ ] Ověřit na nginx a cron (`/tasks`, starší `/ulohy`) na skutečném hostingu.

## Založení záložního klíče (jednou, před prvním veřejným vydáním)

```bash
php tools/release.php --novy-klic=zalozni
```

1. Soubor `tools/klice/zalozni.key` uložte do správce hesel a druhou kopii mimo počítač. Pak ho z disku smažte.
2. `system/aktualizace.pub` (přibyl řádek) commitněte. Instalace záložní klíč poznají od prvního vydání, které ho obsahuje –
   proto to udělejte **před** prvním veřejným vydáním, ať ho mají všechny.

## Běžné vydání

Všechno, co jde na GitHub a s vydáním do instalací, je **anglicky**: commit, tag, poznámky k vydání (`gh release edit --notes`)
i popis změn `--zmena` (správci ho vidí v administraci u nabídky aktualizace).


0. Pusťte `tools/test.sh`, `tools/test-english.sh`, `tools/test-browser.sh` a `tools/test-migrations.sh` (aktualizace databáze z v3.61.0, dna 4.x, a odmítnutá databáze 3.60.0; Kontrola ji na tagu pouští taky).
   U úklidového vydání navíc obě brány níže (*Brány úklidového vydání*).
1. V `system/bootstrap.php` zvyšte `KALETA_VERSION` a stejnou verzi zapište do `docs/server.json` a `integrations/claude-plugin/.claude-plugin/plugin.json`
   (od 3.56 `tools/release.php` bez `--package` vydání se starší verzí v nich odmítne), změnu commitněte, označte tagem `vX.Y.Z` a pushněte. Tag spustí
   Kontrolu (`kontrola.yml`: kouřový test na všech PHP, `test-migrations` z v3.61.0 a `test-update` na MySQL i MariaDB, i s `FAIL_MIGRATION=1` – selhaná migrace musí aktualizaci vrátit – a s `REFUSAL=1` z v3.15.0, v3.31.1 a v3.60.0 – starší aktualizátor 4.x nenainstaluje); workflow Vydání na ni od 3.59 čeká
   (`workflow_run`), testy znovu nepouští a koncept vydání založí, **jen když Kontrola stejného commitu tagu prošla** – jinak selže a koncept nevznikne.
   Po opravě nového běhu Kontroly (Re-run) se koncept založí sám; ručně Actions → Vydání → Run workflow s tagem (i to jen po úspěšné Kontrole).
2. `php tools/release.php X.Y.Z --url=https://github.com/phprs-cms/kaletacms/releases/download/vX.Y.Z/kaleta-X.Y.Z.zip --zmena="…" [--bezpecnostni]`
   Pak podepsaný balíček vyzkoušejte jako aktualizaci předchozího vydání (`PACKAGE=dist/kaleta-X.Y.Z.zip tools/test-update.sh`)
   i posledního 3.x (totéž s `FROM=v3.61.0`; ten začíná hlavní aktualizací přes `aktualizace-4.json`, ručně a se zálohou napřed; starší `FROM` je jen `REFUSAL=1`) – starý web
   ověří skutečný podpis, nainstaluje a projde administraci i web.
3. Každé vydání 4.x, i beta, se zveřejňuje jako **Latest**, nikdy jako pre-release, a nese **tři soubory**: balíček, `aktualizace-4.json`
   (weby 4.x a nabídka 4.0 na 3.x) a `aktualizace.json` (weby 3.x – viz [The 3.x manifest](#the-3x-manifest-every-4x-release-carries-40-rel-4)).
   Příkazy vypíše i `release.php`:

       gh release upload vX.Y.Z dist/kaleta-X.Y.Z.zip dist/aktualizace-4.json dist/aktualizace.json --clobber
       php tools/check-channel.php --release=vX.Y.Z
       gh release edit vX.Y.Z --draft=false --latest

   `aktualizace.json` už na konceptu leží (přiložilo ho workflow Vydání), proto `--clobber`. Kontrola uprostřed ověří koncept:
   tři soubory a nic navíc, podpisy, že manifest patří k balíčku tohoto tagu, a že manifest 3.x je ten z repozitáře.
4. Víc nic: `https://kaletacms.com/aktualizace.json` a `https://kaletacms.com/aktualizace-4.json` jsou na webu projektu pevná
   přesměrování (Kaleta → Přesměrování, 302) na `https://github.com/phprs-cms/kaletacms/releases/latest/download/` a stejné
   jméno souboru; nikdy se nepřepisují na jiný cíl a instalace si novou verzi najdou samy. Ani jeden z těch souborů proto ve
   `www` webu projektu **nesmí ležet** – server by ho podal místo přesměrování. Po zveřejnění se sama spustí Denní kontrola
   (kanál a web zvenku); musí projít.
5. Na kaletacms.com ověřte, že se aktualizace nabídne a nainstaluje.
6. Na kaletacms.com přidejte vydání do kolekce **Releases** (stránka `/changelog`), anglicky: přes Clauda
   `uloz_polozku_kolekce` s `kolekce: "releases"`, název „Kaleta X.Y.Z“ a poli `version`, `released` („25 September 2026“),
   `kind` (First / Feature / Fix / Security release), `summary`, `changes` (HTML seznam), `notes` (odkaz na vydání na GitHubu)
   a `number` (X·10000 + Y·100 + Z, podle něj se řadí), `zobrazit: true`.

`--bezpecnostni` používejte jen pro skutečné bezpečnostní opravy: taková vydání se instalují sama a správci dostanou e-mail.
Předběžnou verzi (`4.0.0-beta.2`) s ním `release.php` odmítne.

### Brány úklidového vydání (3.59, TESTS-13)

Vydání, které jen uklízí (přesun kódu, mazání mrtvého kódu, sjednocení bez změny chování – řada 3.59 až 3.61 a cesta k 4.0),
musí dokázat, že se pro web ani pro Clauda nic nezměnilo. **Každé úklidové vydání: `render-golden` říká „Identical“ a
bajtové porovnání `mcp-record` projde.** Úmyslná změna vykreslení nebo odpovědí MCP do úklidového vydání nepatří; když přijde
v běžném vydání, rozdíl se popíše v changelogu.

- **Vykreslení webu** – `tools/render-golden.php --against vX.Y.Z` (předchozí vydání): naklonuje tag, nainstaluje každý
  startovací web (česky a firemní i anglicky) s každou předvolbou kolekce, vykreslí každou sekci knihovny a každou stránku,
  novinku a položku, pak totéž s tímto stromem a vypíše každý rozdíl. Musí skončit řádkem `Identical: N renders`. Potřebuje
  MySQL jako `tools/test.sh` (proměnné `DB_*`, databáze `kaleta_render_golden`, kterou si sám vytvoří a smaže, port 8098).
  Totéž bez vlastní databáze: Actions → **Render comparison** → Run workflow (`.github/workflows/render-golden.yml`, prázdný
  vstup = nejnovější tag `v*` před commitem). Záznam se do repozitáře neukládá – bere se vždy z tagu, takže úmyslná změna
  vykreslení v běžném vydání bránu dalšího úklidu nerozbije.
- **Odpovědi MCP** – `tools/contracts/mcp-record/` je oficiální brána MCP: celé odpovědi `tools/list` pro každou sadu nástrojů
  a každý přístup spojení a dvě odpovědi `find_tools`, bajt po bajtu tak, jak je web posílá. Kouřový test 4360 (součást
  `tools/test.sh`, tedy i Kontroly) je nahraje znovu na testovacím webu a porovná `cmp`. Soubory záznamu se při úklidu nemění;
  rozdíl znamená, že úklid změnil, co klient MCP vidí.

**Nejstarší podporované PHP** je `KALETA_MIN_PHP` v `system/bootstrap.php` (od 3.7 **8.3**). `tools/release.php` ho zapíše
do manifestu jako `min_php`; web na starším PHP takové vydání nenabídne (v administraci i ve Stavu systému napíše, jaké PHP
potřebuje), nenainstaluje ho na pozadí ani na pokyn konzole webů a ruční instalaci odmítne. Manifest bez `min_php` platí
jako vydání pro PHP 8.4 (tak tomu bylo do 3.6). Zvýšit minimum znamená změnit spolu `KALETA_MIN_PHP`, `phpVersion`
v `phpstan.neon.dist`, matici PHP v `.github/workflows/kontrola.yml` a `denni-kontrola.yml` a řádky požadavků v README
a v příručce (souhlas hlídá `tools/unit-tests.php`) – a předem ověřit, že weby, které se mají aktualizovat, na novém PHP běží.
Na PHP 8.3 dodává HTML5 DOM z PHP 8.4 (`Dom\HTMLDocument`) složka `system/compat` (vlastní parser `Kaleta\Compat\Html5Parser`);
na 8.4+ se nenačítá.
PHP 8.3 s JIT po funkcích na horké čítače (`opcache.jit = 1235`, výchozí v setup-php) po čase spadne na stránkách builderu
(chyba enginu 8.3, bisekce vede na `Builder/Build.php` jako celek); výchozí `tracing`, `function` i 8.4 projdou. CI proto
spouští 8.3 s `opcache.jit=tracing` a `Health::riskyJit()` hlásí ten režim ve Stavu systému.

Podepisujte **lokálně**, ne v GitHub Actions. V CI by klíčem mohl podepisovat každý, kdo smí měnit workflow, a bezpečnost
všech instalací by stála na zabezpečení jednoho účtu. CI sestavuje a testuje; podpis je jeden příkaz na počítači vydavatele.

## Kanály vydání: Latest a Stable (3.8, rozhodnutí D3)

Web si v *Nastavení → Zálohy a aktualizace* volí kanál (nastavení `update_channel`):

- **Latest** (`latest`, výchozí pro každý existující i nový web) čte `aktualizace.json` – každý týden nová minor verze.
- **Stable** (`stable`) čte druhý podepsaný manifest **vedle něj**, `aktualizace-stable.json`: stejný klíč, stejný formát,
  navíc `"kanal": "stable"`. Vydavatel ho mění jen dvakrát: **bezpečnostní záplata stabilní řady** (patch z udržovací větve)
  a **vědomé povýšení** na novější minor (zhruba jednou za měsíc, až se minor osvědčí na Latest).

Jak to funguje (`Core\Updater`):

- Adresa stabilního manifestu je vždy „dvojče“ adresy `aktualizace.json` (`Updater::stableUrl`): pro web projektu
  `https://kaletacms.com/aktualizace-stable.json`, pro vlastní zdroj (zrcadlo) soubor vedle jeho `aktualizace.json`.
  Vlastní zdroj s jiným názvem souboru stabilní dvojče nemá – web se jím řídí dál, ať zvolí jakýkoli kanál (`custom`).
  Nastavení `update_url` se přepnutím kanálu nikdy nemění.
- Výběr verze je jedna čistá funkce `Updater::choose()` (jednotkové testy): nabídne se **jen novější** verze, než web
  běží; vydání pro novější PHP se nenabídne (`min_php`, 3.7). Na kanálu Stable musí manifest říkat `"kanal": "stable"` –
  když na stabilní adrese omylem leží manifest Latest (špatné přesměrování), web nenabídne ani nenainstaluje nic a řekne proč.
  Pole `kanal` a `min_php` jsou od 3.9 podepsaná (podpis v2, N38-3 a N37-4): kdo ovládne stabilní adresu, už nemůže pravé
  vydání Latest přeznačit na Stable. Weby do 3.8 čtou jen podpis v1 a tohle riziko pro ně zůstává (přijaté v 3.8).
- **Web napřed před stabilní řadou** (přepnul z Latest, když běžel na novější minor): žádný downgrade. Nic se nenabízí,
  dokud stabilní řada jeho verzi nepředežene; administrace, Stav systému (řádek *Kanál aktualizací*, varování) i MCP
  `get_health` (`update.ahead_of_stable`) to říkají. Bezpečnostní opravy k němu do té doby dorazí jen na Latest.
- Automatická instalace (úloha `updates`) se nemění: sama instaluje jen vydání s příznakem `bezpecnostni` (krytým podpisem)
  nebo verzi povolenou konzolí webů. Povýšení stabilního kanálu bez příznaku tedy správce instaluje tlačítkem; web, který
  povýšení vynechal, dostane novou řadu s její první bezpečnostní záplatou.
- Kanál ukazují: administrace (karty Nejnovější/Stabilní), Stav systému, měsíční zpráva (řádek *Verze Kalety*), MCP
  `site_info` (`update_channel`) a `get_health` (`update`), heartbeat konzole webů (`update_channel`).
- `tools/check-channel.php` (i denní kontrola) ověří oba manifesty: podpis v1, v2 i v3 (od 3.57.0), balíček, klíče, `"kanal"` a že Stable
  není napřed před Latest. Dokud stabilní manifest neexistuje (404), kontroluje se jen Latest.

### Kde stabilní manifest leží

Stejně jako Latest: `https://kaletacms.com/aktualizace-stable.json` je na webu projektu **přesměrování 302** (Kaleta →
Přesměrování) na `https://github.com/phprs-cms/kaletacms/releases/download/stable-channel/aktualizace-stable.json`.
`stable-channel` je jedno pevné vydání na GitHubu (pre-release, nikdy „latest“), které nese **jen** tenhle soubor;
zveřejnění = `gh release upload stable-channel dist/aktualizace-stable.json --clobber`. Adresa `releases/latest/download/`
použít nejde: „latest“ se každý týden posune na nové vydání, které soubor nemá.

Tag `stable-channel` musí ukazovat na **první commit repozitáře**, ne na `main`: `tools/test-update.sh` i workflow berou
předchozí vydání z `git describe --tags`, a tag na novějším commitu by ho přebil. Workflow Vydání zakládá koncept jen pro
tag `vX.Y.Z` (po jeho úspěšné Kontrole).

### Bezpečnostní záplata stabilní řady (např. 3.8 → 3.8.1)

Každá stabilní řada má udržovací větev `stable-X.Y` z tagu, který je ve stabilním manifestu.

1. `git switch stable-3.8`, oprava přes `git cherry-pick` z `main`, `KALETA_VERSION = '3.8.1'` (další volný patch řady),
   commit, tag `v3.8.1`, push větve i tagu. Testy jako u běžného vydání.
2. `php tools/release.php 3.8.1 --channel=stable --bezpecnostni --url=https://github.com/phprs-cms/kaletacms/releases/download/v3.8.1/kaleta-3.8.1.zip --zmena="Security fix: …"`
   – zapíše `dist/aktualizace-stable.json` (Latest manifest se nemění). **Udržovací větev starší než 3.9** (`stable-3.8`)
   má `release.php` bez podpisu v2: manifest pak podepište znovu nástrojem z `main` – `git switch main` a
   `php tools/release.php 3.8.1 --channel=stable --bezpecnostni --package=dist/kaleta-3.8.1.zip --url=… --zmena="…"`
   (`dist/` git nesleduje, balíček zůstane; nic se nestaví, jen se podepíše manifest v1 + v2). Bez toho by denní kontrola
   selhala a weby od 3.9 na kanálu Stable by manifest odmítly. Balíček vyzkoušejte jako aktualizaci:
   `PACKAGE=dist/kaleta-3.8.1.zip MANIFEST=dist/aktualizace-stable.json FROM=v3.8.0 tools/test-update.sh`.
3. `gh release upload v3.8.1 dist/kaleta-3.8.1.zip` a vydání zveřejněte **bez** označení latest:
   `gh release edit v3.8.1 --draft=false --latest=false`. **Pozor:** kdyby se v3.8.1 stalo „latest“, přesměrování
   `aktualizace.json` i `aktualizace-4.json` (`releases/latest/download/…`) by vedla na vydání bez manifestů a weby 3.x i 4.x
   by hlásily chybu. Platí pro každé vydání 3.x: Latest je vždy vydání 4.x. Náprava: `gh release edit <poslední tag 4.x> --latest`.
4. `gh release upload stable-channel dist/aktualizace-stable.json --clobber`, pak `php tools/check-channel.php`.
5. Stejnou opravu vydejte i na Latest jako běžnou bezpečnostní záplatu z `main` (např. 3.10.1 `--bezpecnostni`).
   Je-li stabilní řada zrovna stejná minor jako Latest, stačí jeden balíček: vydat ho na Latest a pak ho podepsat i pro
   Stable (`--channel=stable --package=dist/kaleta-X.Y.Z.zip`, viz povýšení).

### Povýšení stabilního kanálu na novější minor

1. Vyberte minor, který běží na Latest aspoň dva týdny bez regresí, a jeho poslední patch (např. `v3.10.2`).
2. Balíček ze skutečného vydání (stejný soubor = stejný otisk): `gh release download v3.10.2 -p kaleta-3.10.2.zip -D dist`.
3. `php tools/release.php 3.10.2 --channel=stable --package=dist/kaleta-3.10.2.zip --url=https://github.com/phprs-cms/kaletacms/releases/download/v3.10.2/kaleta-3.10.2.zip --zmena="Stable channel moves to 3.10: …"`
   – nic nestaví, jen podepíše manifest pro existující balíček. Odmítne verzi, která stabilní kanál sama nezná (před 3.8).
4. `gh release upload stable-channel dist/aktualizace-stable.json --clobber`, `php tools/check-channel.php`.
5. `git branch stable-3.10 v3.10.2 && git push origin stable-3.10`; větev `stable-3.8` už nedostává opravy.

### První stabilní manifest

Doporučená první stabilní řada je **3.8**: je to první vydání, které kanál samo zná – web na Stable, který by nainstaloval
starší vydání (3.7), by kanál zapomněl a četl zase Latest (`release.php` takové vydání na Stable odmítne). Zveřejněte ho,
až 3.8 poběží na Latest bez regresí a vyjde 3.9:

1. Jednou: `gh release create stable-channel --prerelease --latest=false --target "$(git rev-list --max-parents=0 HEAD)" --title "Stable update channel" --notes "Holds aktualizace-stable.json, the manifest of the Stable update channel. Not a release."`
2. `gh release download v3.8.N -p kaleta-3.8.N.zip -D dist` (poslední patch 3.8) a
   `php tools/release.php 3.8.N --channel=stable --package=dist/kaleta-3.8.N.zip --url=https://github.com/phprs-cms/kaletacms/releases/download/v3.8.N/kaleta-3.8.N.zip --zmena="First release of the Stable channel"`
3. `gh release upload stable-channel dist/aktualizace-stable.json --clobber`
4. Na kaletacms.com: Přesměrování `/aktualizace-stable.json` → 302 →
   `https://github.com/phprs-cms/kaletacms/releases/download/stable-channel/aktualizace-stable.json`
5. `php tools/check-channel.php` – musí vypsat obě verze; `git branch stable-3.8 v3.8.N && git push origin stable-3.8`.
6. Na zkušebním webu přepněte kanál na Stabilní a ověřte nabídku (a že web na 3.9 hlásí „napřed před stabilní řadou“).

## Podpis manifestu v2 (3.9)

Manifest (`aktualizace.json` i `aktualizace-stable.json`) nese od 3.9 **dva podpisy** stejným klíčem:

- `podpis` (v1, beze změny od 1.0): řetězec `verze|sha256|bezne nebo bezpecnostni`. Instalované verze 1.0–3.8 čtou jen
  tenhle a každá verze (4.x také) ho ověřuje při instalaci, proto zůstává v každém manifestu, i v `aktualizace-4.json`.
- `podpis2` (v2): přes všechna pole, podle kterých web jedná – `verze`, `vydano`, `url`, `sha256`, `min_php`,
  `bezpecnostni`, `kanal`, `klic` a `zmeny` (`Core\Signature::MANIFEST_FIELDS`). Podepisuje se hlavička
  `kaleta-manifest-v2\n` a pak pro každé pole v tomhle pořadí řádek `jméno=<délka v bajtech>:<hodnota>\n`; hodnota je ta,
  kterou web čte (chybějící text = prázdný, příznak `true`/`false`, otisk malými písmeny, každá změna seznamu
  `<délka>:<text>`). Díky délkám nemůže žádná hodnota „přetéct“ do jiného pole. Platí jen klíč uvedený v `klic`.
  Starší weby pole `podpis2` neznají a přeskočí ho.
- `podpis3` (v3, od 3.57): přes stejné řádky jako v2 pod hlavičkou `kaleta-manifest-v3\n` a navíc řádek `rozsireni` –
  rozšíření PHP, která vydání potřebuje a používá (`Core\Signature::manifestMessageV3`). `tools/release.php` je čte
  z `system/bootstrap.php` balíčku a podepíše je do každého manifestu od 3.57.0. Web od 3.57 seznam pod platným v3 použije,
  bez v3 seznam zahodí (instalace stejně ověří konstantu v balíčku); v3, který nad čitelným seznamem neplatí, manifest
  odmítne. Seznam, který tahle verze přečíst neumí (nový klíč nebo jméno z pozdějšího vydání), se zahodí, neodmítne.
  `tools/check-channel.php` (i denní kontrola) chce platný `podpis3` u každého manifestu verze 3.57.0 a novější.
- `podpis4` (v4, od 4.0.14): přes stejné řádky jako v2 pod hlavičkou `kaleta-manifest-v4\n` a navíc řádek `geocoding`
  (`true`/`false`, `Core\Signature::manifestMessageV4`) – vypínač hledání poloh z adres (OpenStreetMap Nominatim).
  `tools/release.php` ho podepíše do každého manifestu Kalety 4 (`false`, dokud je v repozitáři `tools/channel/geocoding-off`).
  Web od 4.0.14 pole pod platným v4 použije; bez v4 pole zahodí a nastavení nechá, jak bylo; v4, který nad čitelným polem
  neplatí, manifest odmítne; v4, který přečíst neumí (pole není `true`/`false`), zahodí. `tools/check-channel.php` chce
  platný `podpis4` u každého manifestu 4.x verze 4.0.14 a novější, vypíše stav a porovná ho se souborem `tools/channel/geocoding-off`;
  dokud ten soubor existuje, chce pole `geocoding` u každého manifestu 4.x bez ohledu na verzi.

Web od 3.9 manifest ověří hned po stažení, dřív než cokoli nabídne (`Core\Updater::verified`). Od 4.0 platí jen body 1
a 4: manifest bez `podpis2` (i starší verze) nebo bez platného `min_php` odmítne. Body 2–3 popisují weby 3.9–3.61:

1. **Manifest s `podpis2`**: podpis musí platit. Neplatí-li, web manifest odmítne – nic nenabídne, nic nenainstaluje
   a v administraci napíše proč.
2. **Manifest bez `podpis2` s verzí 3.9.0 a novější**: odmítne ho – podpis v2 někdo odstranil, aby ho obešel.
3. **Manifest bez `podpis2` se starší verzí** (vydání před 3.9, staré zrcadlo): čte se jako dřív podle v1, jen jeho
   nepodepsaný `kanal` se zahodí – na kanálu Stable takový manifest nic nenabídne. Nepodepsané `min_php` rozhoduje jen
   o tom, co se nabídne; instalace před zápisem prvního souboru ověří PHP, které potřebuje **sám balíček**
   (`KALETA_MIN_PHP` v jeho `system/bootstrap.php`, krytý podepsaným otiskem). Web od 3.9 starší verzi stejně nedostane
   (nabízí se jen novější), takže v praxi jedná jen podle manifestů s platným v2.
4. Podpis v1 se při instalaci ověřuje dál jako dřív (v obou případech).

Co to znamená pro vydavatele:

- `tools/release.php` od 3.9 zapisuje oba podpisy sám (`Core\Signature::signManifest`). **Běžné vydání se nemění.**
- Podepsaný manifest **nikdy neupravujte ručně** – ani `url`, ani řádek změn. Podpis v2 by přestal platit a weby od 3.9
  by ho odmítly. Spusťte `release.php` znovu.
- Stabilní manifest a každý manifest verze 3.9.0+ musí mít platný v2 – hlídá to `tools/check-channel.php` (i denní
  kontrola). Záplatu stabilní řady z větve starší než 3.9 proto podepište nástrojem z `main` (viz
  [Bezpečnostní záplata stabilní řady](#bezpečnostní-záplata-stabilní-řady-např-38--381)).
- Vlastní zdroj aktualizací (zrcadlo) musí manifest podávat beze změny: `url` je podepsaná, takže zrcadlo, které ji
  přepíše na svůj server, weby od 3.9 neaktualizuje (balíček musí ležet na adrese z podepsaného manifestu).
- `PACKAGE=dist/kaleta-X.Y.Z.zip tools/test-update.sh` nejdřív ověří oba podpisy manifestu. Test pak přesměruje `url`
  na svůj místní kanál; vydání, které samo kontroluje v2 (od 3.9), proto dostane v2 podepsaný znovu dočasným klíčem
  (v1 zůstává vydavatele a web ho ověří). `TRUST_KEY=<veřejný klíč>` zkouší balíček podepsaný dočasným klíčem (suchý
  běh `release.php` s `KALETA_KLIC`).

### Freshness and pre-releases (3.10, audit N39-7 and N39-8)

A site from 3.10 on remembers, per update source **and channel** (key `<address>#<kanal>`), the newest manifest with
a valid v2 signature it received: its version and its signed release date `vydano` (setting `update_seen`). Before
anything is compared or remembered, the signed channel must fit the address (N310-1): the stable address accepts only
`"kanal": "stable"`, the latest address never `"stable"`; a custom source without a stable twin takes both. A manifest
of the other channel is an error ("the source answered with the other channel's release"), never "up to date". A
manifest that is older is refused as a **stale manifest** – the admin and System status say so instead of "up to date",
and nothing is offered or installed from it (`Core\Updater::admit`, `isStale`):

- the signed `vydano` (YYYY-MM-DD, written by `release.php`) decides first: an earlier date is stale;
- on the same date the version decides: a lower version is stale (3.9.1 and 3.9.2 came out on the same day);
- a later date wins even with a lower version – a deliberate re-signing by the publisher is accepted;
- a manifest without `podpis2` after one with it is stale (it comes from before 3.9; its date is not signed) – 4.0
  refuses such a manifest outright;
- a version lower than the installed one is never offered, as before.

What it means for the publisher:

- **Never publish an older manifest again to "pull" a release.** Sites that saw the newer one call it stale. Publish a
  fixed, higher patch instead (or, if you must, re-sign the older package today with `--package`: the newer date wins).
- **Re-sign at least every 60 days.** System status on every site warns when the newest update information it has is
  older than `Core\Updater::FRESHNESS_DAYS` (60 days: two missed stable cycles or eight missed weekly releases). Weekly
  releases refresh `aktualizace.json` anyway; the **stable manifest** may sit still longer. `tools/check-channel.php`
  (and the daily check) fails 14 days before that limit, so you get two weeks' notice. Re-signing changes nothing but
  the date: `php tools/release.php X.Y.Z [--channel=stable] --package=dist/kaleta-X.Y.Z.zip --url=… --zmena="…"` with the
  same version, URL, flags and change lines as the published manifest, then upload it as usual. Since 4.0 the weekly
  releases refresh only `aktualizace-4.json`; `aktualizace.json` (3.x) has to be re-signed by hand, see
  [The 3.x manifest](#the-3x-manifest-every-4x-release-carries-40-rel-4).
- There is deliberately **no hard expiry** in the manifest: the keys are offline with the publisher, nothing re-signs
  automatically, and an expired manifest would stop the very update that fixes the problem. Sites only warn.
- `check-channel.php` requires a valid signed `vydano` on every manifest with `podpis2`, not in the future.
- **A date in the future is never remembered** (more than 2 days after the site's today, `FUTURE_DAYS`, N310-3): the
  manifest is still offered, and System status reports the date (a wrong clock at the signing machine or on the server).
  Otherwise one typo like `2099-12-31` would make every later release look stale.
- **Recovery** when a site refuses the genuine manifest as stale (a bad date remembered before 3.10's fix, a test
  manifest, a restored backup): Settings → Backups and updates → **Forget remembered update information** (admin only,
  logged in the change log). The next check accepts any manifest the publisher signed. Without the admin: clear the
  setting `update_seen` in `ka_nastaveni`.
- Every manifest needs signature v2, pre-releases included (4.0 refuses one without it; 3.9–3.61 compared only the
  numeric X.Y.Z with 3.9.0). Never publish a manifest without v2.

## Major versions: their own manifest (3.15, the bridge to 4.0)

Owner's decision of 13 October 2026: an older site never jumps straight to a major version. 3.15 is the first release
that reads the next major's manifest and shows the offer; 4.0 itself installs over – and rolls back to – only the final
3.x release, 3.61 (a major is installed only from the newest release of the site's own line, `Updater::majorBlocker`
since 3.15, and the roadmap of 3.59 makes 3.61 the last 3.x). So every major line has **its own manifest** next to
`aktualizace.json` (`Core\Updater::manifestFile`):

| Line | Latest | Stable | Read by |
|---|---|---|---|
| 3.x | `aktualizace.json` | `aktualizace-stable.json` | every site; **stays on the last 3.x release for good** |
| 4.x | `aktualizace-4.json` | `aktualizace-4-stable.json` | 3.15 and later (as "the next major"), 4.x (as its own line) |

- Sites before 3.15 read only `aktualizace.json`. Because it never offers 4.x, they first update within 3.x – in one
  step to the newest 3.x release (3.61 once it is out) – and that release shows them 4.0. A site on 3.15–3.60 sees the
  4.0 offer but is told to install the newest 3.x first. **Never put a 4.x release into `aktualizace.json`**: an old
  site would install it like any minor.
- `tools/release.php` picks the file from the version: `X.Y.Z` with X ≥ 4 is written to `dist/aktualizace-X.json` (with
  `--channel=stable` to `dist/aktualizace-X-stable.json`). A version `X.0.0` with X ≥ 4, and its pre-releases
  (`4.0.0-beta.1`), needs `--major` as a confirmation, and `--major` with a 3.x version stops – a typo cannot send a major to the regular channel or the other way round.
  Same keys, same format, signatures v1 and v2, `"kanal": "latest"`:

      php tools/release.php 4.0.0 --major --url=https://github.com/phprs-cms/kaletacms/releases/download/v4.0.0/kaleta-4.0.0.zip \
          --zmena="Installs only over the final 3.x release" --zmena="…"

  Publish it as Latest with its three assets (*Běžné vydání*, steps 3 and 4): both names on the project website are fixed
  302 redirects to `releases/latest/download/` and are never repointed. The package of a major carries legacy copies of removed classes only from the final release of the
  previous major onwards (`Updater::legacyTags`) – that release installs it and still loads them in the same request. The change lines are what 3.15 shows under "read what changes" – write them for the owner.
- **What 3.15 does with it** (`Core\Updater`, `new Updater($settings, major: true)`): the address is the twin of the
  configured source (`…/aktualizace.json` → `…/aktualizace-4.json`, `Updater::lineUrl`; a custom source with another file
  name has none). It is checked with the regular check (background job `updates`), remembered 12 hours in
  `update_major_cache` – also when it answers 404, which is the normal state until 4.0 is out – and verified like any
  manifest (v2, freshness per address and channel). Settings → Backups and updates shows "Kaleta 4.0 is available – read
  what changes, back up, then update" with the change lines; System status shows the same (the "Ready for 4.0" checks
  were removed in 3.39 with the rejected table renames); MCP `get_health` says `update.major_available`.
- **Never installed by itself.** Not by the background job (even with `"bezpecnostni": true` and automatic updates on),
  not by the fleet console. Only Settings → Backups and updates → *Back up and update to 4.0.0* installs it, after the
  administrator ticks "I have read what changes", only when the site runs the newest release of
  its own line, and always after a fresh database backup (`predaktualizaci`). The package goes through the same checks as
  any update (hash, signature, PHP of the package, the site asked afterwards, files restored on failure).
- **Defence in depth:** the regular update offers and installs only a release of the site's own major version
  (`Updater::choose`, `install`) – a 4.x manifest served at `aktualizace.json` by mistake offers nothing on 3.15 and is
  refused with a message. The next-major update installs only the next major.
- The daily check (`tools/check-channel.php`) fails when `aktualizace.json` offers a major version above 3, and checks
  `aktualizace-4.json` (signature v2 required, its own major only, `"kanal": "latest"`). A 404 of a line the running code
  belongs to is an error (since 4.0); a 404 of the next major means not published yet, and a missing
  `aktualizace-4-stable.json` is only a note – the Stable channel moves to 4.x later, when the owner decides.
- **Keep re-signing `aktualizace.json` after 4.0** (freshness, 60 days): 3.15 sites warn when the update information of
  their line gets old. How: the next section.

### The 3.x manifest every 4.x release carries (4.0, REL-4)

Both addresses of the project website lead to the assets of the release marked Latest, and that is always a 4.x release.
A 4.x release without `aktualizace.json` would take the update source away from every 3.x site, one without
`aktualizace-4.json` from every 4.x site. The repository therefore keeps the signed manifest of the newest 3.x release as
**`tools/channel/aktualizace.json`** – the published file, byte for byte, never edited and never encoded again:

- `tools/release.php` checks it before it builds a 4.x release (signatures v1, v2 and v3, the 3.x line, the date, and that
  it is the file published now) and copies it to `dist/aktualizace.json`. While the published and the committed file
  differ, the release is refused: it would publish an older manifest, which sites refuse as stale. `--offline` skips only
  the comparison with the published file (a dry run).
- Kontrola (the guards job) runs `php tools/check-channel.php --copy` on every push; Vydání then attaches the file to the
  draft of a 4.x tag.
- The daily check requires Latest to be a 4.x release with all three assets and the published `aktualizace.json` to be the
  committed file. It also runs right after a release is published, edited or deleted.

**Re-sign it at least every 46 days** (`FRESHNESS_DAYS` less two weeks; after that Kontrola and the daily check fail). From
an up-to-date `main` (`git pull` first), with the version, URL, flags and change lines of the committed manifest –
`release.php` refuses a version older than the committed one, because 3.x sites would no longer be offered the newer patch:

1. `gh release download v3.61.N -p kaleta-3.61.N.zip -D dist` and
   `php tools/release.php 3.61.N --package=dist/kaleta-3.61.N.zip --url=… --zmena="…"` – it writes the new manifest to
   `tools/channel/aktualizace.json` too.
2. Commit that file to `main` and take it over into every live 4.x maintenance branch (below).
3. `gh release upload <the Latest 4.x tag> tools/channel/aktualizace.json --clobber`. The address answers 404 for a few
   seconds meanwhile; a site that asks just then tries again an hour later.
4. `php tools/check-channel.php`.

**Every 4.x maintenance branch has its own copy** (`stable-4.0`, cut from a 4.x tag), and Kontrola checks the copy of the
commit it runs on. After each re-sign and each 3.61.N patch, in every such branch that still gets fixes:

    git switch stable-4.0 && git pull && git fetch origin main
    git restore --source=origin/main tools/channel/aktualizace.json
    git commit -m "The re-signed 3.x manifest" tools/channel/aktualizace.json && git push

A guards job that fails there on *The 3.x update manifest* means exactly this – nothing needs signing on the branch. Do it
before tagging a patch: without a passed Kontrola of the tag, Vydání makes no draft. Vydání attaches the file to the draft of
such a patch too; it does no harm there, because sites read only the assets of Latest and the patch is published with
`--latest=false`. The branches `3.x` and `stable-3.*` have neither the file nor the check.

### The 3.x maintenance branch (3.61, NEW-7)

3.61 is the last 3.x minor. Sites that cannot move to 4.x yet (a host on an older PHP, `min_php`) stay on it, so its
security fixes are built on a branch of their own, **`3.x`**, once 4.0.0 is out:

1. **Create it once, after the tag `v4.0.0`** (the owner, not a script): from the newest 3.61 tag,
   `git branch 3.x v3.61.0 && git push origin 3.x` (or `v3.61.N` when a patch came out before 4.0). `main` carries 4.x
   from then on; the two are never merged into each other.
2. **A fix** is made on `main` first when 4.x needs it too and cherry-picked into `3.x` (`git cherry-pick -x`); a fix only
   for 3.x is a pull request into `3.x`. It ships as `3.61.N` from a checkout of `3.x`, into the 3.x manifest
   (`aktualizace.json`, never `--major`), with `--bezpecnostni` for a security fix:
   `php tools/release.php 3.61.N --url=… --zmena="Security fix: …" --bezpecnostni`. Publish it in this order:
   1. `gh release upload v3.61.N dist/kaleta-3.61.N.zip`, then `gh release edit v3.61.N --draft=false --latest=false` –
      **never Latest** (both update addresses would break).
   2. On `main`: `cp dist/aktualizace.json tools/channel/aktualizace.json` (the file `release.php` of the branch wrote;
      git does not track `dist/`) and commit it; then take it over into every live 4.x maintenance branch (above).
   3. `gh release upload <the Latest 4.x tag> tools/channel/aktualizace.json --clobber` – from now on 3.x sites see the patch.
   4. `php tools/check-channel.php`. Do not leave this one out: GitHub runs a release event with the workflow files of the
      tag, and the branch `3.x` does not have the release trigger of the daily check – only the nightly run would notice.

   The next 4.x release carries the new manifest by itself. Re-signing `aktualizace.json` for freshness (above) uses the
   newest `3.61.N`.
3. **CI** is the existing `.github/workflows/kontrola.yml`: it runs on `push` and `pull_request` of every branch (it has
   no branch filter), so `3.x` and pull requests into it get the same jobs as `main`. If a branch filter is ever added,
   list `3.x` under both `push` and `pull_request`. The weekly `schedule` run and the daily check run only from the
   default branch – after a PHP release, push to `3.x` (or re-run its last workflow) to test it.
4. **No new migration on 3.x.** `tools/check-migrations.php` (the guards job) refuses, for any 3.x version above
   `FROZEN_3X_RELEASE` (`v3.61.0`), a migration numbered above the highest one that tag shipped – 3.x and 4.x would
   otherwise give one number to two different changes, and a site updating 3.61.N → 4.x would skip or repeat one. A fix
   that seems to need a schema change is written to work with the 3.61 schema, or is left to 4.x. The check reads the
   tag, so the clone needs the tags (CI checks out with `fetch-depth: 0`); without the tag it fails rather than passing.

### Update prompt (3.15)

There is no support window for older releases: security fixes land only in the newest one. When a newer release of the
site's line has been available for 14 days (`Updater::BEHIND_DAYS`; counted from the first time the site saw it or from
its signed release date, whichever is earlier – setting `update_behind_since`), the dashboard shows a quiet warning with
an *Update* button among the other warnings, instead of the one-line notice. No e-mail is sent for it (only security
releases are e-mailed, as before).

### Switching geocoding off (4.0.14)

Every manifest of Kaleta 4 from 4.0.14 on states `"geocoding": true|false` under its own signature `podpis4`
(`Signature::manifestMessageV4`; sites before 4.0.14 ignore both and verify v2 and v3 as before). The state is the committed
file `tools/channel/geocoding-off`: while it exists, `tools/release.php` signs `false`, otherwise `true` – so a routine release
can never switch geocoding back on by accident, and `tools/check-channel.php` reports a published manifest that disagrees with it
(while the file exists, also any 4.x manifest that states nothing – e.g. a Stable file signed by an older `release.php`).

The OpenStreetMap Foundation may ask a project to stop sending requests to Nominatim. Then:

1. Sign **both** own-line manifests of the current release again with `--geocoding-off` (it creates `tools/channel/geocoding-off`;
   commit it): `php tools/release.php 4.0.14 --package=dist/kaleta-4.0.14.zip --url=… --zmena="…" --geocoding-off` for
   `aktualizace-4.json`, and the same with `--channel=stable` for `aktualizace-4-stable.json` once Stable is on 4.x. Publish them as usual.
2. Give the "off" manifest a later `vydano` than the last "on" one (sign it the next day if the "on" one is from today): sites
   accept a manifest of the same version and date again, so a same-day replay of the morning's "on" copy would undo it.

Every site on 4.0.14 or newer reads it at its next update check (within about 12 hours, `Core\Updater::geocodingState`,
setting `geocoding_off`): the Positions screen and `geocode_collection_items` then refuse to send anything and say why;
positions already found stay. An added or altered field never counts (an altered one refuses the whole manifest), a stripped
one says nothing, and a failed check leaves the setting as it was. A statement counts only when its manifest is not older
than the newest one the site has seen from that source on either channel, so an older Stable "on" served from a custom source
that carries both channels does not undo a newer Latest "off". **Which sites it does not reach:** a site whose update
check fails (outbound requests blocked, a custom `update_url` that is not kept up to date) and a 4.x site on the Stable
channel while `aktualizace-4-stable.json` is not published (`NO_STABLE`) keep the setting they had; the switch is not
"fail-closed", because that would stop geocoding on every site that legitimately has no update source. To switch geocoding
back on, delete `tools/channel/geocoding-off` and sign the manifests again.

## Plánovaná výměna provozního klíče

1. Starý `tools/klice/vydavatel.key` přesuňte do archivu (nemažte ho, dokud výměna neproběhne).
2. `php tools/release.php --novy-klic=provozni` – do `system/aktualizace.pub` přibude nový řádek. Starý řádek zatím ponechte.
3. Vydejte verzi podepsanou **starým** klíčem (dočasně ho vraťte na místo, nebo použijte `KALETA_KLIC`). Přinese instalacím nový klíč.
4. V dalším vydání, už podepsaném novým klíčem, starý řádek z `system/aktualizace.pub` odstraňte.

## Ztráta provozního klíče

1. Vyzvedněte záložní klíč a uložte ho jako `tools/klice/zalozni.key`.
2. `php tools/release.php --novy-klic=provozni`, ztracený klíč z `system/aktualizace.pub` odstraňte.
3. `php tools/release.php X.Y.Z --klic=zalozni --url=…` – vydání podepsané záložním klíčem přinese nový provozní.
4. Záložní klíč vraťte offline. Další vydání už podepisuje nový provozní klíč.

## Únik provozního klíče (nebo jen podezření)

Postup je stejný jako při ztrátě, jen **hned** a vydání označte `--bezpecnostni`, aby se instalovalo samo. Dokud instalace
aktualizaci nepřijmou, kompromitovanému klíči věří – útočník ale k útoku potřebuje ještě ovládnout `kaletacms.com/aktualizace.json`.
Proto zároveň změňte přístupy k hostingu webu a ke GitHubu a uživatele informujte.

Unikne-li **záložní** klíč, založte nový (`--novy-klic=zalozni` po přesunutí starého souboru), starý řádek odstraňte a vydejte
verzi podepsanou provozním klíčem.

## Když přijdete o oba klíče

Automatická cesta pak neexistuje. Instalace jde aktualizovat ručně (nahrát soubory přes FTP), a první ručně nahraná verze
přinese nový `system/aktualizace.pub`. Proto záložní klíč zálohujte na dvou nezávislých místech.

## Denní kontrola a bezpečnostní záplaty (1.0.x)

Každou noc běží `.github/workflows/denni-kontrola.yml`. **Nic nevydává ani nepodepisuje** – podpisový klíč zůstává mimo GitHub –
jen včas řekne, že je potřeba jednat:

| kontrola | co odhalí |
| --- | --- |
| **Kanál aktualizací** (`tools/check-channel.php`) | `aktualizace.json` na kaletacms.com není podepsaný naším klíčem, balíček neodpovídá otisku nebo nese cizí veřejný klíč, vydání Latest nenese všechny tři soubory nebo manifest 3.x není ten z `tools/channel` – tedy podvržení nebo poškození toho, co si instalace stahují |
| **Testy** na podporovaných verzích PHP a na připravované (`nightly`, smí selhat) | změnu v PHP, která systém rozbije, dřív než dorazí na hostingy |
| **Statická analýza** (Semgrep s denně čerstvými pravidly, Gitleaks) | nově popsané zranitelné vzory v našem kódu; nálezy jdou do *Security → Code scanning*, kam vidí jen správci – záznam běhu je záměrně tichý, protože je u veřejného repozitáře veřejný |
| **Web a demo zvenku** | chybějící bezpečnostní hlavičky, otevřený `config.php`, `system/`, `storage/`, `.git/` |

Když něco selže, založí se (nebo oživí) úkol „Denní kontrola selhala“ s odkazem na běh a GitHub pošle e-mail.
Spustit ji jde i ručně: *Actions → Denní kontrola → Run workflow*.

### Od nálezu k záplatě

1. **Posoudit** (do 3 pracovních dnů, viz `SECURITY.md`): je to skutečná zranitelnost? Koho se týká? Dá se zneužít bez přihlášení?
   Planý nález v Code scanning zavřít s důvodem, ať se nevrací.
2. **Neřešit veřejně.** Založit *Security → Advisories → New draft* (soukromé); oprava vzniká v soukromé větvi, kterou k oznámení GitHub nabídne.
   Hlášení od lidí chodí stejnou cestou (*Report a vulnerability*).
3. **Opravit a otestovat** – `tools/test.sh`, k chybě přidat test, který by ji příště chytil.
4. **Vydat záplatu** z udržované řady: číslo `1.0.x`, a pokud jde o bezpečnost, s příznakem, který ji instalacím nainstaluje samu:
   `php tools/release.php 1.0.x --url=… --zmena="Bezpečnostní oprava: …" --bezpecnostni`
   Podpis je lokální; potom vydání na GitHubu se všemi soubory (viz Běžné vydání; záplata 3.x viz The 3.x maintenance branch).
5. **Ověřit** na demu, že se záplata nainstalovala sama, a ručně pustit Denní kontrolu – musí projít kanál aktualizací.
6. **Zveřejnit oznámení** (advisory) s popisem, zasaženými verzemi a poděkováním nálezci.

Po vydání 1.0.0 se opravy dělají na `main` a přenášejí do větve `1.0` (`git cherry-pick`), ze které se vydávají verze 1.0.x;
nové funkce jdou jen do `main` a vyjdou jako 1.1. Od 3.8 dostává bezpečnostní záplaty nejnovější minor (Latest, z `main`)
a stabilní řada (Stable, z větve `stable-X.Y`) – postup v části *Kanály vydání*.
