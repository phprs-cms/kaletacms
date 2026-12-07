// Kaleta browser steps 0490 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.5: a photo opens in the viewer from the keyboard (web-01) – a gallery whose box
// clips its overflow, images in a text, a collection list swapped without a reload, and nothing on the builder's canvas – and
// the colour of the browser's toolbar follows the dark mode and the visitor's choice (web-10).
export default async (t) => {
  const { BASE, browser, context, watch, sql, step, SHOTS, WEB_DIR, AXE, WCAG, execFileSync } = t;

  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; use Kaleta\\Builder\\Build; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code} Kaleta\\Core\\PageCache::clear();`], { cwd: WEB_DIR, encoding: 'utf8' });
  const anonymous = async (options = {}) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, locale: 'en-GB', ...options });
    const p = await ctx.newPage();
    watch(p);
    return [ctx, p];
  };
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  const focused = (p) => p.evaluate(() => (document.activeElement || {}).id || (document.activeElement || {}).alt || document.activeElement?.getAttribute('aria-label') || '');
  const viewer = (p) => p.evaluate(() => { const d = document.querySelector('dialog.ka-prohlizecka'); return d && d.open ? d.querySelector('p').textContent : null; });
  const tabTo = async (p, alt) => {
    for (let i = 0; i < 60; i++) { await p.keyboard.press('Tab'); if (await p.evaluate((a) => document.activeElement.tagName === 'IMG' && document.activeElement.alt === a, alt)) { return; } }
    throw new Error(`Tab never reaches the photo “${alt}”`);
  };

  const cleanUp = () => php(`$db->run("DELETE FROM {stranky} WHERE seo_link LIKE 'b405-%'"); $db->run("DELETE p FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE k.seo_link = 'b405'"); $db->run("DELETE FROM {kolekce} WHERE seo_link = 'b405'"); @unlink("media/b405-photo.png");`);
  cleanUp();
  php(`$photo = "media/b405-photo.png"; copy("image/kaleta-znacka-180.png", $photo);
    $gallery = fn (string ...$alts): array => Build::fresh("galerie", ["fotky" => array_map(fn (string $a): array => ["src" => $photo, "alt" => $a], $alts), "popisek" => "Our workshop"]);
    $idk = $db->insert("kolekce", ["nazev" => "B405", "seo_link" => "b405", "pole" => "[]", "detail" => 0]);
    foreach ([1, 2] as $n) { $db->insert("kolekce_polozky", ["idk" => $idk, "nazev" => "Item $n", "seo_link" => "item-$n", "data" => "{}", "datum" => date("Y-m-d H:i:s"), "zobrazit" => 1, "poradi" => $n]); }
    $box = Build::fresh("kontejner", [], [$gallery("First photo", "Second photo", "")]); $box["styl"]["zaklad"]["orez"] = "hidden";
    $list = Build::fresh("kolekce", ["kolekce" => "b405", "pocet" => 1, "strankovani" => true], [Build::fresh("kontejner", [], [Build::fresh("nadpis", ["text" => "{{nazev}}"]), $gallery("Photo in the list")])]);
    [$build] = Build::sanitize(["v" => 1, "deti" => [Build::fresh("sekce", [], [Build::fresh("nadpis", ["text" => "Photos"]), $box, $list])]]);
    $db->insert("stranky", ["seo_link" => "b405-photos", "titulek" => "Photos", "text" => "", "v_menu" => 0, "zobrazit" => 1, "stavba" => Build::toJson($build)]);
    $text = "<p>Text</p><figure><img src=\\"/$photo\\" alt=\\"Alone\\"><figcaption>Caption</figcaption></figure><p><a href=\\"/contact\\"><img src=\\"/$photo\\" alt=\\"In a link\\"></a></p><p>" . str_repeat("Long text. ", 900) . "</p>";
    $db->insert("stranky", ["seo_link" => "b405-text", "titulek" => "Text", "text" => $text, "v_menu" => 0, "zobrazit" => 1]);`);

  try {
    await step('4.0.5 photo viewer: Tab reaches a gallery photo with a ring that its clipping box cannot hide, Enter and Space open it, the arrows and Esc work, the focus comes back; a photo without a description has a clean label', async () => {
      const [ctx, p] = await anonymous();
      try {
        await p.goto(`${BASE}/b405-photos`, { waitUntil: 'networkidle' });
        const labels = await p.locator('.ka-galerie img').evaluateAll((l) => l.map((i) => `${i.getAttribute('role')}|${i.tabIndex}|${i.getAttribute('aria-label')}|${i.alt}`));
        must(JSON.stringify(labels) === JSON.stringify(['button|0|Enlarge photo: First photo|First photo', 'button|0|Enlarge photo: Second photo|Second photo', 'button|0|Enlarge photo|', 'button|0|Enlarge photo: Photo in the list|Photo in the list']), `the photos carry ${JSON.stringify(labels)}`);
        // what Chrome tells a screen reader – also for the photo with an empty alt, and the caption of the figure is still read
        const tree = (await (await ctx.newCDPSession(p)).send('Accessibility.getFullAXTree')).nodes.filter((n) => !n.ignored).map((n) => `${n.role?.value}: ${n.name?.value}`);
        for (const wanted of ['button: Enlarge photo: First photo', 'button: Enlarge photo', 'StaticText: Our workshop']) { must(tree.includes(wanted), `the accessibility tree has no “${wanted}”: ${tree.filter((n) => /photo|figure|workshop/i.test(n)).join(' | ')}`); }
        await tabTo(p, 'Second photo');
        const ring = await p.evaluate(() => { const s = getComputedStyle(document.activeElement); return { style: s.outlineStyle, inside: -parseFloat(s.outlineOffset), width: parseFloat(s.outlineWidth), clipped: getComputedStyle(document.activeElement.closest('.ka-galerie').parentElement).overflowX }; });
        must(ring.clipped === 'hidden' && ring.style === 'solid' && Math.min(ring.inside, ring.width) >= 2, `no visible ring inside the photo: ${JSON.stringify(ring)}`);
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/490-photo-focus.png` }); }
        await p.keyboard.press('Enter');
        must((await viewer(p)) === '2 / 3 · Second photo', `Enter shows ${await viewer(p)}`);
        await p.keyboard.press('ArrowRight');
        must((await viewer(p)) === '3 / 3 · Our workshop', `the right arrow shows ${await viewer(p)}`);
        await p.keyboard.press('ArrowLeft'); await p.keyboard.press('ArrowLeft');
        must((await viewer(p)) === '1 / 3 · First photo', `the left arrow shows ${await viewer(p)}`);
        await p.keyboard.press('Escape');
        must((await viewer(p)) === null && (await focused(p)) === 'Second photo', `after Esc: viewer ${await viewer(p)}, focus on ${await focused(p)}`);
        await p.keyboard.press('Space');
        must((await viewer(p)) === '2 / 3 · Second photo', `Space shows ${await viewer(p)}`);
        await p.keyboard.press('Escape');
        await p.locator('.ka-galerie img').first().click();
        must((await viewer(p)) === '1 / 3 · First photo', 'the mouse no longer opens the viewer');
        await p.keyboard.press('Escape');
        await p.addScriptTag({ path: AXE });
        const found = await p.evaluate((tags) => window.axe.run({ include: [['.ka-galerie']] }, { runOnly: { type: 'tag', values: tags }, resultTypes: ['violations'] }), WCAG);
        must(!found.violations.some((v) => v.nodes.some((n) => /<img/.test(n.html))), `axe: ${found.violations.map((v) => v.id).join(', ')}`);
      } finally { await ctx.close(); }
    });

    await step('4.0.5 photo viewer: the photos of a collection list swapped without a reload open from the keyboard too', async () => {
      const [ctx, p] = await anonymous();
      try {
        await p.goto(`${BASE}/b405-photos`, { waitUntil: 'networkidle' });
        await p.evaluate(() => { window.sameDocument = true; });
        await p.locator('.ka-kolekce-strany a', { hasText: '2' }).click();
        await p.getByRole('heading', { name: 'Item 2' }).waitFor({ timeout: 5000 });
        must(await p.evaluate(() => window.sameDocument === true), 'the list was not swapped but loaded');
        await p.locator('.ka-kolekce .ka-galerie img').focus();
        await p.keyboard.press('Enter');
        must((await viewer(p)) === 'Photo in the list', `Enter shows ${await viewer(p)}`);
        await p.keyboard.press('Escape');
        must((await focused(p)) === 'Photo in the list', `after Esc the focus is on ${await focused(p)}`);
      } finally { await ctx.close(); }
    });

    await step('4.0.5 photo viewer: an image in a text opens with Space without scrolling the page, an image in a link stays a link; without JavaScript and on the builder canvas the images are plain images', async () => {
      const [ctx, p] = await anonymous();
      try {
        await p.goto(`${BASE}/b405-text`, { waitUntil: 'networkidle' });
        await tabTo(p, 'Alone');
        const before = await p.evaluate(() => window.scrollY);
        await p.keyboard.press('Space');
        must((await viewer(p)) === 'Alone', `Space shows ${await viewer(p)}`);
        await p.keyboard.press('Escape');
        await p.waitForTimeout(300);
        must((await p.evaluate(() => window.scrollY)) === before, 'Space scrolled the page');
        const linked = await p.getByAltText('In a link').evaluate((i) => [i.hasAttribute('role'), i.hasAttribute('tabindex'), i.hasAttribute('aria-label')].includes(true));
        must(!linked, 'the image in a link became a button');
      } finally { await ctx.close(); }
      const plain = async (options, url, label) => {
        const [c2, p2] = await anonymous(options);
        try {
          await p2.goto(BASE + url, { waitUntil: 'networkidle' });
          const html = await p2.locator('.ka-galerie img').first().evaluate((i) => i.outerHTML);
          must(!/role=|tabindex=|aria-label=/.test(html), `${label}: ${html}`);
          return await p2.locator('[data-ka-id]').count();
        } finally { await c2.close(); }
      };
      await plain({ javaScriptEnabled: false }, '/b405-photos', 'without JavaScript');
      sql("UPDATE ka_stranky SET stavba_koncept = stavba WHERE seo_link = 'b405-photos'");
      must((await plain({ storageState: await context.storageState() }, '/b405-photos?build=koncept&editor=1', 'on the canvas')) > 0, 'the canvas address did not show the canvas');
      // the address of the canvas opened by a visitor is the ordinary page – the viewer works there
      const [c3, p3] = await anonymous();
      try {
        for (const query of ['?editor=1', '?build=koncept&editor=1']) {
          await p3.goto(`${BASE}/b405-photos${query}`, { waitUntil: 'networkidle' });
          await p3.locator('.ka-galerie img').first().click();
          must((await viewer(p3)) === '1 / 3 · First photo', `a visitor at ${query}: the mouse does not open the viewer`);
          await p3.keyboard.press('Escape');
          await tabTo(p3, 'Second photo');
          await p3.keyboard.press('Enter');
          must((await viewer(p3)) === '2 / 3 · Second photo', `a visitor at ${query}: Enter shows ${await viewer(p3)}`);
        }
      } finally { await c3.close(); }
    });

    await step('4.0.5 toolbar colour: by the device in light and dark; the visitor’s choice wins at once and after a reload, “Match device” gives it back – also on a site that is always dark', async () => {
      const set = (mode, switcher) => php(`$s = $app->settings(); $s->set("dark_mode", "${mode}"); $s->set("theme_switcher", "${switcher}");`);
      const saved = php('echo json_encode([$app->settings()->get("dark_mode"), $app->settings()->get("theme_switcher")]);');
      const [light, dark] = JSON.parse(php('$ds = Kaleta\\Builder\\DesignSystem::load($app->settings()); echo json_encode([$ds["barvy"]["pozadi"], Kaleta\\Builder\\DesignSystem::darkColors($ds)["pozadi"]]);'));
      // the colour a browser takes: the first tag whose media matches – and the page must really have that background
      const colour = (p) => p.evaluate(() => [...document.querySelectorAll('meta[name="theme-color"]')].find((m) => !m.media || matchMedia(m.media).matches).content);
      const expect = async (p, scheme, colourWanted, label) => {
        await p.emulateMedia({ colorScheme: scheme });
        const token = await p.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--ka-barva-pozadi').trim());
        must((await colour(p)) === colourWanted && token === colourWanted, `${label}, device ${scheme}: toolbar ${await colour(p)}, page ${token}, expected ${colourWanted}`);
      };
      const choose = (p, v) => p.evaluate((x) => document.querySelector(`[data-tema-volba="${x}"]`).click(), v);
      try {
        must(light !== dark, 'the test needs two colours');
        for (const [mode, switcher, inLight, inDark] of [['vypnuto', '0', light, light], ['auto', '0', light, dark], ['tmavy', '0', dark, dark], ['auto', '1', light, dark], ['tmavy', '1', dark, dark]]) {
          set(mode, switcher);
          const [ctx, p] = await anonymous();
          try {
            await p.goto(`${BASE}/b405-text`, { waitUntil: 'networkidle' });
            await expect(p, 'light', inLight, `${mode} ${switcher}`); await expect(p, 'dark', inDark, `${mode} ${switcher}`);
            if (switcher === '0') { continue; }
            for (const [v, l, d] of [['svetly', light, light], ['tmavy', dark, dark], ['auto', light, dark]]) {
              await choose(p, v);
              await expect(p, 'light', l, `${mode}, chosen ${v}`); await expect(p, 'dark', d, `${mode}, chosen ${v}`);
              await p.reload({ waitUntil: 'networkidle' });
              await expect(p, 'light', l, `${mode}, chosen ${v}, reloaded`); await expect(p, 'dark', d, `${mode}, chosen ${v}, reloaded`);
            }
          } finally { await ctx.close(); }
        }
      } finally { set(...JSON.parse(saved)); }
    });
  } finally {
    cleanUp();
  }
};
