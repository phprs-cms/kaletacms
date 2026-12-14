// Kaleta browser steps 0570 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.11: the Store locator's map loads in a language version. A page under /de/ named
// /de/image/vendor/leaflet/ as the Leaflet folder (App::url gave the folder the language prefix), so "Show map" loaded nothing.
// The browser site is installed in English; German is the second language. Unit 6660 and smoke 6640 hold the address itself.
export default async (t) => {
  const { BASE, browser, sql, watch, step, SHOTS, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code} Kaleta\\Core\\PageCache::clear();`], { cwd: WEB_DIR, encoding: 'utf8' });
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  // settings the step changes, put back exactly as they were (a missing row stays missing)
  const keys = ['extensions', 'additional_languages'].map((k) => `'${k}'`).join(', ');
  const saved = sql(`SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN (${keys})`).split('\n').filter(Boolean).map((l) => l.split('\t'));
  const cleanUp = () => {
    php(`$db->run("DELETE FROM {stranky} WHERE seo_link IN ('b570-karte', 'b570-sofort')");
      foreach ($db->all("SELECT idk FROM {kolekce} WHERE nazev = 'Branches 570'") as $r) { Kaleta\\Builder\\Collections::delete($db, (int) $r["idk"]); }`);
    sql(`DELETE FROM ka_nastaveni WHERE promenna IN (${keys})`);
    for (const [k, v] of saved) { sql(`INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('${k}', '${(v || '').replace(/\\/g, '\\\\').replace(/'/g, "''")}')`); }
    php('');
  };
  cleanUp();
  // two German branches in a Branches collection and two German pages with the locator: one behind "Show map", one loading the map at once
  php(`$s = $app->settings(); Kaleta\\Core\\Extensions::save($s, array_values(array_unique([...Kaleta\\Core\\Extensions::enabled($s), "jazyky"]))); $s->set("additional_languages", "de");
    $idk = Kaleta\\Builder\\Presets::createWithPage($app, "branches", "Branches 570", false)[0];
    $slug = (string) $db->value("SELECT seo_link FROM {kolekce} WHERE idk = ?", [$idk]);
    foreach ([["Brno", "brno-570", "49.1951, 16.6068"], ["Praha", "praha-570", "50.0813, 14.4275"]] as $i => [$name, $seo, $at]) {
      $db->insert("kolekce_polozky", ["idk" => $idk, "nazev" => $name, "seo_link" => $seo, "data" => json_encode(["address" => $name, "location" => $at]), "poradi" => $i, "zobrazit" => 1, "jazyk" => "de", "datum" => date("Y-m-d H:i:s")]);
    }
    foreach (["b570-karte" => false, "b570-sofort" => true] as $seo => $atOnce) {
      $db->insert("stranky", ["seo_link" => $seo, "titulek" => "Filialen", "text" => "", "v_menu" => 0, "zobrazit" => 1, "jazyk" => "de", "stavba" => json_encode(["v" => 1, "deti" => [
        ["id" => "b570s", "typ" => "sekce", "znacka" => "section", "obsah" => ["sirka" => "obsah"], "deti" => [
          ["id" => "b570p", "typ" => "pobocky", "znacka" => "div", "obsah" => ["kolekce" => $slug, "mapa" => true, "mapa_hned" => $atOnce]]]]]])]);
    }`);

  try {
    for (const [width, scheme] of [[1280, 'light'], [390, 'dark']]) {
      await step(`4.0.11 Store locator on a /de/ page at ${width} px (${scheme}): "Show map" loads Leaflet from /image/vendor/leaflet/ and draws both branches; so does the map loaded at once`, async () => {
        const ctx = await browser.newContext({ viewport: { width, height: 800 }, locale: 'de-DE', colorScheme: scheme, ...(width < 768 ? { isMobile: true, hasTouch: true } : {}) });
        const p = await ctx.newPage(); watch(p);
        // the tiles would come from OpenStreetMap: never from a test run
        await p.route('https://tile.openstreetmap.org/**', (r) => r.abort());
        const answers = [];
        p.on('response', (r) => { if (new URL(r.url()).origin === new URL(BASE).origin) { answers.push(`${r.status()} ${new URL(r.url()).pathname}`); } });
        const drawn = (what) => p.waitForFunction(() => typeof window.L === 'object' && !!document.querySelector('.ka-pobocky-mapa.leaflet-container') && document.querySelectorAll('.ka-pobocky-pin').length === 2, null, { timeout: 10000 })
          .catch(() => { throw new Error(`${what}: no Leaflet map with two markers – ${answers.filter((a) => a.includes('leaflet')).join(', ') || 'Leaflet was not requested'}`); });
        const leafletOk = (what) => {
          must(answers.includes('200 /image/vendor/leaflet/leaflet.js') && answers.includes('200 /image/vendor/leaflet/leaflet.css'), `${what}: leaflet.js and leaflet.css did not answer 200 from /image/vendor/leaflet/ – ${answers.join(', ')}`);
          const bad = answers.filter((a) => /^[45]\d\d /.test(a) && /\/(image|media)\//.test(a));
          must(bad.length === 0 && !answers.some((a) => a.includes('/de/image/')), `${what}: a file under image/ failed or carried /de/: ${bad.join(', ')}`);
        };
        try {
          await p.goto(`${BASE}/de/b570-karte`, { waitUntil: 'networkidle' });
          if (await p.locator('#cookies-lista:not([hidden])').count()) { await p.locator('#cookies-lista [data-cookies="nic"]').click(); }
          must(await p.locator('[data-pobocky]').getAttribute('data-leaflet') === '/image/vendor/leaflet/', `data-leaflet is ${await p.locator('[data-pobocky]').getAttribute('data-leaflet')}`);
          must(!answers.some((a) => a.includes('leaflet')), 'Leaflet loaded before the click');
          const button = p.locator('[data-pobocky] button[data-mapa]');
          must(await button.isVisible(), 'the "Show map" button is not shown (web.js refused the Leaflet folder)');
          await button.click();
          await drawn('after "Show map"');
          leafletOk('after "Show map"');
          must(await button.isHidden() && await p.locator('.ka-pobocky-mapa').isVisible(), 'the button stayed or the map box is hidden');
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/570-store-locator-de-${width}.png` }); }
          answers.length = 0;
          await p.goto(`${BASE}/de/b570-sofort`, { waitUntil: 'load' });
          await drawn('loaded at once');
          leafletOk('loaded at once');
        } finally { await ctx.close(); }
      });
    }
  } finally { cleanUp(); }
};
