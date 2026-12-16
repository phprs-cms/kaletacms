// Kaleta browser steps 0590 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.13: the ready-made "Store map" section – inserted from Add → Sections, bound to the
// site's Branches collection, then on the published page: the side panel beside the map at 1280 px, the map first in one
// column on a phone, the cards in the dark scheme and the keyboard path with a visible focus ring. The build: unit 6720, smoke 6670.
export default async (t) => {
  const { BASE, browser, page, sql, watch, step, visit, canvas, builderReady, builderSaved, SHOTS, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code} Kaleta\\Core\\PageCache::clear();`], { cwd: WEB_DIR, encoding: 'utf8' });
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  // the section binds to the oldest Branches collection: the ones earlier steps left step aside for this file (put back at the end)
  const earlier = sql("SELECT IFNULL(GROUP_CONCAT(idk), '') FROM ka_kolekce WHERE preset = 'branches'").trim();
  const cleanUp = () => {
    php(`$db->run("DELETE FROM {stranky} WHERE seo_link = 'b590-map'");
      foreach ($db->all("SELECT idk FROM {kolekce} WHERE nazev = 'Branches 590'") as $r) { Kaleta\\Builder\\Collections::delete($db, (int) $r["idk"]); }`);
    if (earlier !== '') { sql(`UPDATE ka_kolekce SET preset = 'branches' WHERE idk IN (${earlier})`); }
    php('');
  };
  cleanUp();
  if (earlier !== '') { sql(`UPDATE ka_kolekce SET preset = '' WHERE idk IN (${earlier})`); }
  // three stores in two regions (one without a location) and a page with one section to insert after
  const pageId = php(`$idk = Kaleta\\Builder\\Presets::createWithPage($app, "branches", "Branches 590", false)[0];
    foreach ([["Brno 590", "brno-590", "49.1951, 16.6068", "South Moravia"], ["Prague 590", "prague-590", "50.0813, 14.4275", "Capital"], ["Zlin 590", "zlin-590", "", "Zlin Region"]] as $i => [$name, $seo, $at, $region]) {
      $db->insert("kolekce_polozky", ["idk" => $idk, "nazev" => $name, "seo_link" => $seo, "data" => json_encode(["address" => "Main square " . ($i + 1), "location" => $at, "region" => $region]), "poradi" => $i, "zobrazit" => 1, "jazyk" => "", "datum" => date("Y-m-d H:i:s")]);
    }
    $build = Kaleta\\Builder\\Build::toJson(Kaleta\\Builder\\Build::sanitize(["v" => 1, "deti" => [Kaleta\\Builder\\Build::fresh("sekce", [], [["znacka" => "h1"] + Kaleta\\Builder\\Build::fresh("nadpis", ["text" => "Our stores 590"])])]])[0]);
    echo $db->insert("stranky", ["seo_link" => "b590-map", "titulek" => "Our stores 590", "text" => "", "v_menu" => 0, "zobrazit" => 1, "jazyk" => "", "stavba" => $build]);`).trim();
  const grouped = php('echo isset(Kaleta\\Builder\\Elements\\CollectionList::properties()["skupina_pole"]) ? 1 : 0;').trim() === '1';

  try {
    await step('4.0.13 Store map: Add → Sections → "Store map" inserts the map with the side panel and the stores of the Branches collection', async () => {
      await visit(`/admin.php?module=pages&action=builder&id=${pageId}`);
      await builderReady();
      await canvas().locator('section').first().click({ position: { x: 5, y: 5 } });
      await page.locator('.st-zalozky [role="tab"]').first().click();
      await page.locator('.st-knihovna button', { hasText: 'Store map' }).first().click();
      await builderSaved();
      const map = canvas().locator('section').nth(1);
      await map.locator('.ka-pobocky--panel').waitFor({ timeout: 10000 });
      must(await map.locator('h2', { hasText: 'Where to find us' }).count() === 1, 'the section has no h2 "Where to find us"');
      must(await map.getByText('Prague 590').count() >= 2, 'the stores of the Branches collection are not in the locator and the list below it');
      const draft = sql(`SELECT stavba_koncept FROM ka_stranky WHERE ids = ${pageId}`);
      must((draft.match(/"kolekce":"branches-590"/g) || []).length === 2, 'the locator and the list are not both bound to branches-590');
      // published as the builder does it, so the next steps see the page as a visitor
      php(`Kaleta\\Builder\\Publisher::page($app, $db->one("SELECT * FROM {stranky} WHERE ids = ?", [${pageId}]));`);
    });

    await step('4.0.13 Store map at 1280 px: the side panel left of the map with "Show map", the stores below grouped by region', async () => {
      const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'en-GB' });
      const p = await ctx.newPage(); watch(p);
      await p.route('https://tile.openstreetmap.org/**', (r) => r.abort());
      try {
        await p.goto(`${BASE}/b590-map`, { waitUntil: 'networkidle' });
        if (await p.locator('#cookies-lista:not([hidden])').count()) { await p.locator('#cookies-lista [data-cookies="nic"]').click(); }
        const panel = await p.locator('.ka-pobocky-panel').boundingBox();
        const map = await p.locator('.ka-pobocky-mapa').boundingBox();
        must(panel && map && panel.x + panel.width <= map.x + 1 && Math.abs(panel.y - map.y) < 40, `the panel is not left of the map: ${JSON.stringify([panel, map])}`);
        must(await p.locator('.ka-pobocky-mapa button[data-mapa]').isVisible(), 'no "Show map" button in the map box');
        // the list below: the section's text after the locator's own
        const order = await p.evaluate(() => {
          const loc = document.querySelector('.ka-pobocky'); const all = loc.parentElement.textContent;
          const text = all.slice(all.indexOf(loc.textContent) + loc.textContent.length);
          return ['Prague 590', 'Brno 590', 'Zlin 590'].map((n) => text.indexOf(n));
        });
        must(order.every((i) => i >= 0) && order[0] < order[1] && order[1] < order[2], `the list below is not sorted by region (Capital, South Moravia, Zlin Region): ${order}`);
        if (grouped) { // the grouped Collection list of 4.0.13 (lane A)
          const headings = await p.evaluate(() => [...document.querySelector('.ka-pobocky').parentElement.querySelectorAll('h3')].map((h) => h.textContent.trim()));
          must(JSON.stringify(headings) === JSON.stringify(['Capital', 'South Moravia', 'Zlin Region']), `the region headings: ${headings}`);
        }
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/590-store-map-1280.png`, fullPage: true }); }
      } finally { await ctx.close(); }
    });

    await step('4.0.13 Store map at 375 px in the dark scheme: one column with the map first, the list scrolls, the cards on the dark surface', async () => {
      const ctx = await browser.newContext({ viewport: { width: 375, height: 812 }, locale: 'en-GB', colorScheme: 'dark', isMobile: true, hasTouch: true });
      const p = await ctx.newPage(); watch(p);
      await p.route('https://tile.openstreetmap.org/**', (r) => r.abort());
      try {
        await p.goto(`${BASE}/b590-map`, { waitUntil: 'networkidle' });
        const panel = await p.locator('.ka-pobocky-panel').boundingBox();
        const map = await p.locator('.ka-pobocky-mapa').boundingBox();
        must(panel && map && map.y + map.height <= panel.y + 1 && Math.abs(panel.x - map.x) < 2, `the map is not above the panel in one column: ${JSON.stringify([panel, map])}`);
        const list = await p.locator('.ka-pobocky-panel .ka-pobocky-seznam').evaluate((ul) => ({ maxHeight: getComputedStyle(ul).maxHeight, overflow: getComputedStyle(ul).overflowY }));
        must(list.maxHeight !== 'none' && list.overflow === 'auto', `the panel list does not scroll on a phone: ${JSON.stringify(list)}`);
        const colours = await p.evaluate(() => {
          const probe = document.createElement('div'); probe.style.background = 'var(--ka-barva-plocha)'; document.body.append(probe);
          const surface = getComputedStyle(probe).backgroundColor; probe.remove();
          return { card: getComputedStyle(document.querySelector('.ka-pobocky-seznam li')).backgroundColor, surface, dark: document.documentElement.hasAttribute('data-tmavy') };
        });
        must(colours.card === colours.surface, `a card is not on the surface colour: ${JSON.stringify(colours)}`);
        if (colours.dark) {
          const [r, g, b] = colours.card.match(/[\d.]+/g).map(Number);
          must(0.2126 * r + 0.7152 * g + 0.0722 * b < 128, `the dark scheme left the cards light: ${colours.card}`);
        }
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/590-store-map-375-dark.png`, fullPage: true }); }
      } finally { await ctx.close(); }
    });

    await step('4.0.13 Store map from the keyboard: search → "Nearest to me" → "Show map"; after Enter the stores\' "Show on map" buttons; each with a visible focus ring', async () => {
      const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'en-GB' });
      const p = await ctx.newPage(); watch(p);
      await p.route('https://tile.openstreetmap.org/**', (r) => r.abort());
      // Tab from the search box until the focus leaves the locator; what was reached, each with whether it shows a ring
      const walk = async () => {
        await p.locator('[data-pobocky] input[data-hledat]').focus();
        const seen = [];
        for (let i = 0; i < 30; i++) {
          await p.keyboard.press('Tab');
          const at = await p.evaluate(() => {
            const a = document.activeElement; const s = getComputedStyle(a);
            const what = a.matches('.ka-pobocky-poloha') ? 'nearest' : a.matches('.ka-pobocky-na-mape') ? 'on-map' : a.matches('button[data-mapa]') ? 'show-map'
              : a.closest('.ka-pobocky-mapa') ? 'map' : a.closest('[data-pobocky]') ? 'other' : 'out';
            return { what, ring: (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || s.boxShadow !== 'none' };
          });
          seen.push(at);
          if (['show-map', 'map', 'out'].includes(at.what)) { break; }
        }
        const bare = seen.filter((s) => !['other', 'out', 'map'].includes(s.what) && !s.ring);
        must(bare.length === 0, `no visible focus ring on: ${bare.map((s) => s.what)}`);
        return seen.map((s) => s.what).filter((w) => w !== 'other');
      };
      try {
        await p.goto(`${BASE}/b590-map`, { waitUntil: 'networkidle' });
        if (await p.locator('#cookies-lista:not([hidden])').count()) { await p.locator('#cookies-lista [data-cookies="nic"]').click(); }
        const before = await walk();
        must(before[0] === 'nearest' && before.at(-1) === 'show-map' && !before.includes('on-map'), `the keyboard path before the map: ${before}`);
        await p.keyboard.press('Enter');
        await p.waitForFunction(() => document.querySelectorAll('.ka-pobocky-pin').length === 2, null, { timeout: 10000 });
        const after = await walk();
        must(after[0] === 'nearest' && after.filter((w) => w === 'on-map').length === 2, `the keyboard path with the map: ${after}`);
      } finally { await ctx.close(); }
    });
  } finally { cleanUp(); }
};
