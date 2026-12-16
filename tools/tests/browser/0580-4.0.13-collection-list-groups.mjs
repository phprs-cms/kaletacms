// Kaleta browser steps 0580 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.13: a Collection list in groups by a field's value. In the builder the options sit
// under "Groups"; the canvas shows a heading per group, the whole grouped list is one element, and the list's style (its grid)
// lands on every group through the class s-<id>, so a restyle shows on the redrawn canvas. On the published page the groups
// page without a reload and hold at phone width in the dark. The rendering: unit 6710; over MCP: smoke 6660.
export default async (t) => {
  const { page, BASE, browser, sql, watch, step, visit, builderReady, builderSaved, SHOTS, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code} Kaleta\\Core\\PageCache::clear();`], { cwd: WEB_DIR, encoding: 'utf8' });
  // the canvas drawn last (builderCanvasReady waits for that one; an earlier frame may linger while it is swapped)
  const canvas = () => page.frameLocator('.st-platno iframe:not(.st-nacita)').last();
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  const until = async (fn, what, ms = 10000) => { const end = Date.now() + ms; for (;;) { const v = await fn(); if (v) { return v; } if (Date.now() > end) { throw new Error(what); } await page.waitForTimeout(150); } };
  const cleanUp = () => {
    php(`$db->run("DELETE FROM {stavba_revize} WHERE ids IN (SELECT ids FROM {stranky} WHERE seo_link IN ('b580-groups', 'b580-pages'))");
      $db->run("DELETE FROM {stranky} WHERE seo_link IN ('b580-groups', 'b580-pages')"); $db->run("DELETE FROM {tridy} WHERE nazev = 'b580-box'");
      foreach ($db->all("SELECT idk FROM {kolekce} WHERE seo_link = 'stores-580'") as $r) { Kaleta\\Builder\\Collections::delete($db, (int) $r["idk"]); }`);
  };
  cleanUp();
  // a collection with a district field, five stores (one without a district), a site class, a hidden page with an ungrouped list
  // for the builder and a published page with a grouped list of two cards a page
  const ids = php(`$idk = $db->insert("kolekce", ["nazev" => "Stores 580", "seo_link" => "stores-580", "detail" => 0, "pole" => json_encode([["klic" => "district", "popisek" => "District", "typ" => "text"]])]);
    foreach ([["Alpha", "North"], ["Beta", "South"], ["Gamma", "North"], ["Delta", "South"], ["Epsilon", ""]] as $i => [$name, $district]) {
      $db->insert("kolekce_polozky", ["idk" => $idk, "nazev" => $name, "seo_link" => strtolower($name) . "-580", "data" => json_encode($district === "" ? [] : ["district" => $district]), "poradi" => $i, "zobrazit" => 1, "jazyk" => "", "datum" => date("Y-m-d H:i:s")]);
    }
    $db->insert("tridy", ["nazev" => "b580-box", "styl" => json_encode(["zaklad" => ["pozadi" => "plocha"]]), "css" => ""]);
    $list = fn (array $content): array => ["v" => 1, "deti" => [["id" => "s580", "typ" => "sekce", "znacka" => "section", "obsah" => ["sirka" => "obsah"], "deti" => [
      ["id" => "t580", "typ" => "nadpis", "znacka" => "h1", "obsah" => ["text" => "Stores"]],
      ["id" => "k580", "typ" => "kolekce", "znacka" => "div", "obsah" => $content + ["kolekce" => "stores-580"], "styl" => ["zaklad" => ["zobrazeni" => "grid", "sloupce" => "3", "mezera" => "m"]],
        "deti" => [["id" => "h580", "typ" => "nadpis", "znacka" => "h3", "obsah" => ["text" => "{{nazev}}"]]]]]]]];
    $ids = [];
    foreach (["b580-groups" => [[], 0], "b580-pages" => [["skupina_pole" => "district", "skupina_ostatni" => "Elsewhere", "pocet" => 2, "strankovani" => true], 1]] as $seo => [$content, $visible]) {
      $ids[] = $db->insert("stranky", ["seo_link" => $seo, "titulek" => "Stores", "text" => "", "v_menu" => 0, "zobrazit" => $visible, "jazyk" => "", "stavba" => json_encode($list($content))]);
    }
    echo implode(",", $ids);`).trim().split(',');
  const draft = () => sql(`SELECT stavba_koncept FROM ka_stranky WHERE ids = ${ids[0]}`);
  const control = (key) => page.locator(`.st-pravy [data-pole="${key}"] select`).first();
  const headings = () => canvas().locator('.ka-skupina-nadpis').allTextContents();

  try {
    await step('4.0.13 builder: "Groups" of a Collection list – choose the field, the canvas shows a heading per group; the heading level and a site class from a select', async () => {
      await visit(`/admin.php?module=pages&action=builder&id=${ids[0]}`);
      await builderReady();
      // the list itself, not a card in it: the canvas selects the element the click lands on
      await canvas().locator('[data-ka-id="k580"]').dispatchEvent('click');
      await page.getByRole('tab', { name: 'Content' }).first().click().catch(() => {});
      const groups = page.locator('.st-pravy details.st-vice-voleb', { has: page.locator('summary', { hasText: /^Groups$/ }) });
      await groups.waitFor();
      must(!(await groups.evaluate((d) => d.open)), '"Groups" is open on a list without a group field');
      await groups.locator('summary').click();
      const fields = (await control('skupina_pole').locator('option').allTextContents()).map((n) => n.trim());
      must(fields.includes('District') && fields.at(-1) === 'Custom…', `"Group by field" offers ${JSON.stringify(fields)}`);
      await control('skupina_pole').selectOption('district');
      await builderSaved();
      await until(async () => (await headings()).join('|') === 'North|South', `the canvas groups are ${JSON.stringify(await headings())}`);
      must(/"skupina_pole":"district"/.test(draft()), 'the draft has no group field');
      must(await canvas().locator('h2.ka-skupina-nadpis').count() === 2, 'the group headings are not h2 by default');
      must(await canvas().locator('.ka-skupina').last().locator('.ka-skupina-nadpis').count() === 0, 'the stores without a district have a heading without "Heading of the items without a value"');
      await control('skupina_znacka').selectOption('h3');
      await builderSaved();
      await until(async () => await canvas().locator('h3.ka-skupina-nadpis').count() === 2, 'the group headings did not become h3');
      const classes = (await control('skupina_trida').locator('option').allTextContents()).map((n) => n.trim());
      must(classes.includes('b580-box'), `"Class of a group" does not offer the site's classes: ${JSON.stringify(classes)}`);
      await control('skupina_trida').selectOption('b580-box');
      await builderSaved();
      await until(() => /"skupina_trida":"b580-box"/.test(draft()), `the draft has no group class: ${draft()}`);
      await until(async () => await canvas().locator('section.ka-skupina.b580-box').count() === 3, `the group class is not on the canvas groups: ${await page.evaluate(() => { const f = [...document.querySelectorAll('.st-platno iframe')]; return f.length + ' frame(s), ' + f.map((x) => x.className + ' ' + (x.contentDocument?.querySelector('[data-ka-id="k580"]')?.outerHTML || x.contentDocument?.body?.textContent || '').slice(0, 400)).join(' | '); })}`);
      if (SHOTS) { await page.screenshot({ path: `${SHOTS}/580-groups-builder.png` }); }
    });

    await step('4.0.13 builder: a group heading selects the whole list (one element on the canvas); the list\'s grid restyled lands on every group; every store once in the groups', async () => {
      await canvas().locator('.ka-skupina-nadpis').first().dispatchEvent('click');
      await until(async () => await canvas().locator('[data-ka-id="k580"].ka-st-vybrany').count() === 1, 'clicking a group heading did not select the list');
      must(await canvas().locator('[data-ka-id="k580"]').count() === 1, 'the grouped list is more than one element on the canvas');
      const columns = () => canvas().locator('.ka-skupina > .s-k580').evaluateAll((els) => els.map((e) => getComputedStyle(e).gridTemplateColumns.split(' ').length));
      must((await columns()).join(',') === '3,3,3', `the groups' grids before the restyle: ${await columns()}`);
      await page.getByRole('tab', { name: 'Style' }).first().click();
      await page.evaluate(() => document.querySelectorAll('.st-styl details').forEach((d) => { d.open = true; }));
      // the grid editor's preset "2" (Layout)
      await page.locator('.st-mrizka-predvolby button', { hasText: /^2$/ }).first().click();
      await builderSaved();
      await until(async () => (await columns()).join(',') === '2,2,2', `after the restyle the groups' grids are ${await columns()}`);
      must(/"sloupce":"2"/.test(draft()), 'the draft does not keep the new columns');
      // the cards inside the groups are still the one template: every store once, in the order of the groups
      const cards = async () => (await canvas().locator('.s-k580 h3').allTextContents()).map((n) => n.trim()).join('|');
      must(await cards() === 'Alpha|Gamma|Beta|Delta|Epsilon', `the canvas cards are ${await cards()}`);
    });

    for (const [width, scheme] of [[1280, 'light'], [390, 'dark']]) {
      await step(`4.0.13 published grouped list at ${width} px (${scheme}): page 2 swaps the groups without a reload, the stores without a district come last under their heading, nothing overflows`, async () => {
        const ctx = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: scheme, ...(width < 768 ? { isMobile: true, hasTouch: true } : {}) });
        const p = await ctx.newPage(); watch(p);
        try {
          await p.goto(`${BASE}/b580-pages`, { waitUntil: 'networkidle' });
          if (await p.locator('#cookies-lista:not([hidden])').count()) { await p.locator('#cookies-lista [data-cookies="nic"]').click(); }
          const shown = async () => `${(await p.locator('.ka-skupina-nadpis').allTextContents()).join('|')} / ${(await p.locator('.ka-skupina h3').allTextContents()).map((n) => n.trim()).join('|')}`;
          must(await shown() === 'North / Alpha|Gamma', `page 1 shows ${await shown()}`);
          await p.evaluate(() => { window.b580 = 'same page'; });
          await p.locator('.ka-kolekce-strany a', { hasText: /^2$/ }).click();
          await p.waitForFunction(() => document.querySelector('.ka-kolekce-strany a[aria-current]')?.textContent === '2', null, { timeout: 10000 });
          must(await shown() === 'South / Beta|Delta', `page 2 shows ${await shown()}`);
          must(await p.evaluate(() => window.b580) === 'same page', 'page 2 reloaded the page');
          await p.locator('.ka-kolekce-strany a', { hasText: /^3$/ }).click();
          await p.waitForFunction(() => document.querySelector('.ka-kolekce-strany a[aria-current]')?.textContent === '3', null, { timeout: 10000 });
          must(await shown() === 'Elsewhere / Epsilon', `page 3 shows ${await shown()}`);
          must(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'the grouped list overflows the page');
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/580-groups-${width}-${scheme}.png`, fullPage: true }); }
        } finally { await ctx.close(); }
      });
    }
  } finally { cleanUp(); }
};
